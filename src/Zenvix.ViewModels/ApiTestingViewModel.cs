using System;
using System.Collections.Generic;
using System.Collections.ObjectModel;
using System.Linq;
using System.Threading;
using System.Threading.Tasks;
using CommunityToolkit.Mvvm.ComponentModel;
using CommunityToolkit.Mvvm.Input;
using Zenvix.Core.Services;
using Zenvix.Modules.ApiTesting;

namespace Zenvix.ViewModels
{
    /// <summary>One editable row in the Params / Headers / Form / Variables tables.</summary>
    public partial class KvRow : ObservableObject
    {
        [ObservableProperty] private bool _enabled = true;
        [ObservableProperty] private string _key = "";
        [ObservableProperty] private string _value = "";

        public KvRow() { }
        public KvRow(KeyValue kv) { _enabled = kv.Enabled; _key = kv.Key; _value = kv.Value; }
        public KeyValue ToModel() => new() { Enabled = Enabled, Key = Key ?? "", Value = Value ?? "" };
    }

    public partial class ApiCollectionItem : ObservableObject
    {
        public ApiCollection Model { get; }
        public ObservableCollection<ApiRequest> Requests { get; }
        [ObservableProperty] private string _name;

        public ApiCollectionItem(ApiCollection model)
        {
            Model = model;
            _name = model.Name;
            Requests = new ObservableCollection<ApiRequest>(model.Requests);
        }

        partial void OnNameChanged(string value) => Model.Name = value;
    }

    public sealed class ApiHistoryItem
    {
        public ApiHistoryEntry Model { get; }
        public ApiHistoryItem(ApiHistoryEntry m) => Model = m;
        public string Method => Model.Request.Method;
        public string Url => Model.Request.Url;
        public string Info => $"{(Model.Status == 0 ? "ERR" : Model.Status.ToString())} · {Model.Milliseconds} ms · {Model.Time:HH:mm:ss}";
    }

    /// <summary>API Testing: a Postman-style request runner for locally hosted (and any) APIs.</summary>
    public partial class ApiTestingViewModel : ObservableObject
    {
        private readonly IApiTestingService _api;
        private readonly IClipboardService _clipboard;
        private readonly IDialogService _dialogs;
        private CancellationTokenSource? _cts;
        private Guid? _editingId;
        private bool _syncing;                 // true while the URL box and the Params table update each other
        private ApiResponse? _last;

        public string[] Methods { get; } = { "GET", "POST", "PUT", "PATCH", "DELETE", "HEAD", "OPTIONS" };
        public BodyKind[] BodyKinds { get; } = Enum.GetValues<BodyKind>();
        public int[] Timeouts { get; } = { 0, 5, 10, 30, 60, 120, 300 };
        public AuthKind[] AuthKinds { get; } = Enum.GetValues<AuthKind>();

        public ObservableCollection<ApiCollectionItem> Collections { get; } = new();
        public ObservableCollection<ApiHistoryItem> History { get; } = new();
        public ObservableCollection<ApiEnvironment> Environments { get; } = new();
        public ObservableCollection<KvRow> EnvVariables { get; } = new();

        // ── request editor ──
        public ObservableCollection<KvRow> QueryRows { get; } = new();
        public ObservableCollection<KvRow> HeaderRows { get; } = new();
        public ObservableCollection<KvRow> FormRows { get; } = new();

