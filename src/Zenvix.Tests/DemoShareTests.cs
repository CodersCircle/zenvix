using System;
using System.IO;
using System.Net;
using System.Net.Http;
using System.Text;
using System.Threading;
using System.Threading.Tasks;
using Xunit;
using Zenvix.Modules.Deployment;

namespace Zenvix.Tests
{
    public class DemoShareTests
    {
        private static readonly DateTime Now = new(2026, 12, 3, 12, 0, 0, DateTimeKind.Utc);
        private static readonly DemoLimits Limits = new(true, 10, 2);

        [Fact]
        public void A_new_project_gets_ten_days()
        {
            var d = DemoPolicy.Check(Limits, null, 0, Now);
            Assert.True(d.Allowed);
            Assert.Equal(Now.AddDays(10), d.ExpiresUtc);
        }

        [Fact]
        public void The_demo_ends_after_the_allowed_days()
        {
            Assert.True(DemoPolicy.Check(Limits, Now.AddDays(-9), 0, Now).Allowed);
            Assert.False(DemoPolicy.Check(Limits, Now.AddDays(-10), 0, Now).Allowed);
        }

        [Fact]
        public void Only_the_allowed_number_of_projects_can_be_live()
        {
            Assert.True(DemoPolicy.Check(Limits, null, 1, Now).Allowed);
            Assert.False(DemoPolicy.Check(Limits, null, 2, Now).Allowed);
        }

        [Fact]
        public void Admin_can_switch_demos_off() =>
            Assert.False(DemoPolicy.Check(Limits with { Enabled = false }, null, 0, Now).Allowed);

        [Theory]
        [InlineData("sutikaadmin", "sutikaadmin")]
        [InlineData("My Shop (v2)", "my-shop-v2")]
        [InlineData("___", "project")]
        public void Link_names_come_from_the_project_name(string name, string slug) => Assert.Equal(slug, DemoPolicy.Slug(name));

        private sealed class FakeAdmin : HttpMessageHandler
        {
            public bool Refuse;
            protected override Task<HttpResponseMessage> SendAsync(HttpRequestMessage request, CancellationToken ct)
            {
                var body = request.Method == HttpMethod.Get
                    ? """{"enabled":true,"days":3,"maxLive":1}"""
                    : Refuse ? """{"ok":false,"message":"Limit reached"}""" : """{"ok":true,"link":"https://site.example/demo/my-shop","expiresAt":0}""";
                return Task.FromResult(new HttpResponseMessage(HttpStatusCode.OK) { Content = new StringContent(body, Encoding.UTF8, "application/json") });
            }
        }

        private static string TempRoot() => Path.Combine(Path.GetTempPath(), "zenvix-demo-" + Guid.NewGuid().ToString("N"));

        [Fact]
        public async Task Limits_and_the_named_link_come_from_the_admin_site()
        {
            var root = TempRoot();
            try
            {
                var admin = new FakeAdmin();
                var service = new DemoShareService(root, "https://site.example", admin, () => Now);
                Assert.Equal(new DemoLimits(true, 3, 1), await service.GetLimitsAsync());

                var link = await service.PublishAsync("p1", "My Shop", "https://abc.trycloudflare.com");
                Assert.Equal("https://site.example/demo/my-shop", link.Url);

                admin.Refuse = true;
                var refused = await service.PublishAsync("p2", "Other", "https://def.trycloudflare.com");
                Assert.False(refused.Allowed);
                Assert.Equal("Limit reached", refused.Message);
            }
            finally { if (Directory.Exists(root)) Directory.Delete(root, true); }
        }

        [Fact]
        public async Task Without_an_admin_site_the_tunnel_link_is_used_and_the_start_date_is_remembered()
        {
            var root = TempRoot();
            try
            {
                var first = new DemoShareService(root, "", null, () => Now);
                var link = await first.PublishAsync("p1", "My Shop", "https://abc.trycloudflare.com");
                Assert.Equal("https://abc.trycloudflare.com", link.Url);

                var later = new DemoShareService(root, "", null, () => Now.AddDays(11));
                Assert.False((await later.CheckAsync("p1", 0)).Allowed);
                Assert.True((await later.CheckAsync("p2", 0)).Allowed);
            }
            finally { if (Directory.Exists(root)) Directory.Delete(root, true); }
        }
    }
}
