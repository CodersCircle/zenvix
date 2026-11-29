using System;
using System.Collections.Generic;
using System.IO;
using System.IO.Compression;
using System.Linq;
using System.Net;
using System.Net.Sockets;
using System.Text;
using System.Text.Json;
using System.Threading;
using System.Threading.Tasks;
using Xunit;
using Zenvix.Modules.ApiTesting;

namespace Zenvix.Tests
{
    /// <summary>
    /// A tiny httpbin-style API on 127.0.0.1 that echoes what it receives, so the request engine is
    /// tested the way Postman would be used: every method, params, headers, JSON / form / file bodies, auth,
    /// redirects, compression, encodings, binary data, cookies, errors and timeouts.
    /// </summary>
    public sealed class TestApi : IDisposable
    {
        private readonly HttpListener _l = new();
        public string Base { get; }

        public TestApi()
        {
            var tcp = new TcpListener(IPAddress.Loopback, 0);
            tcp.Start();
            var port = ((IPEndPoint)tcp.LocalEndpoint).Port;
            tcp.Stop();
            Base = $"http://127.0.0.1:{port}";
            _l.Prefixes.Add(Base + "/");
            _l.Start();
            _ = Task.Run(Loop);
        }

        private async Task Loop()
        {
            while (_l.IsListening)
            {
                HttpListenerContext ctx;
                try { ctx = await _l.GetContextAsync(); } catch { return; }
                _ = Task.Run(() => Handle(ctx));
            }
        }

        private static void Json(HttpListenerContext c, object o, int status = 200)
        {
            var bytes = JsonSerializer.SerializeToUtf8Bytes(o);
            c.Response.StatusCode = status;
            c.Response.ContentType = "application/json";
            c.Response.ContentLength64 = bytes.Length;
            if (c.Request.HttpMethod != "HEAD") c.Response.OutputStream.Write(bytes); // HEAD: headers only
            c.Response.Close();
        }