        [ObservableProperty] private string _requestName = "New request";
        [ObservableProperty] private string _method = "GET";
        [ObservableProperty] private string _url = "{{baseUrl}}/";
        [ObservableProperty] private bool _followRedirects = true;
        [ObservableProperty] private int _timeoutSeconds = 60;
        [ObservableProperty] private bool _verifySsl = true;
        [ObservableProperty]
        [NotifyPropertyChangedFor(nameof(ShowRawBody), nameof(ShowFormBody), nameof(IsJsonBody))]
        private BodyKind _bodyKind = BodyKind.None;
        [ObservableProperty] private string _body = "";
        [ObservableProperty]
        [NotifyPropertyChangedFor(nameof(IsBearer), nameof(IsApiKey), nameof(IsBasic))]
        private AuthKind _auth = AuthKind.None;
        [ObservableProperty] private string _token = "";
        [ObservableProperty] private string _apiKeyName = "X-API-Key";
        [ObservableProperty] private string _apiKeyValue = "";
        [ObservableProperty] private bool _apiKeyInQuery;
        [ObservableProperty] private string _basicUser = "";
        [ObservableProperty] private string _basicPassword = "";
        [ObservableProperty] private ApiCollectionItem? _selectedCollection;
        [ObservableProperty] private ApiEnvironment? _selectedEnvironment;
        [ObservableProperty] private bool _isEnvironmentEditorOpen;

        public bool ShowRawBody => BodyKind is BodyKind.Json or BodyKind.Text or BodyKind.Xml or BodyKind.Html or BodyKind.JavaScript;
        public bool IsJsonBody => BodyKind == BodyKind.Json;
        public bool ShowFormBody => BodyKind is BodyKind.FormData or BodyKind.UrlEncoded;
        public bool IsBearer => Auth == AuthKind.Bearer;
        public bool IsApiKey => Auth == AuthKind.ApiKey;
        public bool IsBasic => Auth == AuthKind.Basic;

        // ── response ──
        [ObservableProperty] private bool _isSending;
        [ObservableProperty] private bool _hasResponse;
        [ObservableProperty] private string _statusText = "";
        [ObservableProperty] private bool _isSuccess;
        [ObservableProperty] private string _timeText = "";
        [ObservableProperty] private string _sizeText = "";
        [ObservableProperty] private string _responseBody = "";
        [ObservableProperty] private string _rawResponseBody = "";
        [ObservableProperty] private string _sentRequest = "";
        [ObservableProperty] private string _resolvedUrl = "";
        [ObservableProperty] private string _notice = "";
        [ObservableProperty] private bool _hasBinary;
        [ObservableProperty] private bool _hasCookies;
        public ObservableCollection<KeyValuePair<string, string>> ResponseHeaders { get; } = new();
        public ObservableCollection<string> ResponseCookies { get; } = new();

        public ApiTestingViewModel(IApiTestingService api, IClipboardService clipboard, IDialogService dialogs)
        {
            _api = api;
            _clipboard = clipboard;
            _dialogs = dialogs;
            QueryRows.CollectionChanged += OnQueryRowsChanged;
            foreach (var c in api.Workspace.Collections) Collections.Add(new ApiCollectionItem(c));
            foreach (var h in api.Workspace.History) History.Add(new ApiHistoryItem(h));
            foreach (var e in api.Workspace.Environments) Environments.Add(e);
            SelectedCollection = Collections.FirstOrDefault();
            SelectedEnvironment = Environments.FirstOrDefault(e => e.Name == api.Workspace.ActiveEnvironment) ?? Environments.FirstOrDefault();
            var first = SelectedCollection?.Requests.FirstOrDefault();
            if (first != null) Load(first); else NewRequest();
        }

        partial void OnSelectedEnvironmentChanged(ApiEnvironment? value)
        {
            EnvVariables.Clear();
            if (value == null) return;
            foreach (var v in value.Variables) EnvVariables.Add(new KvRow(v));
            _api.Workspace.ActiveEnvironment = value.Name;
            _api.Save();
        }

        private void Load(ApiRequest r)
        {
            _editingId = r.Id;
            RequestName = r.Name; Method = r.Method; Url = r.Url;
            BodyKind = r.BodyKind; Body = r.Body;
            Auth = r.Auth; Token = r.Token; ApiKeyName = r.ApiKeyName; ApiKeyValue = r.ApiKeyValue; ApiKeyInQuery = r.ApiKeyInQuery;
            BasicUser = r.BasicUser; BasicPassword = r.BasicPassword;
            FollowRedirects = r.FollowRedirects; TimeoutSeconds = r.TimeoutSeconds; VerifySsl = r.VerifySsl;
            _syncing = true;
            try { Fill(QueryRows, r.Query); } finally { _syncing = false; }
            Fill(HeaderRows, r.Headers); Fill(FormRows, r.Form);
            SyncRowsFromUrl();
        }

