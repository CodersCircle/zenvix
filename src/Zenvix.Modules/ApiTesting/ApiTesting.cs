using System;
using System.Collections.Generic;
using System.Diagnostics;
using System.IO;
using System.Linq;
using System.Net;
using System.Net.Http;
using System.Net.Http.Headers;
using System.Text;
using System.Text.Json;
using System.Text.RegularExpressions;
using System.Threading;
using System.Threading.Tasks;
using Serilog;

namespace Zenvix.Modules.ApiTesting
{
    public enum BodyKind { None, Json, FormData, UrlEncoded, Text, Xml, Html, JavaScript }
    public enum AuthKind { None, Bearer, ApiKey, Basic }

    public sealed class KeyValue
    {
        public bool Enabled { get; set; } = true;
        public string Key { get; set; } = "";
        public string Value { get; set; } = "";
    }

    public sealed class ApiRequest
    {
        public Guid Id { get; set; } = Guid.NewGuid();
        public string Name { get; set; } = "New request";
        public string Method { get; set; } = "GET";
        public string Url { get; set; } = "{{baseUrl}}/api";
        public List<KeyValue> Query { get; set; } = new();
        public List<KeyValue> Headers { get; set; } = new();
        public BodyKind BodyKind { get; set; } = BodyKind.None;
        public string Body { get; set; } = "";
        public List<KeyValue> Form { get; set; } = new();
        public AuthKind Auth { get; set; } = AuthKind.None;
        public string Token { get; set; } = "";
        public string ApiKeyName { get; set; } = "X-API-Key";
        public string ApiKeyValue { get; set; } = "";
        public bool ApiKeyInQuery { get; set; }
        public string BasicUser { get; set; } = "";
        public string BasicPassword { get; set; } = "";

        // Request settings (like Postman's "Settings" tab)
        public bool FollowRedirects { get; set; } = true;
        public int TimeoutSeconds { get; set; } = 60;
        /// <summary>Check the server's TLS certificate (local sites with Zenvix certificates are always accepted).</summary>
        public bool VerifySsl { get; set; } = true;

        public ApiRequest Clone() => JsonSerializer.Deserialize<ApiRequest>(JsonSerializer.Serialize(this))!;
    }

    public sealed class ApiCollection
    {
        public Guid Id { get; set; } = Guid.NewGuid();
        public string Name { get; set; } = "My collection";
        public List<ApiRequest> Requests { get; set; } = new();
    }

    public sealed class ApiEnvironment
    {
        public string Name { get; set; } = "Local";
        public List<KeyValue> Variables { get; set; } = new();
    }

    public sealed class ApiHistoryEntry
    {
        public DateTime Time { get; set; } = DateTime.Now;
        public ApiRequest Request { get; set; } = new();
        public int Status { get; set; }
        public long Milliseconds { get; set; }
    }

    public sealed class ApiWorkspace
    {
        public List<ApiCollection> Collections { get; set; } = new();
        public List<ApiEnvironment> Environments { get; set; } = new();
        public string? ActiveEnvironment { get; set; }
        public List<ApiHistoryEntry> History { get; set; } = new();
    }

    public sealed class ApiResponse
    {
        public int Status { get; init; }
        public string Reason { get; init; } = "";
        public long Milliseconds { get; init; }
        public long SizeBytes { get; init; }
        public string Body { get; init; } = "";
        public bool IsJson { get; init; }
        public List<KeyValuePair<string, string>> Headers { get; init; } = new();
        public string? Error { get; init; }
        public byte[] Bytes { get; init; } = Array.Empty<byte>();
        /// <summary>Images, PDFs, archives... (shown as "binary", can be saved to a file).</summary>
        public bool IsBinary { get; init; }
        public string ContentType { get; init; } = "";
        /// <summary>The unmodified response text.</summary>
        public string RawBody { get; init; } = "";
        public List<string> Cookies { get; init; } = new();
        /// <summary>The URL that really answered (after redirects).</summary>
        public string FinalUrl { get; init; } = "";
        /// <summary>The request line and headers that were sent, for debugging.</summary>
        public string SentRequest { get; init; } = "";
    }

    public interface IApiTestingService
    {
        ApiWorkspace Workspace { get; }
        void Save();
        Task<ApiResponse> SendAsync(ApiRequest request, ApiEnvironment? env, CancellationToken ct = default);
        string Resolve(string text, ApiEnvironment? env);
    }

