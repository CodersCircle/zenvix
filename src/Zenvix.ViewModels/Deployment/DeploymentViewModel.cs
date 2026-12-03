using System.Net.Sockets;
using System.Net.Http;
using System.Net;
using System;
using System.Collections.ObjectModel;
using System.Diagnostics;
using System.Linq;
using System.Threading;
using System.Threading.Tasks;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;
using Zenvix.Core.Models;
using Zenvix.Core.Services;
using Zenvix.Modules.Deployment;
using Zenvix.Runtime.Services;
using Zenvix.ViewModels.Services;

namespace Zenvix.ViewModels.Deployment
{
    /// <summary>One local website in the "Share Demo" list.</summary>
    public partial class ShareItem : ObservableObject
    {
        public Website Website { get; }
        public ShareItem(Website website) => Website = website;

        public string Name => Website.Name;
        public string Domain => Website.Domain;

        [ObservableProperty] private bool _isSharing;
        [ObservableProperty] private bool _isBusy;
        [ObservableProperty] private string? _publicUrl;
        /// <summary>How long the demo stays available, e.g. "Live demo ends 13 Dec".</summary>
        [ObservableProperty] private string? _expiryText;
    }

    public partial class DeploymentViewModel : ObservableObject
    {
        private readonly IDeploymentStore _store;
        private readonly ISshDeployService _ssh;
        private readonly IGitDeployService _git;
        private readonly IShareTunnelService _tunnels;
        private readonly IDemoShareService _demos;
        private readonly IRuntimeConfigGenerator _config;
        private readonly Timer _demoTimer;
        private readonly IServicesOrchestrator _services;
        private readonly IRuntimeStateManager _state;
        private readonly IWebsiteOrchestrator _sites;
        private readonly IDialogService _dialogs;
        private readonly IClipboardService _clipboard;
        private readonly IDispatcherService _dispatcher;
        private CancellationTokenSource? _cts;

        public ObservableCollection<ShareItem> ShareItems { get; } = new();
        [ObservableProperty] private string _demoLimitsText = "";
        public ObservableCollection<DeploymentProfile> Profiles { get; } = new();
        public ObservableCollection<string> ActivityLog { get; } = new();
        /// <summary>All of the user's projects (the same list as the Websites page).</summary>
        public ObservableCollection<Website> Websites => _sites.Websites;

        /// <summary>Folders of the selected project that can be uploaded on their own ("" = whole project).</summary>
        public ObservableCollection<string> SubFolders { get; } = new();
        public const string WholeProject = "(whole project)";
        [ObservableProperty] private string? _folderToLeaveOut;

        /// <summary>0 = Share Demo, 1 = Deploy to Server</summary>
        [ObservableProperty] private int _selectedTab;
        [ObservableProperty] private bool _isBusy;
        [ObservableProperty] private string _commitMessage = string.Empty;
        [ObservableProperty] private string? _gitVersion;

        [ObservableProperty]
        [NotifyPropertyChangedFor(nameof(HasProfile), nameof(IsSsh), nameof(IsGit), nameof(IsPasswordAuth),
            nameof(IsKeyAuth), nameof(SshPassword), nameof(KeyPassphrase))]
        private DeploymentProfile? _selectedProfile;

        [ObservableProperty] private Website? _selectedWebsiteForProfile;

        public bool HasProfile => SelectedProfile != null;

        public bool IsSsh
        {
            get => SelectedProfile?.Method == DeployMethod.Ssh;
            set { if (value && SelectedProfile != null) { SelectedProfile.Method = DeployMethod.Ssh; OnPropertyChanged(); OnPropertyChanged(nameof(IsGit)); } }
        }
        public bool IsGit
        {
            get => SelectedProfile?.Method == DeployMethod.Git;
            set { if (value && SelectedProfile != null) { SelectedProfile.Method = DeployMethod.Git; OnPropertyChanged(); OnPropertyChanged(nameof(IsSsh)); } }
        }
        public bool IsPasswordAuth
        {
            get => SelectedProfile?.AuthMode == SshAuthMode.Password;
            set { if (value && SelectedProfile != null) { SelectedProfile.AuthMode = SshAuthMode.Password; OnPropertyChanged(); OnPropertyChanged(nameof(IsKeyAuth)); } }
        }
        public bool IsKeyAuth
        {
            get => SelectedProfile?.AuthMode == SshAuthMode.PrivateKey;
            set { if (value && SelectedProfile != null) { SelectedProfile.AuthMode = SshAuthMode.PrivateKey; OnPropertyChanged(); OnPropertyChanged(nameof(IsPasswordAuth)); } }
        }
        public string SshPassword
        {
            get => SelectedProfile?.Password ?? "";
            set { if (SelectedProfile != null) SelectedProfile.Password = value; }
        }
        public string KeyPassphrase
        {
            get => SelectedProfile?.Passphrase ?? "";
            set { if (SelectedProfile != null) SelectedProfile.Passphrase = value; }
        }

