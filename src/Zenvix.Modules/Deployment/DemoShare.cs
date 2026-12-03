using System;
using System.Collections.Generic;
using System.IO;
using System.Linq;
using System.Net.Http;
using System.Net.Http.Json;
using System.Text;
using System.Text.Json;
using System.Threading;
using System.Threading.Tasks;
using Serilog;

namespace Zenvix.Modules.Deployment
{
    /// <summary>Live demo limits. The defaults apply until the Zenvix admin panel says otherwise.</summary>
    public sealed record DemoLimits(bool Enabled = true, int Days = 10, int MaxLive = 2);

    public sealed record DemoDecision(bool Allowed, string Message, DateTime ExpiresUtc);

    public static class DemoPolicy
    {
        /// <param name="firstSharedUtc">When this project was first shared; null if never.</param>
        /// <param name="liveNow">Projects shared at this moment, not counting this one.</param>
        public static DemoDecision Check(DemoLimits limits, DateTime? firstSharedUtc, int liveNow, DateTime nowUtc)
        {
            var expires = (firstSharedUtc ?? nowUtc).AddDays(limits.Days);
            if (!limits.Enabled)
                return new(false, "Live demos are switched off at the moment.", expires);
            if (expires <= nowUtc)
                return new(false, $"The {limits.Days}-day live demo for this project has ended. Deploy it to a server to keep it online.", expires);
            if (liveNow >= limits.MaxLive)
                return new(false, $"You can have {limits.MaxLive} live demo(s) at a time. Stop one first.", expires);
            return new(true, "", expires);
        }

        /// <summary>"Sutika Admin" → "sutika-admin": the project part of a demo link.</summary>
        public static string Slug(string projectName)
        {
            var sb = new StringBuilder();
            foreach (var ch in (projectName ?? "").ToLowerInvariant())
            {
                if (ch is >= 'a' and <= 'z' or >= '0' and <= '9') sb.Append(ch);
                else if (sb.Length > 0 && sb[^1] != '-') sb.Append('-');
            }
            var slug = sb.ToString().Trim('-');
            if (slug.Length > 40) slug = slug[..40].Trim('-');
            return slug.Length == 0 ? "project" : slug;
        }
    }

    public sealed record DemoLink(bool Allowed, string? Url, string Message, DateTime? ExpiresUtc);

    public interface IDemoShareService
    {
        Task<DemoLimits> GetLimitsAsync(CancellationToken ct = default);
        /// <summary>May this project go live now?</summary>
        Task<DemoDecision> CheckAsync(string projectId, int liveNow, CancellationToken ct = default);
        /// <summary>Records the demo and, when the admin site is set up, returns a link carrying the project name.</summary>
        Task<DemoLink> PublishAsync(string projectId, string projectName, string tunnelUrl, CancellationToken ct = default);
        Task ReleaseAsync(string projectId, CancellationToken ct = default);
        DateTime? ExpiresUtc(string projectId);
    }

    public class DemoShareService : IDemoShareService
    {
        /// <summary>
        /// Address of the Zenvix website with the admin panel (zenvixweb), e.g. https://example.com.
        /// Empty: built-in limits and the plain tunnel link. config\share.json {"serviceUrl": "..."} overrides it.
        /// </summary>
        public const string DefaultServiceUrl = "";

        private sealed class State
        {
            public string InstallId { get; set; } = Guid.NewGuid().ToString("N");
            public Dictionary<string, DateTime> FirstShared { get; set; } = new();
            public DemoLimits? LastLimits { get; set; }
        }

        private static readonly JsonSerializerOptions Json = new(JsonSerializerDefaults.Web) { WriteIndented = true };
        private readonly string _stateFile;
        private readonly string _serviceUrl;
        private readonly HttpClient _http;
        private readonly Func<DateTime> _now;
        private readonly object _gate = new();
        private readonly State _state;
        private DemoLimits _limits;

        public DemoShareService() : this(Zenvix.Shared.AppPaths.DataRoot) { }

        public DemoShareService(string dataRoot, string? serviceUrl = null, HttpMessageHandler? handler = null, Func<DateTime>? now = null)
        {
            var config = Path.Combine(dataRoot, "config");
            _stateFile = Path.Combine(config, "demo-shares.json");
            _serviceUrl = (serviceUrl ?? ReadServiceUrl(Path.Combine(config, "share.json")) ?? DefaultServiceUrl).TrimEnd('/');
            _http = handler == null ? new HttpClient() : new HttpClient(handler);
            _http.Timeout = TimeSpan.FromSeconds(8);
            _now = now ?? (() => DateTime.UtcNow);
            _state = Load();
            _limits = _state.LastLimits ?? new DemoLimits();
        }

        private bool HasService => _serviceUrl.StartsWith("http", StringComparison.OrdinalIgnoreCase);
        private string Api => _serviceUrl + "/api/demo.php";