    /// <summary>Postman-style request runner. Everything is stored locally in config/api-testing.json.</summary>
    public sealed class ApiTestingService : IApiTestingService
    {
        private const int MaxHistory = 100;
        private readonly string _file = Path.Combine(Zenvix.Shared.AppPaths.DataRoot, "config", "api-testing.json");
        private readonly Dictionary<string, HttpClient> _clients = new();
        public ApiWorkspace Workspace { get; }

        public ApiTestingService() => Workspace = Load();

        /// <summary>One HttpClient per (redirects, verify-ssl) combination. Timeouts are applied per request.</summary>
        private HttpClient ClientFor(bool follow, bool verifySsl)
        {
            var key = $"{follow}|{verifySsl}";
            lock (_clients)
            {
                if (_clients.TryGetValue(key, out var c)) return c;
                var handler = new SocketsHttpHandler
                {
                    AllowAutoRedirect = follow,
                    MaxAutomaticRedirections = 20,
                    AutomaticDecompression = DecompressionMethods.All,
                    UseCookies = false,
                    // Local sites use Zenvix's own certificates; only local hosts skip certificate checks
                    // (everything, when the request has "Verify SSL" turned off).
                    SslOptions = new System.Net.Security.SslClientAuthenticationOptions
                    {
                        RemoteCertificateValidationCallback = (sender, cert, chain, errors) =>
                            !verifySsl || errors == System.Net.Security.SslPolicyErrors.None
                            || (sender is System.Net.Security.SslStream ssl && IsLocal(new Uri("https://" + ssl.TargetHostName))),
                    },
                    // IPv4 first: on Windows "localhost" tries ::1 first and waits ~2 s when the server only listens on IPv4.
                    ConnectCallback = async (ctx, ct) =>
                    {
                        var addresses = Zenvix.Shared.AppPaths.LoopbackFor(ctx.DnsEndPoint.Host)
                            ?? await Dns.GetHostAddressesAsync(ctx.DnsEndPoint.Host, ct);
                        Exception? last = null;
                        foreach (var a in addresses.OrderBy(a => a.AddressFamily == System.Net.Sockets.AddressFamily.InterNetworkV6 ? 1 : 0))
                        {
                            var socket = new System.Net.Sockets.Socket(a.AddressFamily, System.Net.Sockets.SocketType.Stream, System.Net.Sockets.ProtocolType.Tcp) { NoDelay = true };
                            try
                            {
                                await socket.ConnectAsync(new IPEndPoint(a, ctx.DnsEndPoint.Port), ct);
                                return new System.Net.Sockets.NetworkStream(socket, ownsSocket: true);
                            }
                            catch (Exception ex) { last = ex; socket.Dispose(); }
                        }
                        throw last ?? new HttpRequestException($"Could not resolve {ctx.DnsEndPoint.Host}");
                    },
                };
                return _clients[key] = new HttpClient(handler) { Timeout = Timeout.InfiniteTimeSpan };
            }
        }

        private static bool IsLocal(Uri? uri)
        {
            if (uri == null) return false;
            var h = uri.Host.ToLowerInvariant();
            return h is "localhost" or "127.0.0.1" or "::1" || h.EndsWith(".test") || h.EndsWith(".zenvix") || h.EndsWith(".local") || h.EndsWith(".localhost");
        }

        private ApiWorkspace Load()
        {
            try
            {
                if (File.Exists(_file))
                {
                    var ws = JsonSerializer.Deserialize<ApiWorkspace>(File.ReadAllText(_file));
                    if (ws != null) return ws;
                }
            }
            catch (Exception ex) { Log.Warning(ex, "[API] could not read {File}", _file); }

            // First run: a local environment and a sample collection.
            var env = new ApiEnvironment
            {
                Name = "Local",
                Variables = new() { new() { Key = "baseUrl", Value = "http://localhost" }, new() { Key = "token", Value = "" }, new() { Key = "apiKey", Value = "" } },
            };
            return new ApiWorkspace
            {
                Environments = new() { env },
                ActiveEnvironment = env.Name,
                Collections = new() { new ApiCollection { Name = "My API", Requests = new() { new ApiRequest { Name = "Health check", Url = "{{baseUrl}}/" } } } },
            };
        }