        public DeploymentViewModel(
            IDeploymentStore store, ISshDeployService ssh, IGitDeployService git, IShareTunnelService tunnels,
            IServicesOrchestrator services, IRuntimeStateManager state, IWebsiteOrchestrator sites, IDialogService dialogs,
            IClipboardService clipboard, IDispatcherService dispatcher, IDemoShareService demos, IRuntimeConfigGenerator config)
        {
            _demos = demos; _config = config;
            _store = store; _ssh = ssh; _git = git; _tunnels = tunnels; _services = services;
            _state = state; _sites = sites; _dialogs = dialogs; _clipboard = clipboard; _dispatcher = dispatcher;

            foreach (var p in _store.Load()) Profiles.Add(p);
            SelectedProfile = Profiles.FirstOrDefault();
            RefreshSubFolders();

            _sites.Websites.CollectionChanged += (_, _) => _dispatcher.BeginInvoke(SyncShareItems);
            SyncShareItems();
            _demoTimer = new Timer(_ => _dispatcher.BeginInvoke(() => _ = StopExpiredDemosAsync()), null, TimeSpan.FromMinutes(1), TimeSpan.FromMinutes(1));
            _ = Task.Run(async () =>
            {
                await RefreshDemoLimitsAsync();
                var v = await _git.GetGitVersionAsync();
                _dispatcher.BeginInvoke(() => GitVersion = v);
            });
        }

        private void SyncShareItems()
        {
            foreach (var w in _sites.Websites.Where(w => ShareItems.All(s => s.Website.Id != w.Id)).ToList())
                ShareItems.Add(new ShareItem(w));
            foreach (var gone in ShareItems.Where(s => _sites.Websites.All(w => w.Id != s.Website.Id)).ToList())
            {
                _tunnels.Stop(gone.Website.Id.ToString());
                ShareItems.Remove(gone);
            }
        }

        private IProgress<string> NewLog() => new Progress<string>(line => _dispatcher.BeginInvoke(() =>
        {
            ActivityLog.Add($"[{DateTime.Now:HH:mm:ss}] {line}");
            while (ActivityLog.Count > 500) ActivityLog.RemoveAt(0);
        }));

        // ───────────────────────── Share Demo ─────────────────────────

        [RelayCommand]
        private async Task ToggleShare(ShareItem? item)
        {
            if (item == null || item.IsBusy) return;
            var key = item.Website.Id.ToString();

            if (item.IsSharing)
            {
                await StopShareAsync(item);
                NewLog().Report($"Stopped sharing {item.Name}.");
                return;
            }

            item.IsBusy = true;
            var log = NewLog();
            try
            {
                var live = ShareItems.Count(s => s != item && _tunnels.IsSharing(s.Website.Id.ToString()));
                var decision = await _demos.CheckAsync(key, live);
                if (!decision.Allowed) { log.Report($"✖ {decision.Message}"); return; }

                var origin = await PrepareLocalSiteAsync(item.Website, log);
                if (origin == null) return;

                var result = await _tunnels.StartAsync(key, origin.Value.Url, origin.Value.HostHeader, log);
                if (!result.Success || result.PublicUrl == null)
                {
                    log.Report($"✖ {result.Message}");
                    await RemoveShareServerAsync(item.Website);
                    return;
                }

                var link = await _demos.PublishAsync(key, item.Name, result.PublicUrl);
                if (!link.Allowed || link.Url == null)
                {
                    log.Report($"✖ {link.Message}");
                    await StopShareAsync(item);
                    return;
                }
                if (link.Message.Length > 0) log.Report(link.Message);

                item.PublicUrl = link.Url;
                item.ExpiryText = link.ExpiresUtc is DateTime end ? $"Live demo ends {end.ToLocalTime():d MMM yyyy}" : null;
                item.IsSharing = true;
                log.Report($"✔ {item.Name} is live at {link.Url}");
            }
            catch (Exception ex)
            {
                log.Report($"✖ Sharing failed: {ex.Message}");
                await StopShareAsync(item);
            }
            finally { item.IsBusy = false; }
        }

