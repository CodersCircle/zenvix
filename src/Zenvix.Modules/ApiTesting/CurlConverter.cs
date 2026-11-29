using System;
using System.Collections.Generic;
using System.Linq;
using System.Text;

namespace Zenvix.Modules.ApiTesting
{
    /// <summary>URL ⇄ query-parameter helpers shared by the editor (Params tab stays in sync with the URL box) and the sender.</summary>
    public static class ApiUrl
    {
        /// <summary>Splits "http://x/y?a=1&amp;b=2#frag" into the part before "?" and the decoded parameters.</summary>
        public static (string Base, List<KeyValue> Params) Split(string url)
        {
            var hash = url.IndexOf('#');
            var frag = hash >= 0 ? url[hash..] : "";
            if (hash >= 0) url = url[..hash];
            var q = url.IndexOf('?');
            if (q < 0) return (url + frag, new List<KeyValue>());
            var list = new List<KeyValue>();
            foreach (var part in url[(q + 1)..].Split('&', StringSplitOptions.RemoveEmptyEntries))
            {
                var eq = part.IndexOf('=');
                var k = eq < 0 ? part : part[..eq];
                var v = eq < 0 ? "" : part[(eq + 1)..];
                list.Add(new KeyValue { Key = Decode(k), Value = Decode(v) });
            }
            return (url[..q] + frag, list);
        }

        /// <summary>Base URL + the enabled parameters, written the way you would type them (only &amp; # = % and spaces are escaped).</summary>
        public static string Join(string baseUrl, IEnumerable<KeyValue> rows)
        {
            var hash = baseUrl.IndexOf('#');
            var frag = hash >= 0 ? baseUrl[hash..] : "";
            if (hash >= 0) baseUrl = baseUrl[..hash];
            var pairs = rows.Where(r => r.Enabled && (r.Key.Length > 0 || r.Value.Length > 0))
                            .Select(r => Encode(r.Key) + (r.Value.Length > 0 || r.Key.Length > 0 ? "=" + Encode(r.Value) : "")).ToList();
            return baseUrl + (pairs.Count > 0 ? "?" + string.Join("&", pairs) : "") + frag;
        }

        private static string Decode(string s)
        {
            try { return Uri.UnescapeDataString(s.Replace('+', ' ')); } catch { return s; }
        }

        private static string Encode(string s)
        {
            // keep {{variables}} readable
            var sb = new StringBuilder();
            for (var i = 0; i < s.Length; i++)
            {
                if (s[i] == '{' && i + 1 < s.Length && s[i + 1] == '{')
                {
                    var end = s.IndexOf("}}", i, StringComparison.Ordinal);
                    if (end > 0) { sb.Append(s, i, end + 2 - i); i = end + 1; continue; }
                }
                sb.Append(s[i] switch { '&' => "%26", '#' => "%23", '=' => "%3D", '%' => "%25", ' ' => "%20", '+' => "%2B", _ => s[i].ToString() });
            }
            return sb.ToString();
        }
    }