        public void Save()
        {
            try
            {
                if (Workspace.History.Count > MaxHistory) Workspace.History.RemoveRange(MaxHistory, Workspace.History.Count - MaxHistory);
                Directory.CreateDirectory(Path.GetDirectoryName(_file)!);
                var tmp = _file + ".tmp";
                File.WriteAllText(tmp, JsonSerializer.Serialize(Workspace, new JsonSerializerOptions { WriteIndented = true }));
                File.Move(tmp, _file, overwrite: true);
            }
            catch (Exception ex) { Log.Warning(ex, "[API] could not save {File}", _file); }
        }

        /// <summary>Replaces {{name}} with the environment's variable.</summary>
        public string Resolve(string text, ApiEnvironment? env)
        {
            if (string.IsNullOrEmpty(text) || env == null) return text ?? "";
            return Regex.Replace(text, @"\{\{\s*([\w.-]+)\s*\}\}", m =>
                env.Variables.FirstOrDefault(v => v.Enabled && v.Key == m.Groups[1].Value)?.Value ?? m.Value);
        }

        public async Task<ApiResponse> SendAsync(ApiRequest r, ApiEnvironment? env, CancellationToken ct = default)
        {
            string R(string s) => Resolve(s, env);
            var sw = Stopwatch.StartNew();
            using var timeout = CancellationTokenSource.CreateLinkedTokenSource(ct);
            if (r.TimeoutSeconds > 0) timeout.CancelAfter(TimeSpan.FromSeconds(r.TimeoutSeconds));
            try
            {
                var url = BuildUrl(R(r.Url), r.Query.Where(q => q.Enabled && q.Key.Length > 0).Select(q => (R(q.Key), R(q.Value))).ToList(),
                    r.Auth == AuthKind.ApiKey && r.ApiKeyInQuery && r.ApiKeyName.Length > 0 ? (R(r.ApiKeyName), R(r.ApiKeyValue)) : null);

                using var msg = new HttpRequestMessage(new HttpMethod(r.Method.ToUpperInvariant()), url);

                // Body
                switch (r.BodyKind)
                {
                    case BodyKind.Json: msg.Content = Raw(R(r.Body), "application/json"); break;
                    case BodyKind.Text: msg.Content = Raw(R(r.Body), "text/plain"); break;
                    case BodyKind.Xml: msg.Content = Raw(R(r.Body), "application/xml"); break;
                    case BodyKind.Html: msg.Content = Raw(R(r.Body), "text/html"); break;
                    case BodyKind.JavaScript: msg.Content = Raw(R(r.Body), "application/javascript"); break;
                    case BodyKind.UrlEncoded:
                        msg.Content = new FormUrlEncodedContent(r.Form.Where(f => f.Enabled && f.Key.Length > 0)
                            .Select(f => new KeyValuePair<string, string>(R(f.Key), R(f.Value))));
                        break;
                    case BodyKind.FormData:
                        var multi = new MultipartFormDataContent();
                        foreach (var f in r.Form.Where(f => f.Enabled && f.Key.Length > 0))
                        {
                            var value = R(f.Value);
                            // "@C:\path\file.png" sends a file, like curl.
                            if (value.StartsWith("@") && File.Exists(value[1..]))
                            {
                                var file = new ByteArrayContent(await File.ReadAllBytesAsync(value[1..], timeout.Token));
                                file.Headers.ContentType = new MediaTypeHeaderValue(MimeFor(value[1..]));
                                multi.Add(file, R(f.Key), Path.GetFileName(value[1..]));
                            }
                            else multi.Add(new StringContent(value), R(f.Key));
                        }
                        msg.Content = multi;
                        break;
                }

                // Auth
                switch (r.Auth)
                {
                    case AuthKind.Bearer when r.Token.Length > 0:
                        msg.Headers.Authorization = new AuthenticationHeaderValue("Bearer", R(r.Token));
                        break;
                    case AuthKind.Basic:
                        var raw = Convert.ToBase64String(Encoding.UTF8.GetBytes($"{R(r.BasicUser)}:{R(r.BasicPassword)}"));
                        msg.Headers.Authorization = new AuthenticationHeaderValue("Basic", raw);
                        break;
                    case AuthKind.ApiKey when !r.ApiKeyInQuery && r.ApiKeyName.Length > 0:
                        msg.Headers.TryAddWithoutValidation(R(r.ApiKeyName), R(r.ApiKeyValue));
                        break;
                }

                // Headers typed by the user win over the automatic ones (Content-Type & co. belong to the content).
                foreach (var h in r.Headers.Where(h => h.Enabled && h.Key.Length > 0))
                {
                    var (k, v) = (R(h.Key), R(h.Value));
                    if (k.Equals("Content-Type", StringComparison.OrdinalIgnoreCase) && msg.Content != null)
                    {
                        msg.Content.Headers.Remove("Content-Type");
                        msg.Content.Headers.TryAddWithoutValidation("Content-Type", v);
                    }
                    else if (!msg.Headers.TryAddWithoutValidation(k, v) && msg.Content != null)
                    {
                        msg.Content.Headers.Remove(k);
                        msg.Content.Headers.TryAddWithoutValidation(k, v);
                    }
                }
                if (!msg.Headers.Contains("User-Agent")) msg.Headers.TryAddWithoutValidation("User-Agent", "Zenvix-API-Tester/1.0");
                if (!msg.Headers.Contains("Accept")) msg.Headers.TryAddWithoutValidation("Accept", "*/*");

                var sent = DescribeRequest(msg);
                using var res = await ClientFor(r.FollowRedirects, r.VerifySsl).SendAsync(msg, HttpCompletionOption.ResponseContentRead, timeout.Token);
                var bytesBody = await res.Content.ReadAsByteArrayAsync(timeout.Token);
                sw.Stop();

                var headers = res.Headers.Concat(res.Content.Headers)
                    .Select(h => new KeyValuePair<string, string>(h.Key, string.Join(", ", h.Value))).ToList();
                var cookies = res.Headers.TryGetValues("Set-Cookie", out var sc) ? sc.ToList() : new List<string>();
                var mediaType = res.Content.Headers.ContentType?.MediaType ?? "";
                var binary = IsBinaryType(mediaType, bytesBody);
                var text = binary ? "" : Decode(bytesBody, res.Content.Headers.ContentType?.CharSet);
                var (pretty, isJson) = binary ? ("", false) : PrettyBody(text, mediaType);

                return new ApiResponse
                {
                    Status = (int)res.StatusCode,
                    Reason = res.ReasonPhrase ?? res.StatusCode.ToString(),
                    Milliseconds = sw.ElapsedMilliseconds,
                    SizeBytes = bytesBody.LongLength,
                    Body = binary ? $"Binary response ({mediaType}, {bytesBody.Length:N0} bytes). Use Save to keep it as a file." : pretty,
                    RawBody = text,
                    IsJson = isJson,
                    IsBinary = binary,
                    Bytes = bytesBody,
                    ContentType = mediaType,
                    Headers = headers,
                    Cookies = cookies,
                    FinalUrl = res.RequestMessage?.RequestUri?.ToString() ?? url,
                    SentRequest = sent,
                };
            }
            catch (OperationCanceledException) when (ct.IsCancellationRequested)
            {
                return new ApiResponse { Milliseconds = sw.ElapsedMilliseconds, Error = "Request cancelled." };
            }
            catch (OperationCanceledException)
            {
                return new ApiResponse { Milliseconds = sw.ElapsedMilliseconds, Error = $"Timed out after {r.TimeoutSeconds} seconds (change it under Settings)." };
            }
            catch (UriFormatException ex)
            {
                return new ApiResponse { Milliseconds = sw.ElapsedMilliseconds, Error = "That URL is not valid: " + ex.Message };
            }
            catch (Exception ex)
            {
                var inner = ex.InnerException?.Message ?? ex.Message;
                if (inner.Contains("SSL", StringComparison.OrdinalIgnoreCase) || inner.Contains("certificate", StringComparison.OrdinalIgnoreCase))
                    inner += " (turn off \"Verify SSL\" under Settings to allow self-signed certificates)";
                return new ApiResponse { Milliseconds = sw.ElapsedMilliseconds, Error = inner };
            }
        }