        private void Handle(HttpListenerContext c)
        {
            try
            {
                var req = c.Request;
                var path = req.Url!.AbsolutePath;
                var body = req.HasEntityBody ? new StreamReader(req.InputStream, req.ContentEncoding).ReadToEnd() : "";

                if (path.StartsWith("/status/")) { c.Response.StatusCode = int.Parse(path[8..]); c.Response.Close(Encoding.UTF8.GetBytes("status"), false); return; }
                if (path.StartsWith("/redirect/"))
                {
                    var n = int.Parse(path[10..]);
                    c.Response.StatusCode = 302;
                    c.Response.Headers["Location"] = n > 1 ? $"/redirect/{n - 1}" : "/anything?redirected=yes";
                    c.Response.Close();
                    return;
                }
                if (path == "/delay") { Thread.Sleep(3000); Json(c, new { late = true }); return; }
                if (path == "/gzip")
                {
                    using var ms = new MemoryStream();
                    using (var gz = new GZipStream(ms, CompressionMode.Compress, true)) gz.Write(Encoding.UTF8.GetBytes("{\"gzipped\":true}"));
                    c.Response.AddHeader("Content-Encoding", "gzip");
                    c.Response.ContentType = "application/json";
                    c.Response.OutputStream.Write(ms.ToArray());
                    c.Response.Close();
                    return;
                }
                if (path == "/image")
                {
                    c.Response.ContentType = "image/png";
                    c.Response.OutputStream.Write(Convert.FromBase64String("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=="));
                    c.Response.Close();
                    return;
                }
                if (path == "/xml") { c.Response.ContentType = "application/xml"; c.Response.Close(Encoding.UTF8.GetBytes("<root><a>1</a><b>two</b></root>"), false); return; }
                if (path == "/latin1")
                {
                    c.Response.ContentType = "text/plain; charset=ISO-8859-1";
                    c.Response.Close(Encoding.Latin1.GetBytes("caf\u00e9 \u00fcber"), false);
                    return;
                }
                if (path == "/cookies/set")
                {
                    c.Response.AddHeader("Set-Cookie", "session=abc123; Path=/; HttpOnly");
                    c.Response.AppendHeader("Set-Cookie", "theme=dark; Path=/");
                    Json(c, new { ok = true });
                    return;
                }
                if (path == "/basic")
                {
                    var h = req.Headers["Authorization"] ?? "";
                    var expected = "Basic " + Convert.ToBase64String(Encoding.UTF8.GetBytes("ali:s3cret"));
                    if (h == expected) Json(c, new { authenticated = true, user = "ali" });
                    else { c.Response.Headers["WWW-Authenticate"] = "Basic"; Json(c, new { authenticated = false }, 401); }
                    return;
                }
                if (path == "/bearer")
                {
                    var ok = req.Headers["Authorization"] == "Bearer tok-123";
                    Json(c, new { authenticated = ok }, ok ? 200 : 401);
                    return;
                }
                if (path == "/apikey")
                {
                    var ok = req.Headers["X-API-Key"] == "key-777" || req.QueryString["api_key"] == "key-777";
                    Json(c, new { authenticated = ok, via = req.Headers["X-API-Key"] != null ? "header" : "query" }, ok ? 200 : 403);
                    return;
                }

                // /anything: echo everything
                var form = new Dictionary<string, string>();
                var files = new Dictionary<string, object>();
                var ctype = req.ContentType ?? "";
                if (ctype.StartsWith("application/x-www-form-urlencoded"))
                    foreach (var kv in body.Split('&', StringSplitOptions.RemoveEmptyEntries))
                    {
                        var i = kv.IndexOf('=');
                        form[Uri.UnescapeDataString(kv[..i].Replace('+', ' '))] = Uri.UnescapeDataString(kv[(i + 1)..].Replace('+', ' '));
                    }
                else if (ctype.StartsWith("multipart/form-data"))
                {
                    var boundary = "--" + ctype[(ctype.IndexOf("boundary=") + 9)..].Trim('"');
                    foreach (var part in body.Split(new[] { boundary }, StringSplitOptions.RemoveEmptyEntries))
                    {
                        if (!part.Contains("Content-Disposition")) continue;
                        var split = part.IndexOf("\r\n\r\n", StringComparison.Ordinal);
                        var head = part[..split];
                        var content = part[(split + 4)..].TrimEnd('\r', '\n', '-');
                        // field names may be quoted or not (.NET sends them unquoted)
                        var name = System.Text.RegularExpressions.Regex.Match(head, "[; ]name=\"?([^\";\r\n]*)\"?").Groups[1].Value;
                        var fn = System.Text.RegularExpressions.Regex.Match(head, "filename=\"?([^\";\r\n]*)\"?");
                        if (fn.Success)
                            files[name] = new { filename = fn.Groups[1].Value, type = System.Text.RegularExpressions.Regex.Match(head, "Content-Type: ([^\r\n]+)").Groups[1].Value, content };
                        else form[name] = content;
                    }
                }
                object? json = null;
                if (ctype.Contains("json")) { try { json = JsonSerializer.Deserialize<JsonElement>(body); } catch { } }

                Json(c, new
                {
                    method = req.HttpMethod,
                    path,
                    query = req.QueryString.AllKeys.Where(k => k != null).ToDictionary(k => k!, k => req.QueryString[k]),
                    headers = req.Headers.AllKeys.ToDictionary(k => k!, k => req.Headers[k]),
                    contentType = ctype,
                    body,
                    json,
                    form,
                    files,
                });
            }
            catch (Exception ex)
            {
                try { c.Response.StatusCode = 500; c.Response.Close(Encoding.UTF8.GetBytes(ex.Message), false); } catch { }
            }
        }

        public void Dispose() { try { _l.Close(); } catch { } }
    }

    public class ApiTestingEngineTests : IClassFixture<TestApiFixture>
    {
        private readonly TestApi _api;
        private readonly ApiTestingService _svc = new();
        public ApiTestingEngineTests(TestApiFixture f) => _api = f.Api;

        private ApiRequest Req(string method, string path) => new() { Method = method, Url = _api.Base + path };
        private static JsonElement J(ApiResponse r) => JsonDocument.Parse(r.RawBody).RootElement;

        [Theory]
        [InlineData("GET")] [InlineData("POST")] [InlineData("PUT")] [InlineData("PATCH")] [InlineData("DELETE")] [InlineData("OPTIONS")]
        public async Task Every_method_reaches_the_server(string method)
        {
            var res = await _svc.SendAsync(Req(method, "/anything"), null);
            Assert.Equal(200, res.Status);
            Assert.Equal(method, J(res).GetProperty("method").GetString());
        }