    /// <summary>Copy as cURL / Import from cURL (like Postman).</summary>
    public static class CurlConverter
    {
        public static string ToCurl(ApiRequest r, Func<string, string> resolve)
        {
            string Q(string s) => "'" + s.Replace("'", "'\\''") + "'";
            var url = ApiTestingService.BuildUrl(resolve(r.Url), r.Query.Where(q => q.Enabled && q.Key.Length > 0).Select(q => (resolve(q.Key), resolve(q.Value))).ToList(),
                r.Auth == AuthKind.ApiKey && r.ApiKeyInQuery && r.ApiKeyName.Length > 0 ? (resolve(r.ApiKeyName), resolve(r.ApiKeyValue)) : null);
            var sb = new StringBuilder("curl");
            if (!r.Method.Equals("GET", StringComparison.OrdinalIgnoreCase)) sb.Append(" -X ").Append(r.Method.ToUpperInvariant());
            sb.Append(' ').Append(Q(url));
            if (!r.VerifySsl) sb.Append(" -k");
            if (r.FollowRedirects) sb.Append(" -L");

            switch (r.Auth)
            {
                case AuthKind.Bearer when r.Token.Length > 0: sb.Append(" -H ").Append(Q("Authorization: Bearer " + resolve(r.Token))); break;
                case AuthKind.Basic: sb.Append(" -u ").Append(Q(resolve(r.BasicUser) + ":" + resolve(r.BasicPassword))); break;
                case AuthKind.ApiKey when !r.ApiKeyInQuery && r.ApiKeyName.Length > 0: sb.Append(" -H ").Append(Q(resolve(r.ApiKeyName) + ": " + resolve(r.ApiKeyValue))); break;
            }
            foreach (var h in r.Headers.Where(h => h.Enabled && h.Key.Length > 0)) sb.Append(" -H ").Append(Q(resolve(h.Key) + ": " + resolve(h.Value)));

            var type = r.BodyKind switch
            {
                BodyKind.Json => "application/json", BodyKind.Text => "text/plain", BodyKind.Xml => "application/xml",
                BodyKind.Html => "text/html", BodyKind.JavaScript => "application/javascript", _ => null,
            };
            if (type != null && !r.Headers.Any(h => h.Enabled && h.Key.Equals("Content-Type", StringComparison.OrdinalIgnoreCase)))
                sb.Append(" -H ").Append(Q("Content-Type: " + type));
            switch (r.BodyKind)
            {
                case BodyKind.Json or BodyKind.Text or BodyKind.Xml or BodyKind.Html or BodyKind.JavaScript:
                    if (r.Body.Length > 0) sb.Append(" --data-raw ").Append(Q(resolve(r.Body)));
                    break;
                case BodyKind.UrlEncoded:
                    foreach (var f in r.Form.Where(f => f.Enabled && f.Key.Length > 0)) sb.Append(" --data-urlencode ").Append(Q(resolve(f.Key) + "=" + resolve(f.Value)));
                    break;
                case BodyKind.FormData:
                    foreach (var f in r.Form.Where(f => f.Enabled && f.Key.Length > 0)) sb.Append(" -F ").Append(Q(resolve(f.Key) + "=" + resolve(f.Value)));
                    break;
            }
            return sb.ToString();
        }