        /// <summary>Starts everything the project needs and returns the local address the tunnel should open.</summary>
        private async Task<(string Url, string? HostHeader)?> PrepareLocalSiteAsync(Website site, IProgress<string> log)
        {
            var php = _services.Instances.FirstOrDefault(i => i.Type == RuntimeServiceType.PhpFpm);
            var needsStart = site.Status != WebsiteStatus.Running
                             || (!site.IsDevServerProject && php != null && php.Status != ServiceStatus.Running);
            if (needsStart)
            {
                log.Report($"Starting {site.Name} ...");
                if (!await _sites.DeployWebsiteAsync(site)) { log.Report($"✖ {site.Name} could not be started: {site.Notes}"); return null; }
            }

            if (site.IsDevServerProject)
            {
                if (site.DevPort is not int devPort) { log.Report($"✖ {site.Name} has no dev server port."); return null; }
                return await AnswersAsync($"http://localhost:{devPort}", log) ? ($"http://localhost:{devPort}", $"localhost:{devPort}") : null;
            }

            var nginx = _services.Instances.FirstOrDefault(i => i.Type == RuntimeServiceType.Nginx);
            if (nginx == null) { log.Report("✖ Nginx service not found."); return null; }

            var port = FreePort();
            _config.GenerateShareVHost(site, port);
            var ok = nginx.Status == ServiceStatus.Running ? await _services.RestartAsync(nginx.Id) : await _services.StartAsync(nginx.Id);
            if (!ok) { log.Report($"✖ Nginx could not start: {nginx.Notes}"); _config.RemoveShareVHost(site); return null; }

            var url = $"http://127.0.0.1:{port}";
            if (await AnswersAsync(url, log)) return (url, null);
            await RemoveShareServerAsync(site);
            return null;
        }

        /// <summary>Never publish a link that only shows "502 Bad Gateway": the local site has to answer first.</summary>
        private static async Task<bool> AnswersAsync(string url, IProgress<string> log)
        {
            using var http = new HttpClient(new HttpClientHandler { AllowAutoRedirect = false }) { Timeout = TimeSpan.FromSeconds(45) };
            var problem = "";
            for (var attempt = 0; attempt < 3; attempt++)
            {
                try
                {
                    using var response = await http.GetAsync(url);
                    var code = (int)response.StatusCode;
                    if (code is not (502 or 503 or 504))
                    {
                        if (code >= 500) log.Report($"Note: the site itself answers with error {code}. Check its logs.");
                        return true;
                    }
                    problem = $"the web server answered {code} (PHP is not responding)";
                }
                catch (Exception ex) when (ex is HttpRequestException or TaskCanceledException) { problem = ex.Message; }
                await Task.Delay(2000);
            }
            log.Report($"✖ Not shared: {problem}. Check Logs → PHP / Nginx, then try again.");
            return false;
        }

        private static int FreePort()
        {
            var listener = new TcpListener(IPAddress.Loopback, 0);
            listener.Start();
            var port = ((IPEndPoint)listener.LocalEndpoint).Port;
            listener.Stop();
            return port;
        }

        private async Task RemoveShareServerAsync(Website site)
        {
            if (site.IsDevServerProject) return;
            _config.RemoveShareVHost(site);
            var nginx = _services.Instances.FirstOrDefault(i => i.Type == RuntimeServiceType.Nginx);
            if (nginx?.Status == ServiceStatus.Running) await _services.RestartAsync(nginx.Id);
        }

        private async Task StopShareAsync(ShareItem item)
        {
            var key = item.Website.Id.ToString();
            _tunnels.Stop(key);
            item.IsSharing = false;
            item.PublicUrl = null;
            item.ExpiryText = null;
            await RemoveShareServerAsync(item.Website);
            await _demos.ReleaseAsync(key);
        }

        private async Task RefreshDemoLimitsAsync()
        {
            var limits = await _demos.GetLimitsAsync();
            _dispatcher.BeginInvoke(() => DemoLimitsText = limits.Enabled
                ? $"Each project can be live for {limits.Days} days, {limits.MaxLive} at a time."
                : "Live demos are switched off at the moment.");
        }