        [Fact]
        public async Task Head_returns_headers_without_body()
        {
            var res = await _svc.SendAsync(Req("HEAD", "/anything"), null);
            Assert.Equal(200, res.Status);
            Assert.Empty(res.RawBody);
        }

        [Fact]
        public async Task Query_params_and_headers_are_sent_and_disabled_ones_are_not()
        {
            var r = Req("GET", "/anything");
            r.Query.Add(new KeyValue { Key = "page", Value = "2" });
            r.Query.Add(new KeyValue { Key = "q", Value = "hello world & more" });
            r.Query.Add(new KeyValue { Key = "off", Value = "x", Enabled = false });
            r.Headers.Add(new KeyValue { Key = "X-Custom", Value = "zenvix" });
            r.Headers.Add(new KeyValue { Key = "X-Off", Value = "no", Enabled = false });
            var j = J(await _svc.SendAsync(r, null));
            Assert.Equal("2", j.GetProperty("query").GetProperty("page").GetString());
            Assert.Equal("hello world & more", j.GetProperty("query").GetProperty("q").GetString());
            Assert.False(j.GetProperty("query").TryGetProperty("off", out _));
            Assert.Equal("zenvix", j.GetProperty("headers").GetProperty("X-Custom").GetString());
            Assert.False(j.GetProperty("headers").TryGetProperty("X-Off", out _));
        }

        [Fact]
        public async Task Params_typed_in_the_url_are_not_sent_twice()
        {
            var r = Req("GET", "/anything?a=1&b=two%20words");
            r.Query = ApiUrl.Split(r.Url).Params; // the editor keeps the Params tab in sync with the URL box
            var j = J(await _svc.SendAsync(r, null));
            Assert.Equal("1", j.GetProperty("query").GetProperty("a").GetString());
            Assert.Equal("two words", j.GetProperty("query").GetProperty("b").GetString());
            Assert.Equal("/anything", j.GetProperty("path").GetString());
        }

        [Fact]
        public async Task Json_body_uses_exact_content_type_and_arrives_intact()
        {
            var r = Req("POST", "/anything");
            r.BodyKind = BodyKind.Json;
            r.Body = "{\"name\":\"Ali\",\"tags\":[1,2,3],\"nested\":{\"ok\":true},\"unicode\":\"caf\u00e9 \u20b9\"}";
            var res = await _svc.SendAsync(r, null);
            var j = J(res);
            Assert.Equal("application/json", j.GetProperty("contentType").GetString());   // no "; charset=utf-8"
            Assert.Equal("Ali", j.GetProperty("json").GetProperty("name").GetString());
            Assert.Equal(3, j.GetProperty("json").GetProperty("tags").GetArrayLength());
            Assert.Equal("caf\u00e9 \u20b9", j.GetProperty("json").GetProperty("unicode").GetString());
            Assert.True(res.IsJson);
            Assert.Contains("\n", res.Body); // pretty-printed
        }

        [Fact]
        public async Task UrlEncoded_form_body()
        {
            var r = Req("POST", "/anything");
            r.BodyKind = BodyKind.UrlEncoded;
            r.Form.Add(new KeyValue { Key = "user", Value = "ali" });
            r.Form.Add(new KeyValue { Key = "msg", Value = "a b&c=d" });
            var j = J(await _svc.SendAsync(r, null));
            Assert.StartsWith("application/x-www-form-urlencoded", j.GetProperty("contentType").GetString());
            Assert.Equal("a b&c=d", j.GetProperty("form").GetProperty("msg").GetString());
        }

