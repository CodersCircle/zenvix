using System;
using System.IO;
using Xunit;
using Zenvix.Shared;

namespace Zenvix.Tests
{
    public class StoreEditionTests
    {
        private const string Install = @"C:\Program Files\WindowsApps\Zenvix_1\";

        [Fact]
        public void Standalone_writes_next_to_the_app_exactly_as_before()
        {
            var root = AppPaths.ResolveDataRoot(false, @"C:\Zenvix\", @"D:\ignored", @"C:\", @"C:\Users\a", _ => true);
            Assert.Equal(@"C:\Zenvix\", root);
        }

        [Fact]
        public void Store_edition_writes_to_ZenvixData_not_the_package_folder()
        {
            var root = AppPaths.ResolveDataRoot(true, Install, null, @"C:\", @"C:\Users\a", _ => true);
            Assert.Equal(@"C:\ZenvixData\", root);
        }

        [Fact]
        public void Store_edition_falls_back_to_the_user_profile_when_the_drive_root_is_locked()
        {
            var root = AppPaths.ResolveDataRoot(true, Install, null, @"C:\", @"C:\Users\a", _ => false);
            Assert.Equal(@"C:\Users\a\ZenvixData\", root);
        }

        [Theory]
        [InlineData("localhost", true)]
        [InlineData("shop.localhost", true)]
        [InlineData("docs.shop.LOCALHOST", true)]
        [InlineData("shop.test", false)]
        [InlineData("notlocalhost", false)]
        public void Localhost_names_map_to_loopback(string host, bool expected)
        {
            Assert.Equal(expected, AppPaths.LoopbackFor(host) != null);
        }

        [Fact]
        public void Shipped_files_are_seeded_updated_and_user_files_kept()
        {
            var temp = Path.Combine(Path.GetTempPath(), "zenvix-seed-" + Guid.NewGuid().ToString("N"));
            try
            {
                var install = Path.Combine(temp, "pkg");
                var data = Path.Combine(temp, "data");
                var shipped = Path.Combine(install, "tools", "adminer", "router.php");
                Directory.CreateDirectory(Path.GetDirectoryName(shipped)!);
                File.WriteAllText(shipped, "v1");
                File.SetAttributes(shipped, FileAttributes.ReadOnly);

                AppPaths.SeedShippedFiles(install, data);
                var copy = Path.Combine(data, "tools", "adminer", "router.php");
                Assert.Equal("v1", File.ReadAllText(copy));

                var mine = Path.Combine(data, "tools", "adminer", "mine.txt");
                File.WriteAllText(mine, "keep");

                File.SetAttributes(shipped, FileAttributes.Normal);
                File.WriteAllText(shipped, "v2");
                File.SetLastWriteTimeUtc(shipped, DateTime.UtcNow.AddMinutes(5));
                AppPaths.SeedShippedFiles(install, data);

                Assert.Equal("v2", File.ReadAllText(copy));
                Assert.Equal("keep", File.ReadAllText(mine));
            }
            finally
            {
                if (Directory.Exists(temp)) Directory.Delete(temp, true);
            }
        }
    }
}
