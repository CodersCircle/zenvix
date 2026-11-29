using System;
using System.Diagnostics;
using System.IO;
using System.Linq;
using System.Net.Sockets;
using System.Threading.Tasks;
using Serilog;

namespace Zenvix.Runtime.Services
{
    /// <summary>
    /// Start/stop helpers for Zenvix's MySQL / MariaDB.
    /// Killing mysqld forces InnoDB crash recovery (re-opening every table) on the next start - with
    /// hundreds of tables that took 30-60 s. A normal SHUTDOWN makes the next start take a few seconds.
    /// </summary>
    public static class MySqlControl
    {
        public static bool IsListening(int port, int timeoutMs = 400)
        {
            try
            {
                using var c = new TcpClient();
                return c.ConnectAsync("127.0.0.1", port).Wait(timeoutMs) && c.Connected;
            }
            catch { return false; }
        }

        /// <summary>True when a mysqld/mariadbd from this Zenvix install already accepts connections on the port.</summary>
        public static Process? FindRunningZenvixServer(int port)
        {
            if (!IsListening(port)) return null;
            foreach (var name in new[] { "mysqld", "mariadbd" })
                foreach (var p in Process.GetProcessesByName(name))
                {
                    try
                    {
                        if (!ProcessOwnership.IsZenvixOwned(p)) continue;
                        // The server may run as a monitor + child pair; the one that owns the port is the child.
                        return p;
                    }
                    catch { }
                }
            return null;
        }

        private static string? ClientExe(string binDir) =>
            new[] { "mysql.exe", "mariadb.exe" }.Select(n => Path.Combine(binDir, n)).FirstOrDefault(File.Exists);

        /// <summary>
        /// Asks the server to shut down (SHUTDOWN statement) and waits until the port closes.
        /// Returns false when that did not work, so the caller can fall back to killing it.
        /// </summary>
        public static async Task<bool> ShutdownGracefullyAsync(string binDir, int port, string user, string password, int waitMs = 30_000)
        {
            var client = ClientExe(binDir);
            if (client == null || !IsListening(port)) return !IsListening(port);

            foreach (var (u, p) in new[] { (user, password), ("root", "") }.Distinct())
            {
                try
                {
                    var psi = new ProcessStartInfo(client)
                    {
                        UseShellExecute = false, CreateNoWindow = true,
                        RedirectStandardOutput = true, RedirectStandardError = true,
                    };
                    foreach (var a in new[] { "--protocol=TCP", "-h", "127.0.0.1", "-P", port.ToString(), $"-u{u}", "--connect-timeout=5", "-e", "SHUTDOWN" })
                        psi.ArgumentList.Add(a);
                    psi.Environment["MYSQL_PWD"] = p; // not on the command line
                    using var proc = Process.Start(psi)!;
                    _ = proc.StandardOutput.ReadToEndAsync();
                    var err = proc.StandardError.ReadToEndAsync();
                    if (!proc.WaitForExit(15_000)) { try { proc.Kill(true); } catch { } continue; }
                    Log.Debug("[MySQL] SHUTDOWN as {User}: exit {Code} {Err}", u, proc.ExitCode, (await err).Trim());
                }
                catch (Exception ex) { Log.Debug(ex, "[MySQL] SHUTDOWN attempt failed"); continue; }

                var sw = Stopwatch.StartNew();
                while (sw.ElapsedMilliseconds < waitMs)
                {
                    if (!IsListening(port, 200)) { await Task.Delay(300); return true; } // port closed: server is exiting
                    await Task.Delay(250);
                }
            }
            return false;
        }

        /// <summary>After SHUTDOWN the port closes first; wait until the process has really exited (files released).</summary>
        public static async Task WaitForExitAsync(Process? proc, int waitMs = 20_000)
        {
            if (proc == null) return;
            try { await Task.Run(() => proc.WaitForExit(waitMs)); } catch { }
        }
    }
}