        [Fact]
        public async Task FormData_text_and_file_upload()
        {
            var file = Path.Combine(Path.GetTempPath(), "zx-upload-" + Guid.NewGuid().ToString("N") + ".txt");
            File.WriteAllText(file, "file-content-123");
            try
            {
                var r = Req("POST", "/anything");
                r.BodyKind = BodyKind.FormData;
                r.Form.Add(new KeyValue { Key = "title", Value = "My upload" });
                r.Form.Add(new KeyValue { Key = "doc", Value = "@" + file });
                var j = J(await _svc.SendAsync(r, null));
                Assert.StartsWith("multipart/form-data", j.GetProperty("contentType").GetString());
                Assert.Equal("My upload", j.GetProperty("form").GetProperty("title").GetString());
                var f = j.GetProperty("files").GetProperty("doc");
                Assert.Equal(Path.GetFileName(file), f.GetProperty("filename").GetString());
                Assert.Equal("text/plain", f.GetProperty("type").GetString());
                Assert.Equal("file-content-123", f.GetProperty("content").GetString());
            }
            finally { File.Delete(file); }
        }

        [Theory]
        [InlineData(BodyKind.Xml, "application/xml")] [InlineData(BodyKind.Html, "text/html")]
        [InlineData(BodyKind.Text, "text/plain")] [InlineData(BodyKind.JavaScript, "application/javascript")]
        public async Task Raw_body_types_set_their_content_type(BodyKind kind, string expected)
        {
            var r = Req("POST", "/anything");
            r.BodyKind = kind; r.Body = "<x>hi</x>";
            var j = J(await _svc.SendAsync(r, null));
            Assert.Equal(expected, j.GetProperty("contentType").GetString());
            Assert.Equal("<x>hi</x>", j.GetProperty("body").GetString());
        }

        [Fact]
        public async Task A_Content_Type_header_typed_by_the_user_wins()
        {
            var r = Req("POST", "/anything");
            r.BodyKind = BodyKind.Json; r.Body = "{}";
            r.Headers.Add(new KeyValue { Key = "Content-Type", Value = "application/vnd.api+json" });
            Assert.Equal("application/vnd.api+json", J(await _svc.SendAsync(r, null)).GetProperty("contentType").GetString());
        }

        [Fact]
        public async Task Bearer_token_auth()
        {
            var r = Req("GET", "/bearer");
            Assert.Equal(401, (await _svc.SendAsync(r, null)).Status);
            r.Auth = AuthKind.Bearer; r.Token = "tok-123";
            var res = await _svc.SendAsync(r, null);
            Assert.Equal(200, res.Status);
            Assert.True(J(res).GetProperty("authenticated").GetBoolean());
        }

        [Fact]
        public async Task Basic_auth()
        {
            var r = Req("GET", "/basic");
            r.Auth = AuthKind.Basic; r.BasicUser = "ali"; r.BasicPassword = "s3cret";
            Assert.Equal(200, (await _svc.SendAsync(r, null)).Status);
            r.BasicPassword = "wrong";
            Assert.Equal(401, (await _svc.SendAsync(r, null)).Status);
        }

        [Fact]
        public async Task ApiKey_in_header_and_in_query()
        {
            var r = Req("GET", "/apikey");
            r.Auth = AuthKind.ApiKey; r.ApiKeyName = "X-API-Key"; r.ApiKeyValue = "key-777";
            var h = await _svc.SendAsync(r, null);
            Assert.Equal(200, h.Status); Assert.Equal("header", J(h).GetProperty("via").GetString());
            r.ApiKeyInQuery = true; r.ApiKeyName = "api_key";
            var q = await _svc.SendAsync(r, null);
            Assert.Equal(200, q.Status); Assert.Equal("query", J(q).GetProperty("via").GetString());
        }

        [Fact]
        public async Task Environment_variables_work_in_url_headers_body_and_auth()
        {
            var env = new ApiEnvironment { Name = "t", Variables = new()
            {
                new() { Key = "baseUrl", Value = _api.Base }, new() { Key = "token", Value = "tok-123" },
                new() { Key = "who", Value = "ali" }, new() { Key = "off", Value = "ignored", Enabled = false },
            } };
            var r = new ApiRequest { Method = "POST", Url = "{{baseUrl}}/anything?u={{who}}", BodyKind = BodyKind.Json, Body = "{\"by\":\"{{who}}\"}" };
            r.Headers.Add(new KeyValue { Key = "X-Token", Value = "{{token}}" });
            var j = J(await _svc.SendAsync(r, env));
            Assert.Equal("ali", j.GetProperty("query").GetProperty("u").GetString());
            Assert.Equal("ali", j.GetProperty("json").GetProperty("by").GetString());
            Assert.Equal("tok-123", j.GetProperty("headers").GetProperty("X-Token").GetString());
            Assert.Equal("{{off}}", _svc.Resolve("{{off}}", env)); // disabled / unknown variables stay visible
        }