        /// <summary>Closes demos whose time is up (also when the admin shortens or switches off demos).</summary>
        private async Task StopExpiredDemosAsync()
        {
            if (!ShareItems.Any(s => s.IsSharing)) return;
            var limits = await _demos.GetLimitsAsync();
            foreach (var item in ShareItems.Where(s => s.IsSharing).ToList())
            {
                var expires = _demos.ExpiresUtc(item.Website.Id.ToString());
                if (limits.Enabled && (expires == null || expires > DateTime.UtcNow)) continue;
                await StopShareAsync(item);
                NewLog().Report($"Live demo of {item.Name} ended.");
            }
        }

        [RelayCommand]
        private void CopyShareUrl(ShareItem? item)
        {
            if (item?.PublicUrl == null) return;
            _clipboard.SetText(item.PublicUrl);
            NewLog().Report($"Copied {item.PublicUrl}");
        }

        [RelayCommand]
        private void OpenUrl(string? url)
        {
            if (string.IsNullOrWhiteSpace(url)) return;
            Process.Start(new ProcessStartInfo(url) { UseShellExecute = true });
        }

        // ───────────────────────── Profiles ─────────────────────────

        [RelayCommand]
        private void AddProfile()
        {
            var p = new DeploymentProfile { Name = $"Deployment {Profiles.Count + 1}" };
            var site = _sites.Websites.FirstOrDefault();
            if (site != null) { p.Name = site.Name; p.LocalPath = site.LocalPath; }
            Profiles.Add(p);
            SelectedProfile = p;
            SaveProfiles();
        }

        [RelayCommand]
        private void RemoveProfile()
        {
            if (SelectedProfile == null) return;
            if (!_dialogs.Confirm("Remove deployment", $"Remove the deployment \"{SelectedProfile.Name}\"? Your files are not touched.")) return;
            Profiles.Remove(SelectedProfile);
            SelectedProfile = Profiles.FirstOrDefault();
            SaveProfiles();
        }

        [RelayCommand]
        private void SaveProfiles()
        {
            _store.Save(Profiles);
            // Refresh list captions after renames.
            var selected = SelectedProfile;
            var items = Profiles.ToList();
            Profiles.Clear();
            foreach (var p in items) Profiles.Add(p);
            SelectedProfile = selected;
        }

        partial void OnSelectedProfileChanged(DeploymentProfile? value) => RefreshSubFolders();

        /// <summary>Top-level folders of the project, for "upload only this folder" / "leave out this folder".</summary>
        private void RefreshSubFolders()
        {
            var wanted = new System.Collections.Generic.List<string> { WholeProject };
            var root = SelectedProfile?.LocalPath;
            if (!string.IsNullOrWhiteSpace(root) && System.IO.Directory.Exists(root))
            {
                try
                {
                    var skip = new[] { ".git", "node_modules", "vendor", ".idea", ".vscode", "bin", "obj" };
                    wanted.AddRange(System.IO.Directory.GetDirectories(root).Select(System.IO.Path.GetFileName)
                        .Where(n => n != null && !skip.Contains(n, StringComparer.OrdinalIgnoreCase))
                        .OrderBy(n => n, StringComparer.OrdinalIgnoreCase)!);
                }
                catch { /* unreadable folder: only "whole project" is offered */ }
            }

            // Update in place (never Clear): the drop-down keeps "(whole project)" selected instead of going blank.
            for (var i = SubFolders.Count - 1; i >= 1; i--)
                if (!wanted.Contains(SubFolders[i])) SubFolders.RemoveAt(i);
            if (SubFolders.Count == 0) SubFolders.Add(WholeProject);
            for (var i = 1; i < wanted.Count; i++)
                if (!SubFolders.Contains(wanted[i])) SubFolders.Insert(Math.Min(i, SubFolders.Count), wanted[i]);

            OnPropertyChanged(nameof(SelectedSubFolder));
            OnPropertyChanged(nameof(UploadSummary));
        }

        public string SelectedSubFolder
        {
            get => string.IsNullOrWhiteSpace(SelectedProfile?.SubFolder) ? WholeProject : SelectedProfile!.SubFolder;
            set
            {
                if (SelectedProfile == null || value == null) return;
                SelectedProfile.SubFolder = value == WholeProject ? string.Empty : value;
                OnPropertyChanged();
                OnPropertyChanged(nameof(UploadSummary));
                _store.Save(Profiles);
            }
        }