        private void Fill(ObservableCollection<KvRow> rows, IEnumerable<KeyValue> items)
        {
            rows.Clear();
            foreach (var i in items)
            {
                rows.Add(new KvRow(i)); // query rows get their change handler in OnQueryRowsChanged
            }
        }

        // ── Params tab <-> URL box (like Postman: edit either, the other follows) ──

        partial void OnUrlChanged(string value)
        {
            if (_syncing) return;
            // A pasted cURL command fills the whole request.
            if (value.TrimStart().StartsWith("curl ", StringComparison.OrdinalIgnoreCase)
                && CurlConverter.FromCurl(value) is { } imported)
            {
                _syncing = true;
                try { _editingId = null; Load(imported); Notice = "Imported from cURL."; }
                finally { _syncing = false; }
                return;
            }
            SyncRowsFromUrl();
        }

        /// <summary>The URL's query string becomes the enabled rows (disabled rows are kept at the end).</summary>
        private void SyncRowsFromUrl()
        {
            if (_syncing) return;
            _syncing = true;
            try
            {
                var (_, fromUrl) = ApiUrl.Split(Url ?? "");
                var disabled = QueryRows.Where(r => !r.Enabled).ToList();
                var enabled = QueryRows.Where(r => r.Enabled).ToList();
                // update in place where possible so the grid keeps focus while typing
                for (var i = 0; i < fromUrl.Count; i++)
                {
                    if (i < enabled.Count) { enabled[i].Key = fromUrl[i].Key; enabled[i].Value = fromUrl[i].Value; }
                    else QueryRows.Insert(i, NewQueryRow(fromUrl[i]));
                }
                for (var i = enabled.Count - 1; i >= fromUrl.Count; i--) QueryRows.Remove(enabled[i]);
                _ = disabled;
            }
            finally { _syncing = false; }
        }

        private static KvRow NewQueryRow(KeyValue kv) => new(kv);

        private void OnQueryRowsChanged(object? sender, System.Collections.Specialized.NotifyCollectionChangedEventArgs e)
        {
            if (e.NewItems != null)
                foreach (KvRow row in e.NewItems) { row.PropertyChanged -= RowChanged; row.PropertyChanged += RowChanged; }
            SyncUrlFromRows();
        }

        private void RowChanged(object? s, System.ComponentModel.PropertyChangedEventArgs e) => SyncUrlFromRows();

        private void SyncUrlFromRows()
        {
            if (_syncing) return;
            _syncing = true;
            try
            {
                var (baseUrl, _) = ApiUrl.Split(Url ?? "");
                Url = ApiUrl.Join(baseUrl, QueryRows.Select(r => r.ToModel()));
            }
            finally { _syncing = false; }
        }

        private static List<KeyValue> Rows(IEnumerable<KvRow> rows) =>
            rows.Where(r => !string.IsNullOrWhiteSpace(r.Key) || !string.IsNullOrWhiteSpace(r.Value)).Select(r => r.ToModel()).ToList();

        private ApiRequest Build() => new()
        {
            Id = _editingId ?? Guid.NewGuid(),
            Name = string.IsNullOrWhiteSpace(RequestName) ? "Untitled" : RequestName.Trim(),
            Method = Method, Url = Url ?? "",
            Query = Rows(QueryRows), Headers = Rows(HeaderRows), Form = Rows(FormRows),
            BodyKind = BodyKind, Body = Body ?? "",
            Auth = Auth, Token = Token ?? "", ApiKeyName = ApiKeyName ?? "", ApiKeyValue = ApiKeyValue ?? "", ApiKeyInQuery = ApiKeyInQuery,
            BasicUser = BasicUser ?? "", BasicPassword = BasicPassword ?? "",
            FollowRedirects = FollowRedirects, TimeoutSeconds = TimeoutSeconds, VerifySsl = VerifySsl,
        };