        [Theory]
        [InlineData(201)] [InlineData(204)] [InlineData(400)] [InlineData(404)] [InlineData(500)] [InlineData(503)]
        public async Task Status_codes_are_reported(int code)
        {
            var res = await _svc.SendAsync(Req("GET", "/status/" + code), null);
            Assert.Equal(code, res.Status);
            Assert.Null(res.Error);
        }

        [Fact]
        public async Task Redirects_are_followed_or_shown()
        {
            var follow = await _svc.SendAsync(Req("GET", "/redirect/3"), null);
            Assert.Equal(200, follow.Status);
            Assert.EndsWith("/anything?redirected=yes", follow.FinalUrl);

            var r = Req("GET", "/redirect/1"); r.FollowRedirects = false;
            var stop = await _svc.SendAsync(r, null);
            Assert.Equal(302, stop.Status);
            Assert.Contains(stop.Headers, h => h.Key == "Location");
        }

        [Fact]
        public async Task Gzip_response_is_decompressed() =>
            Assert.True(J(await _svc.SendAsync(Req("GET", "/gzip"), null)).GetProperty("gzipped").GetBoolean());

        [Fact]
        public async Task Binary_response_is_kept_as_bytes_and_not_shown_as_text()
        {
            var res = await _svc.SendAsync(Req("GET", "/image"), null);
            Assert.True(res.IsBinary);
            Assert.Equal("image/png", res.ContentType);
            Assert.Equal(70, res.Bytes.Length);
            Assert.Equal(0x89, res.Bytes[0]); // PNG signature survived
            Assert.Equal(res.SizeBytes, res.Bytes.Length);
        }

        [Fact]
        public async Task Xml_is_pretty_printed()
        {
            var res = await _svc.SendAsync(Req("GET", "/xml"), null);
            Assert.Contains("<a>1</a>", res.Body);
            Assert.Contains("\n", res.Body);
            Assert.StartsWith("<root><a>", res.RawBody); // raw stays untouched
        }

        [Fact]
        public async Task Response_charset_is_honoured() =>
            Assert.Equal("caf\u00e9 \u00fcber", (await _svc.SendAsync(Req("GET", "/latin1"), null)).RawBody);

        [Fact]
        public async Task Set_cookies_are_reported()
        {
            var res = await _svc.SendAsync(Req("GET", "/cookies/set"), null);
            Assert.Equal(2, res.Cookies.Count);
            Assert.Contains(res.Cookies, c => c.StartsWith("session=abc123"));
        }

        [Fact]
        public async Task Time_size_and_sent_request_are_reported()
        {
            var res = await _svc.SendAsync(Req("GET", "/anything"), null);
            Assert.InRange(res.Milliseconds, 0, 5000);
            Assert.True(res.SizeBytes > 50);
            Assert.StartsWith("GET /anything HTTP/1.1", res.SentRequest);
            Assert.Contains("Accept: */*", res.SentRequest);
        }

        [Fact]
        public async Task Timeout_gives_a_clear_message()
        {
            var r = Req("GET", "/delay"); r.TimeoutSeconds = 1;
            var res = await _svc.SendAsync(r, null);
            Assert.Contains("Timed out after 1 seconds", res.Error);
        }

        [Fact]
        public async Task Cancel_stops_the_request()
        {
            using var cts = new CancellationTokenSource(300);
            var res = await _svc.SendAsync(Req("GET", "/delay"), null, cts.Token);
            Assert.Equal("Request cancelled.", res.Error);
        }

        [Fact]
        public async Task Connection_errors_and_bad_urls_do_not_crash()
        {
            var refused = await _svc.SendAsync(new ApiRequest { Url = "http://127.0.0.1:1/x" }, null);
            Assert.False(string.IsNullOrEmpty(refused.Error));
            var bad = await _svc.SendAsync(new ApiRequest { Url = "http://exa mple.com/" }, null);
            Assert.False(string.IsNullOrEmpty(bad.Error));
        }