        /// <summary>Parses a cURL command (bash or Windows cmd style, "Copy as cURL" from browsers included). Returns null when it is not cURL.</summary>
        public static ApiRequest? FromCurl(string command)
        {
            var tokens = Tokenize(command);
            if (tokens.Count == 0 || !tokens[0].Equals("curl", StringComparison.OrdinalIgnoreCase) && !tokens[0].Equals("curl.exe", StringComparison.OrdinalIgnoreCase)) return null;

            var req = new ApiRequest { Name = "Imported request", Method = "GET", FollowRedirects = false };
            string? url = null, method = null, user = null;
            var data = new List<string>();
            var urlencode = new List<string>();
            var forms = new List<string>();
            var getMode = false;

            for (var i = 1; i < tokens.Count; i++)
            {
                var t = tokens[i];
                string Next() => i + 1 < tokens.Count ? tokens[++i] : "";
                switch (t)
                {
                    case "-X" or "--request": method = Next(); break;
                    case "-H" or "--header":
                        var h = Next(); var c = h.IndexOf(':');
                        if (c > 0) req.Headers.Add(new KeyValue { Key = h[..c].Trim(), Value = h[(c + 1)..].Trim() });
                        break;
                    case "-d" or "--data" or "--data-raw" or "--data-binary" or "--data-ascii": data.Add(Next()); break;
                    case "--data-urlencode": urlencode.Add(Next()); break;
                    case "-F" or "--form" or "--form-string": forms.Add(Next()); break;
                    case "-u" or "--user": user = Next(); break;
                    case "-G" or "--get": getMode = true; break;
                    case "-k" or "--insecure": req.VerifySsl = false; break;
                    case "-L" or "--location": req.FollowRedirects = true; break;
                    case "-I" or "--head": method = "HEAD"; break;
                    case "-A" or "--user-agent": req.Headers.Add(new KeyValue { Key = "User-Agent", Value = Next() }); break;
                    case "-e" or "--referer": req.Headers.Add(new KeyValue { Key = "Referer", Value = Next() }); break;
                    case "-b" or "--cookie": req.Headers.Add(new KeyValue { Key = "Cookie", Value = Next() }); break;
                    case "-m" or "--max-time": if (int.TryParse(Next(), out var sec)) req.TimeoutSeconds = sec; break;
                    case "--url": url = Next(); break;
                    case "--compressed" or "-s" or "--silent" or "-S" or "-v" or "--verbose" or "-i" or "--include" or "-f" or "--fail" or "-g" or "--globoff": break;
                    case "-o" or "--output" or "-w" or "--write-out" or "--connect-timeout" or "--proxy" or "-x" or "--cacert" or "--cert" or "--key": Next(); break;
                    default:
                        if (t.StartsWith("-")) break; // unknown flag: ignore
                        url ??= t;
                        break;
                }
            }
            if (url == null) return null;

            // URL + params
            var (baseUrl, ps) = ApiUrl.Split(url);
            req.Url = baseUrl;
            req.Query = ps;
            req.Url = ApiUrl.Join(baseUrl, ps); // keep the query visible in the URL box, like Postman

            // Auth
            if (user != null)
            {
                var colon = user.IndexOf(':');
                req.Auth = AuthKind.Basic;
                req.BasicUser = colon < 0 ? user : user[..colon];
                req.BasicPassword = colon < 0 ? "" : user[(colon + 1)..];
            }
            var authHeader = req.Headers.FirstOrDefault(x => x.Key.Equals("Authorization", StringComparison.OrdinalIgnoreCase));
            if (authHeader != null && authHeader.Value.StartsWith("Bearer ", StringComparison.OrdinalIgnoreCase))
            {
                req.Auth = AuthKind.Bearer;
                req.Token = authHeader.Value[7..].Trim();
                req.Headers.Remove(authHeader);
            }

            var contentType = req.Headers.FirstOrDefault(x => x.Key.Equals("Content-Type", StringComparison.OrdinalIgnoreCase))?.Value ?? "";

            // Body
            if (getMode)
            {
                foreach (var d in data.Concat(urlencode))
                    foreach (var part in d.Split('&', StringSplitOptions.RemoveEmptyEntries))
                    {
                        var eq = part.IndexOf('=');
                        req.Query.Add(new KeyValue { Key = eq < 0 ? part : part[..eq], Value = eq < 0 ? "" : part[(eq + 1)..] });
                    }
                req.Url = ApiUrl.Join(baseUrl, req.Query);
            }
            else if (forms.Count > 0)
            {
                req.BodyKind = BodyKind.FormData;
                foreach (var f in forms)
                {
                    var eq = f.IndexOf('=');
                    if (eq > 0) req.Form.Add(new KeyValue { Key = f[..eq], Value = f[(eq + 1)..].Split(';')[0] });
                }
                req.Headers.RemoveAll(x => x.Key.Equals("Content-Type", StringComparison.OrdinalIgnoreCase)); // boundary is generated
            }
            else if (urlencode.Count > 0 || (data.Count > 0 && (contentType.Contains("x-www-form-urlencoded", StringComparison.OrdinalIgnoreCase)
                     || (contentType == "" && !LooksLikeRaw(data[0])))))
            {
                req.BodyKind = BodyKind.UrlEncoded;
                foreach (var d in data.Concat(urlencode))
                    foreach (var part in d.Split('&', StringSplitOptions.RemoveEmptyEntries))
                    {
                        var eq = part.IndexOf('=');
                        req.Form.Add(new KeyValue { Key = eq < 0 ? part : part[..eq], Value = eq < 0 ? "" : Uri.UnescapeDataString(part[(eq + 1)..].Replace('+', ' ')) });
                    }
                req.Headers.RemoveAll(x => x.Key.Equals("Content-Type", StringComparison.OrdinalIgnoreCase));
            }
            else if (data.Count > 0)
            {
                req.Body = string.Join("&", data);
                req.BodyKind = contentType.Contains("json", StringComparison.OrdinalIgnoreCase) || LooksLikeJson(req.Body) ? BodyKind.Json
                    : contentType.Contains("xml", StringComparison.OrdinalIgnoreCase) ? BodyKind.Xml
                    : contentType.Contains("html", StringComparison.OrdinalIgnoreCase) ? BodyKind.Html
                    : contentType.Contains("javascript", StringComparison.OrdinalIgnoreCase) ? BodyKind.JavaScript
                    : BodyKind.Text;
                if (req.BodyKind != BodyKind.Text || contentType.StartsWith("text/plain", StringComparison.OrdinalIgnoreCase))
                    req.Headers.RemoveAll(x => x.Key.Equals("Content-Type", StringComparison.OrdinalIgnoreCase)
                        && !(req.BodyKind == BodyKind.Json && !x.Value.Contains("json", StringComparison.OrdinalIgnoreCase)));
            }

            req.Method = (method ?? (req.BodyKind != BodyKind.None && !getMode ? "POST" : "GET")).ToUpperInvariant();
            req.Name = req.Method + " " + (Uri.TryCreate(baseUrl, UriKind.Absolute, out var u) ? u.AbsolutePath : baseUrl);
            return req;
        }