        [RelayCommand]
        private async Task Send()
        {
            if (IsSending) { _cts?.Cancel(); return; }
            var req = Build();
            IsSending = true;
            _cts = new CancellationTokenSource();
            ResolvedUrl = _api.Resolve(req.Url, SelectedEnvironment);
            try
            {
                var res = await _api.SendAsync(req, SelectedEnvironment, _cts.Token);
                _last = res;
                HasResponse = true;
                IsSuccess = res.Error == null && res.Status is >= 200 and < 400;
                StatusText = res.Error != null ? "Error" : $"{res.Status} {res.Reason}";
                TimeText = $"{res.Milliseconds} ms";
                SizeText = res.SizeBytes < 1024 ? $"{res.SizeBytes} B" : res.SizeBytes < 1048576 ? $"{res.SizeBytes / 1024.0:0.0} KB" : $"{res.SizeBytes / 1048576.0:0.0} MB";
                HasBinary = res.IsBinary;
                // very large text makes a TextBox crawl: show the first 2 MB, Copy / Save still use everything
                var shown = res.Error ?? res.Body;
                if (shown.Length > 2_000_000) shown = shown[..2_000_000] + "\n\n… (output cut at 2 MB – use Save to get the whole response)";
                ResponseBody = shown;
                RawResponseBody = res.RawBody.Length > 2_000_000 ? res.RawBody[..2_000_000] : res.RawBody;
                SentRequest = res.SentRequest;
                ResponseHeaders.Clear();
                foreach (var h in res.Headers) ResponseHeaders.Add(h);
                ResponseCookies.Clear();
                foreach (var c in res.Cookies) ResponseCookies.Add(c);
                HasCookies = res.Cookies.Count > 0;
                var unresolved = System.Text.RegularExpressions.Regex.Matches(ResolvedUrl, @"\{\{[^}]+\}\}").Select(m => m.Value).Distinct().ToList();
                Notice = unresolved.Count > 0 ? $"Variable not set in the environment: {string.Join(", ", unresolved)}" : "";

                var entry = new ApiHistoryEntry { Request = req.Clone(), Status = res.Status, Milliseconds = res.Milliseconds };
                _api.Workspace.History.Insert(0, entry);
                History.Insert(0, new ApiHistoryItem(entry));
                while (History.Count > 100) History.RemoveAt(History.Count - 1);
                _api.Save();
            }
            catch (OperationCanceledException) { StatusText = "Cancelled"; IsSuccess = false; HasResponse = true; ResponseBody = ""; }
            finally { IsSending = false; }
        }

        [RelayCommand]
        private void CopyResponse()
        {
            if (_last == null) return;
            _clipboard.SetText(_last.IsBinary ? "" : _last.Body);
            Notice = "Response copied.";
        }

        [RelayCommand]
        private void SaveResponse()
        {
            if (_last == null || _last.Bytes.Length == 0) return;
            var ext = _last.ContentType switch
            {
                var t when t.Contains("json") => ".json", var t when t.Contains("xml") => ".xml", var t when t.Contains("html") => ".html",
                "image/png" => ".png", "image/jpeg" => ".jpg", "application/pdf" => ".pdf", "application/zip" => ".zip", "text/plain" => ".txt", _ => ".bin",
            };
            var path = _dialogs.SaveFileDialog("Save response", "response" + ext);
            if (path == null) return;
            System.IO.File.WriteAllBytes(path, _last.Bytes);
            Notice = $"Saved to {path}";
        }

        [RelayCommand]
        private void CopyCurl()
        {
            _clipboard.SetText(CurlConverter.ToCurl(Build(), s => _api.Resolve(s, SelectedEnvironment)));
            Notice = "cURL command copied. Paste a cURL command into the URL box to import one.";
        }