        [Fact]
        public async Task Url_without_scheme_defaults_to_http()
        {
            var res = await _svc.SendAsync(new ApiRequest { Url = _api.Base.Replace("http://", "") + "/anything" }, null);
            Assert.Equal(200, res.Status);
        }
    }

    public sealed class TestApiFixture : IDisposable
    {
        public TestApi Api { get; } = new();
        public void Dispose() => Api.Dispose();
    }

    public class ApiHelpersTests
    {
        [Fact]
        public void Url_and_params_split_and_join_round_trip()
        {
            var (b, ps) = ApiUrl.Split("https://x.io/api?a=1&b=hello%20world&c=&flag#top");
            Assert.Equal("https://x.io/api#top", b);
            Assert.Equal(new[] { "a", "b", "c", "flag" }, ps.Select(p => p.Key).ToArray());
            Assert.Equal("hello world", ps[1].Value);
            Assert.Equal("https://x.io/api?a=1&b=hello%20world&c=&flag=#top", ApiUrl.Join(b, ps));
            ps[0].Enabled = false;
            Assert.DoesNotContain("a=1", ApiUrl.Join(b, ps));
            Assert.Equal("https://x.io/a?id={{userId}}", ApiUrl.Join("https://x.io/a", new[] { new KeyValue { Key = "id", Value = "{{userId}}" } }));
        }

        [Fact]
        public void Curl_import_json_post_with_bearer()
        {
            var r = CurlConverter.FromCurl("curl -X POST 'https://api.test/users?x=1' -H 'Content-Type: application/json' -H 'Authorization: Bearer abc.def' -d '{\"name\":\"Ali\"}'")!;
            Assert.Equal("POST", r.Method);
            Assert.Equal(BodyKind.Json, r.BodyKind);
            Assert.Equal("{\"name\":\"Ali\"}", r.Body);
            Assert.Equal(AuthKind.Bearer, r.Auth);
            Assert.Equal("abc.def", r.Token);
            Assert.Equal("x", r.Query.Single().Key);
            Assert.DoesNotContain(r.Headers, h => h.Key == "Authorization");
        }

        [Fact]
        public void Curl_import_form_basic_auth_and_multiline_windows_style()
        {
            var r = CurlConverter.FromCurl("curl \"https://api.test/login\" ^\r\n -u ali:pw ^\r\n --data-urlencode \"a=b c\" -d \"z=1\" --insecure")!;
            Assert.Equal("POST", r.Method);
            Assert.Equal(BodyKind.UrlEncoded, r.BodyKind);
            Assert.Equal("ali", r.BasicUser);
            Assert.False(r.VerifySsl);
            Assert.Contains(r.Form, f => f.Key == "z" && f.Value == "1");
        }

        [Fact]
        public void Curl_import_multipart_and_get_mode_and_non_curl()
        {
            var f = CurlConverter.FromCurl("curl https://u.test/up -F 'title=Hi' -F 'doc=@C:\\a.png;type=image/png'")!;
            Assert.Equal(BodyKind.FormData, f.BodyKind);
            Assert.Equal("@C:\\a.png", f.Form[1].Value);
            var g = CurlConverter.FromCurl("curl -G https://u.test/s -d 'q=zenvix' -d 'n=2'")!;
            Assert.Equal("GET", g.Method);
            Assert.Equal(2, g.Query.Count);
            Assert.Equal("https://u.test/s?q=zenvix&n=2", g.Url);
            Assert.Null(CurlConverter.FromCurl("hello world"));
        }

        [Fact]
        public void Copy_as_curl_then_import_gives_the_same_request()
        {
            var original = new ApiRequest { Method = "PUT", Url = "https://api.test/items/5", BodyKind = BodyKind.Json, Body = "{\"it's\":\"ok\"}", Auth = AuthKind.Bearer, Token = "t0k" };
            original.Headers.Add(new KeyValue { Key = "X-A", Value = "1" });
            var curl = CurlConverter.ToCurl(original, s => s);
            var back = CurlConverter.FromCurl(curl)!;
            Assert.Equal("PUT", back.Method);
            Assert.Equal("{\"it's\":\"ok\"}", back.Body);
            Assert.Equal("t0k", back.Token);
            Assert.Contains(back.Headers, h => h.Key == "X-A" && h.Value == "1");
        }
    }
}
