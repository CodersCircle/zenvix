using System;
using System.IO;
using System.Net;
using System.Runtime.InteropServices;
using System.Text;

namespace Zenvix.Shared
{
    /// <summary>
    /// Where Zenvix reads its shipped files and where it writes its own, and which edition is running.
    /// Standalone (setup .exe): both are the app folder, exactly as before.
    /// Microsoft Store (MSIX): the app folder is read-only, so everything written lives in C:\ZenvixData.
    /// </summary>
    public static class AppPaths
    {
        /// <summary>Folder with Zenvix.exe and the files shipped with it.</summary>
        public static string InstallDir { get; } = AppContext.BaseDirectory;

        /// <summary>True inside an MSIX package. ZENVIX_FORCE_STORE=1 simulates it for testing.</summary>
        public static bool IsStoreEdition { get; } =
            HasPackageIdentity() || Environment.GetEnvironmentVariable("ZENVIX_FORCE_STORE") == "1";

        /// <summary>Writable root for config, logs, runtimes, databases, SSL and projects. Ends with a separator.</summary>
        public static string DataRoot { get; } = ResolveDataRoot(
            IsStoreEdition,
            InstallDir,
            Environment.GetEnvironmentVariable("ZENVIX_DATA_ROOT"),
            Path.GetPathRoot(Environment.GetFolderPath(Environment.SpecialFolder.Windows)) ?? @"C:\",
            Environment.GetFolderPath(Environment.SpecialFolder.UserProfile),
            CanUse);

        /// <summary>
        /// The Store edition cannot edit the hosts file; browsers resolve *.localhost to this PC without it.
        /// </summary>
        public static string DefaultDomainSuffix => IsStoreEdition ? ".localhost" : ".test";

        public static bool IsLocalhostName(string? host) =>
            host != null && (host.Equals("localhost", StringComparison.OrdinalIgnoreCase)
                             || host.EndsWith(".localhost", StringComparison.OrdinalIgnoreCase));

        /// <summary>Windows DNS does not resolve names like shop.localhost, so Zenvix's own requests map them to loopback.</summary>
        public static IPAddress[]? LoopbackFor(string host) =>
            IsLocalhostName(host) ? new[] { IPAddress.Loopback, IPAddress.IPv6Loopback } : null;

        public static string ResolveDataRoot(bool storeEdition, string installDir, string? overrideDir,
            string systemDrive, string userProfile, Func<string, bool> canUse)
        {
            if (!storeEdition) return installDir;

            if (!string.IsNullOrWhiteSpace(overrideDir)) return WithSeparator(overrideDir);

            // Not under AppData: Windows redirects a packaged app's new AppData files to a private folder
            // that editors, terminals and other tools cannot see. A short path without spaces also suits
            // Nginx and MySQL.
            var preferred = WithSeparator(Path.Combine(systemDrive, "ZenvixData"));
            return canUse(preferred) ? preferred : WithSeparator(Path.Combine(userProfile, "ZenvixData"));
        }

        /// <summary>
        /// Store edition: copies shipped files that Zenvix reads from its writable folder (tools, icons).
        /// Files from a newer package replace older copies; the user's other files are left alone.
        /// </summary>
        public static void SeedShippedFiles(string installDir, string dataRoot)
        {
            if (string.Equals(WithSeparator(installDir), WithSeparator(dataRoot), StringComparison.OrdinalIgnoreCase)) return;

            Directory.CreateDirectory(dataRoot);
            foreach (var relative in new[] { "tools", Path.Combine("Assets", "Icons", "Frameworks") })
            {
                var source = Path.Combine(installDir, relative);
                if (!Directory.Exists(source)) continue;
                foreach (var file in Directory.EnumerateFiles(source, "*", SearchOption.AllDirectories))
                {
                    var target = Path.Combine(dataRoot, relative, Path.GetRelativePath(source, file));
                    if (File.Exists(target) && File.GetLastWriteTimeUtc(target) >= File.GetLastWriteTimeUtc(file)) continue;
                    Directory.CreateDirectory(Path.GetDirectoryName(target)!);
                    File.Copy(file, target, overwrite: true);
                    File.SetAttributes(target, FileAttributes.Normal);   // package files are read-only
                }
            }
        }

        private static string WithSeparator(string path) =>
            Path.GetFullPath(path).TrimEnd(Path.DirectorySeparatorChar, Path.AltDirectorySeparatorChar) + Path.DirectorySeparatorChar;

        private static bool CanUse(string dir)
        {
            try
            {
                Directory.CreateDirectory(dir);
                var probe = Path.Combine(dir, ".write-test-" + Environment.ProcessId);
                File.WriteAllText(probe, "");
                File.Delete(probe);
                return true;
            }
            catch (Exception ex) when (ex is IOException or UnauthorizedAccessException) { return false; }
        }

        private static bool HasPackageIdentity()
        {
            if (!OperatingSystem.IsWindows()) return false;
            const int appModelErrorNoPackage = 15700;
            var length = 0;
            return GetCurrentPackageFullName(ref length, null) != appModelErrorNoPackage;
        }

        [DllImport("kernel32.dll", CharSet = CharSet.Unicode)]
        private static extern int GetCurrentPackageFullName(ref int packageFullNameLength, StringBuilder? packageFullName);
    }
}