        public async Task<DemoLimits> GetLimitsAsync(CancellationToken ct = default)
        {
            if (!HasService) return _limits;
            try
            {
                var fresh = await _http.GetFromJsonAsync<DemoLimits>(Api + "?action=limits", Json, ct);
                if (fresh is { Days: > 0, MaxLive: >= 0 })
                {
                    _limits = fresh;
                    lock (_gate) { _state.LastLimits = fresh; Save(); }
                }
            }
            catch (Exception ex) when (ex is HttpRequestException or TaskCanceledException or JsonException)
            {
                Log.Warning("[Demo] Could not read limits from the admin site: {Msg}", ex.Message);
            }
            return _limits;
        }

        public async Task<DemoDecision> CheckAsync(string projectId, int liveNow, CancellationToken ct = default)
        {
            var limits = await GetLimitsAsync(ct);
            // With an admin site, it decides when a project's demo has ended (the admin can reset it).
            lock (_gate) return DemoPolicy.Check(limits, HasService ? null : FirstShared(projectId), liveNow, _now());
        }

        public DateTime? ExpiresUtc(string projectId)
        {
            lock (_gate) return FirstShared(projectId)?.AddDays(_limits.Days);
        }

        public async Task<DemoLink> PublishAsync(string projectId, string projectName, string tunnelUrl, CancellationToken ct = default)
        {
            DateTime first;
            lock (_gate)
            {
                if (!_state.FirstShared.TryGetValue(projectId, out first))
                {
                    _state.FirstShared[projectId] = first = _now();
                    Save();
                }
            }
            var expires = first.AddDays(_limits.Days);
            if (!HasService) return new DemoLink(true, tunnelUrl, "", expires);

            try
            {
                var response = await _http.PostAsJsonAsync(Api, new
                {
                    action = "publish", install = _state.InstallId, project = projectId,
                    name = DemoPolicy.Slug(projectName), url = tunnelUrl,
                }, Json, ct);
                var reply = await response.Content.ReadFromJsonAsync<ServiceReply>(Json, ct);
                if (reply is { Ok: true, Link: { Length: > 0 } })
                {
                    if (reply.ExpiresAt > 0)
                    {
                        expires = DateTimeOffset.FromUnixTimeSeconds(reply.ExpiresAt).UtcDateTime;
                        lock (_gate) { _state.FirstShared[projectId] = expires.AddDays(-_limits.Days); Save(); }
                    }
                    return new DemoLink(true, reply.Link, "", expires);
                }
                // The admin side refused (limit reached, demo ended, switched off).
                if (reply is { Ok: false, Message: { Length: > 0 } })
                    return new DemoLink(false, null, reply.Message, null);
            }
            catch (Exception ex) when (ex is HttpRequestException or TaskCanceledException or JsonException)
            {
                Log.Warning("[Demo] Admin site not reachable: {Msg}", ex.Message);
            }
            if (expires <= _now())
                return new DemoLink(false, null, $"The {_limits.Days}-day live demo for this project has ended.", expires);
            return new DemoLink(true, tunnelUrl, "The Zenvix demo service did not answer, so this is the direct tunnel link.", expires);
        }

        public async Task ReleaseAsync(string projectId, CancellationToken ct = default)
        {
            if (!HasService) return;
            try { await _http.PostAsJsonAsync(Api, new { action = "release", install = _state.InstallId, project = projectId }, Json, ct); }
            catch (Exception ex) when (ex is HttpRequestException or TaskCanceledException) { Log.Debug(ex, "[Demo] release failed"); }
        }

        private sealed class ServiceReply
        {
            public bool Ok { get; set; }
            public string? Link { get; set; }
            public string? Message { get; set; }
            public long ExpiresAt { get; set; }
        }

        private DateTime? FirstShared(string projectId) => _state.FirstShared.TryGetValue(projectId, out var d) ? d : null;

        private static string? ReadServiceUrl(string file)
        {
            try
            {
                if (!File.Exists(file)) return null;
                using var doc = JsonDocument.Parse(File.ReadAllText(file));
                return doc.RootElement.TryGetProperty("serviceUrl", out var v) ? v.GetString() : null;
            }
            catch (Exception ex) when (ex is IOException or JsonException) { return null; }
        }

        private State Load()
        {
            try
            {
                if (File.Exists(_stateFile))
                    return JsonSerializer.Deserialize<State>(File.ReadAllText(_stateFile), Json) ?? new State();
            }
            catch (Exception ex) when (ex is IOException or JsonException) { Log.Warning(ex, "[Demo] could not read demo state"); }
            return new State();
        }

        private void Save()
        {
            try
            {
                Directory.CreateDirectory(Path.GetDirectoryName(_stateFile)!);
                File.WriteAllText(_stateFile, JsonSerializer.Serialize(_state, Json));
            }
            catch (IOException ex) { Log.Warning(ex, "[Demo] could not save demo state"); }
        }
    }
}