        [RelayCommand]
        private void BeautifyBody()
        {
            if (BodyKind != BodyKind.Json || string.IsNullOrWhiteSpace(Body)) return;
            try
            {
                using var doc = System.Text.Json.JsonDocument.Parse(Body);
                Body = System.Text.Json.JsonSerializer.Serialize(doc.RootElement, new System.Text.Json.JsonSerializerOptions
                {
                    WriteIndented = true,
                    Encoder = System.Text.Encodings.Web.JavaScriptEncoder.UnsafeRelaxedJsonEscaping,
                });
                Notice = "";
            }
            catch (System.Text.Json.JsonException ex) { Notice = "The body is not valid JSON: " + ex.Message; }
        }

        [RelayCommand]
        private void NewRequest()
        {
            _editingId = null;
            Load(new ApiRequest { Url = "{{baseUrl}}/" });
            _editingId = null;
        }

        [RelayCommand]
        private void OpenRequest(ApiRequest? r)
        {
            if (r == null) return;
            SelectedCollection = Collections.FirstOrDefault(c => c.Requests.Contains(r)) ?? SelectedCollection;
            Load(r);
        }

        [RelayCommand]
        private void OpenHistory(ApiHistoryItem? h)
        {
            if (h == null) return;
            Load(h.Model.Request.Clone());
            _editingId = null; // re-running from history never overwrites a saved request
        }

        [RelayCommand]
        private void SaveRequest()
        {
            var col = SelectedCollection ?? AddCollection("My API");
            var req = Build();
            var existing = Collections.SelectMany(c => c.Requests.Select(r => (c, r))).FirstOrDefault(x => x.r.Id == req.Id);
            if (_editingId != null && existing.r != null)
            {
                var i = existing.c.Requests.IndexOf(existing.r);
                existing.c.Requests[i] = req;
                existing.c.Model.Requests[existing.c.Model.Requests.FindIndex(x => x.Id == req.Id)] = req;
            }
            else
            {
                col.Requests.Add(req);
                col.Model.Requests.Add(req);
            }
            _editingId = req.Id;
            _api.Save();
        }

        [RelayCommand]
        private void DeleteRequest(ApiRequest? r)
        {
            if (r == null) return;
            foreach (var c in Collections)
                if (c.Requests.Remove(r)) c.Model.Requests.RemoveAll(x => x.Id == r.Id);
            if (_editingId == r.Id) _editingId = null;
            _api.Save();
        }

        [RelayCommand]
        private void NewCollection() => SelectedCollection = AddCollection($"Collection {Collections.Count + 1}");

        private ApiCollectionItem AddCollection(string name)
        {
            var model = new ApiCollection { Name = name };
            _api.Workspace.Collections.Add(model);
            var item = new ApiCollectionItem(model);
            Collections.Add(item);
            _api.Save();
            return item;
        }

        [RelayCommand]
        private void DeleteCollection(ApiCollectionItem? c)
        {
            if (c == null) return;
            Collections.Remove(c);
            _api.Workspace.Collections.Remove(c.Model);
            if (SelectedCollection == c) SelectedCollection = Collections.FirstOrDefault();
            _api.Save();
        }

        [RelayCommand]
        private void ClearHistory()
        {
            History.Clear();
            _api.Workspace.History.Clear();
            _api.Save();
        }

        [RelayCommand] private void ToggleEnvironmentEditor() => IsEnvironmentEditorOpen = !IsEnvironmentEditorOpen;

        [RelayCommand]
        private void SaveEnvironment()
        {
            if (SelectedEnvironment == null) return;
            SelectedEnvironment.Variables = Rows(EnvVariables);
            _api.Save();
            IsEnvironmentEditorOpen = false;
        }

        [RelayCommand]
        private void AddEnvironment()
        {
            var env = new ApiEnvironment
            {
                Name = $"Environment {Environments.Count + 1}",
                Variables = new() { new() { Key = "baseUrl", Value = "http://localhost" } },
            };
            _api.Workspace.Environments.Add(env);
            Environments.Add(env);
            SelectedEnvironment = env;
            IsEnvironmentEditorOpen = true;
        }

        [RelayCommand] private void SaveCollections() => _api.Save();
    }
}