        private static StringContent Raw(string text, string mediaType)
        {
            // Exactly "Content-Type: application/json" like Postman (no "; charset=utf-8" suffix).
            var c = new StringContent(text, new UTF8Encoding(false));
            c.Headers.ContentType = new MediaTypeHeaderValue(mediaType);
            return c;
        }

        /// <summary>Resolved URL + enabled params (+ API key in query) with correct escaping; a #fragment is never sent.</summary>
        public static string BuildUrl(string url, IList<(string Key, string Value)> query, (string Key, string Value)? apiKey = null)
        {
            url = url.Trim();
            if (!Regex.IsMatch(url, "^[a-zA-Z][a-zA-Z0-9+.-]*://")) url = "http://" + url;
            var hash = url.IndexOf('#');
            if (hash >= 0) url = url[..hash];

            // The URL box already contains the enabled params (kept in sync by the editor): add only what is missing.
            var inUrl = ApiUrl.Split(url).Params;
            var q = query.Where(p => !inUrl.Any(e => e.Key == p.Key && e.Value == p.Value)).ToList();
            if (apiKey is { } k && !inUrl.Any(e => e.Key == k.Key && e.Value == k.Value)) q.Add(k);
            if (q.Count == 0) return url;
            return url + (url.Contains('?') ? (url.EndsWith('?') || url.EndsWith('&') ? "" : "&") : "?")
                   + string.Join("&", q.Select(p => $"{Uri.EscapeDataString(p.Key)}={Uri.EscapeDataString(p.Value)}"));
        }