        private static bool LooksLikeJson(string s) { s = s.TrimStart(); return s.StartsWith("{") || s.StartsWith("["); }
        private static bool LooksLikeRaw(string s) => LooksLikeJson(s) || s.TrimStart().StartsWith("<") || !s.Contains('=');

        /// <summary>Shell-style splitting: 'single', "double" and $'ansi' quotes, \ and ^ line continuations.</summary>
        private static List<string> Tokenize(string text)
        {
            var tokens = new List<string>();
            var sb = new StringBuilder();
            var started = false;
            text = text.Replace("\\\r\n", " ").Replace("\\\n", " ").Replace("^\r\n", " ").Replace("^\n", " ");
            for (var i = 0; i < text.Length; i++)
            {
                var ch = text[i];
                if (ch == '\'')
                {
                    started = true;
                    for (i++; i < text.Length && text[i] != '\''; i++) sb.Append(text[i]);
                }
                else if (ch == '"')
                {
                    started = true;
                    for (i++; i < text.Length && text[i] != '"'; i++)
                    {
                        if ((text[i] == '\\' || text[i] == '^') && i + 1 < text.Length && (text[i + 1] == '"' || text[i + 1] == '\\' || text[i + 1] == '$' || text[i + 1] == '`' || text[i + 1] == '^')) i++;
                        sb.Append(text[i]);
                    }
                }
                else if (ch == '$' && i + 1 < text.Length && text[i + 1] == '\'')
                {
                    started = true;
                    for (i += 2; i < text.Length && text[i] != '\''; i++)
                    {
                        if (text[i] == '\\' && i + 1 < text.Length)
                        {
                            i++;
                            sb.Append(text[i] switch { 'n' => '\n', 'r' => '\r', 't' => '\t', _ => text[i] });
                        }
                        else sb.Append(text[i]);
                    }
                }
                else if (ch == '\\' && i + 1 < text.Length && (text[i + 1] == '\'' || text[i + 1] == '"' || text[i + 1] == '\\' || text[i + 1] == ' '))
                {
                    // bash escapes outside quotes, e.g. 'it'\''s' (how "Copy as cURL" writes a single quote)
                    started = true;
                    sb.Append(text[++i]);
                }
                else if (char.IsWhiteSpace(ch))
                {
                    if (started) { tokens.Add(sb.ToString()); sb.Clear(); started = false; }
                }
                else { started = true; sb.Append(ch); }
            }
            if (started) tokens.Add(sb.ToString());
            return tokens;
        }
    }
}