        /// <summary>What will really be sent, in plain words.</summary>
        public string UploadSummary =>
            SelectedProfile == null ? "" :
            string.IsNullOrWhiteSpace(SelectedProfile.SubFolder)
                ? $"Uploads everything in {SelectedProfile.LocalPath}"
                : $"Uploads only {SelectedProfile.UploadPath} (its files go straight into the remote folder)";

        [RelayCommand]
        private void LeaveOutFolder()
        {
            if (SelectedProfile == null || string.IsNullOrWhiteSpace(FolderToLeaveOut) || FolderToLeaveOut == WholeProject) return;
            var parts = SelectedProfile.Excludes.Split(',', StringSplitOptions.TrimEntries | StringSplitOptions.RemoveEmptyEntries).ToList();
            if (!parts.Contains(FolderToLeaveOut, StringComparer.OrdinalIgnoreCase)) parts.Add(FolderToLeaveOut);
            SelectedProfile.Excludes = string.Join(", ", parts);
            FolderToLeaveOut = null;
            _store.Save(Profiles);
            var p = SelectedProfile; SelectedProfile = null; SelectedProfile = p;
        }

        partial void OnSelectedWebsiteForProfileChanged(Website? value)
        {
            if (value == null || SelectedProfile == null) return;
            SelectedProfile.LocalPath = value.LocalPath;
            SelectedProfile.SubFolder = string.Empty;
            if (SelectedProfile.Name.StartsWith("Deployment ") || string.IsNullOrWhiteSpace(SelectedProfile.Name))
                SelectedProfile.Name = value.Name;
            var p = SelectedProfile; SelectedProfile = null; SelectedProfile = p; // refresh bindings
        }

        [RelayCommand]
        private void BrowseLocalFolder()
        {
            if (SelectedProfile == null) return;
            var path = _dialogs.OpenFolderDialog(SelectedProfile.LocalPath);
            if (path == null) return;
            SelectedProfile.LocalPath = path;
            SelectedProfile.SubFolder = string.Empty;
            var p = SelectedProfile; SelectedProfile = null; SelectedProfile = p;
        }

        [RelayCommand]
        private void BrowseKey()
        {
            if (SelectedProfile == null) return;
            var file = _dialogs.OpenFileDialog("Select SSH private key", "Private keys|*.pem;*.key;id_*;*.ppk|All files|*.*");
            if (file == null) return;
            SelectedProfile.PrivateKeyPath = file;
            var p = SelectedProfile; SelectedProfile = null; SelectedProfile = p;
        }

        [RelayCommand]
        private void ForgetHostKey()
        {
            if (SelectedProfile == null) return;
            SelectedProfile.HostFingerprint = null;
            SaveProfiles();
            NewLog().Report("Saved server fingerprint cleared. It will be trusted again on next connect.");
        }

        // ───────────────────────── Deploy ─────────────────────────

        [RelayCommand]
        private Task TestConnection() => RunBusy(async (p, log, ct) =>
            p.Method == DeployMethod.Ssh
                ? await _ssh.TestConnectionAsync(p, log, ct)
                : await _git.ConnectAsync(p, log, ct));

        [RelayCommand]
        private Task Deploy() => RunBusy(async (p, log, ct) =>
        {
            var ok = p.Method == DeployMethod.Ssh
                ? await _ssh.DeployAsync(p, log, ct)
                : await _git.DeployAsync(p, CommitMessage, log, ct);
            p.LastDeployedAt = DateTime.Now;
            p.LastResult = ok ? "Success" : "Failed";
            if (ok) _dispatcher.BeginInvoke(() => CommitMessage = string.Empty);
            return ok;
        });

        [RelayCommand]
        private void Cancel() => _cts?.Cancel();

        [RelayCommand]
        private void ClearLog() => ActivityLog.Clear();

        private async Task RunBusy(Func<DeploymentProfile, IProgress<string>, CancellationToken, Task<bool>> work)
        {
            if (SelectedProfile == null || IsBusy) return;
            IsBusy = true;
            _cts = new CancellationTokenSource();
            var profile = SelectedProfile;
            try
            {
                await work(profile, NewLog(), _cts.Token);
            }
            catch (Exception ex)
            {
                NewLog().Report($"✖ {ex.Message}");
            }
            finally
            {
                _store.Save(Profiles); // keep fingerprint / last result
                IsBusy = false;
                _cts.Dispose();
                _cts = null;
            }
        }
    }
}