        private static string DescribeRequest(HttpRequestMessage m)
        {
            var sb = new StringBuilder();
            sb.Append(m.Method).Append(' ').Append(m.RequestUri!.PathAndQuery).Append(" HTTP/1.1\n");
            sb.Append("Host: ").Append(m.RequestUri.Authority).Append('\n');
            foreach (var h in m.Headers)
                sb.Append(h.Key).Append(": ").Append(h.Key.Equals("Authorization", StringComparison.OrdinalIgnoreCase) ? "(hidden)" : string.Join(", ", h.Value)).Append('\n');
            if (m.Content != null)
                foreach (var h in m.Content.Headers) sb.Append(h.Key).Append(": ").Append(string.Join(", ", h.Value)).Append('\n');
            return sb.ToString().TrimEnd();
        }

        private static string MimeFor(string path) => Path.GetExtension(path).ToLowerInvariant() switch
        {
            ".png" => "image/png", ".jpg" or ".jpeg" => "image/jpeg", ".gif" => "image/gif", ".webp" => "image/webp",
            ".pdf" => "application/pdf", ".json" => "application/json", ".txt" => "text/plain", ".csv" => "text/csv",
            ".xml" => "application/xml", ".html" or ".htm" => "text/html", ".zip" => "application/zip", _ => "application/octet-stream",
        };

        private static bool IsBinaryType(string mediaType, byte[] bytes)
        {
            var m = mediaType.ToLowerInvariant();
            if (m.StartsWith("image/") || m.StartsWith("audio/") || m.StartsWith("video/") || m.StartsWith("font/")) return !m.Contains("svg");
            if (m is "application/pdf" or "application/zip" or "application/octet-stream" or "application/gzip" or "application/x-tar") return true;
            if (m.Contains("spreadsheet") || m.Contains("wordprocessing") || m.Contains("presentation")) return true;
            return m == "" && bytes.Take(512).Any(b => b == 0); // unknown type with NUL bytes
        }

        private static string Decode(byte[] bytes, string? charset)
        {
            try { if (!string.IsNullOrWhiteSpace(charset)) return Encoding.GetEncoding(charset.Trim('"')).GetString(bytes); }
            catch { /* unknown charset: UTF-8 */ }
            return new UTF8Encoding(false).GetString(bytes);
        }

        private static (string Text, bool IsJson) PrettyBody(string text, string mediaType)
        {
            var t = text.TrimStart();
            if (mediaType.Contains("json") || t.StartsWith("{") || t.StartsWith("["))
            {
                try
                {
                    using var doc = JsonDocument.Parse(text);
                    return (JsonSerializer.Serialize(doc.RootElement, new JsonSerializerOptions
                    {
                        WriteIndented = true,
                        Encoder = System.Text.Encodings.Web.JavaScriptEncoder.UnsafeRelaxedJsonEscaping,
                    }), true);
                }
                catch { /* not valid JSON: show as is */ }
            }
            if ((mediaType.Contains("xml") && !mediaType.Contains("html")) || t.StartsWith("<?xml"))
            {
                try { return (System.Xml.Linq.XDocument.Parse(text).ToString(), false); } catch { }
            }
            return (text, false);
        }
    }
}
