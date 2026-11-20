using System;
using System.Drawing;
using System.Linq;
using System.Threading.Tasks;
using System.Windows.Forms;
using Zenvix.Core.Models;
using Zenvix.Runtime.Services;

namespace Zenvix.UI.Services
{
    /// <summary>
    /// Zenvix's icon next to the clock. Zenvix keeps running there when the window is closed, and the
    /// menu has the dashboard's core controls: each service with its status (click to start/stop),
    /// start/stop all, open the window, exit.
    /// </summary>
    public sealed class TrayIcon : IDisposable
    {
        private static readonly RuntimeServiceType[] CoreServices =
        {
            RuntimeServiceType.Nginx, RuntimeServiceType.Apache, RuntimeServiceType.MySQL,
            RuntimeServiceType.MariaDB, RuntimeServiceType.PhpFpm, RuntimeServiceType.Mailpit, RuntimeServiceType.Redis,
        };

        private readonly NotifyIcon _icon;
        private readonly IServicesOrchestrator _services;
        private readonly Action _show;
        private readonly Action _stopAll;
        private readonly Action _exit;
        private bool _hintShown;

        public TrayIcon(IServicesOrchestrator services, Action show, Action stopAll, Action exit)
        {
            _services = services;
            _show = show;
            _stopAll = stopAll;
            _exit = exit;

            Icon icon;
            try { icon = Icon.ExtractAssociatedIcon(Environment.ProcessPath!) ?? SystemIcons.Application; }
            catch { icon = SystemIcons.Application; }

            _icon = new NotifyIcon { Icon = icon, Text = "Zenvix", Visible = true, ContextMenuStrip = new ContextMenuStrip() };
            _icon.ContextMenuStrip.Opening += (_, _) => BuildMenu();
            _icon.MouseClick += (_, e) => { if (e.Button == MouseButtons.Left) _show(); };
            BuildMenu();

            _services.InstanceStateChanged += _ => UpdateTooltip();
            UpdateTooltip();
        }

        private void BuildMenu()
        {
            var menu = _icon.ContextMenuStrip!;
            menu.Items.Clear();

            var open = new ToolStripMenuItem("Open Zenvix", null, (_, _) => _show()) { Font = new Font(menu.Font, FontStyle.Bold) };
            menu.Items.Add(open);
            menu.Items.Add(new ToolStripSeparator());
            menu.Items.Add(new ToolStripMenuItem("SERVICES") { Enabled = false });

            var list = _services.Instances.Where(i => CoreServices.Contains(i.Type)).ToList();
            foreach (var inst in list)
            {
                var running = inst.Status == ServiceStatus.Running;
                var busy = inst.Status is ServiceStatus.Starting or ServiceStatus.Stopping;
                var state = busy ? inst.Status.ToString() : running ? $"Running · port {inst.Port}" : "Stopped";
                var item = new ToolStripMenuItem($"{Label(inst)}    {state}")
                {
                    Checked = running,
                    Enabled = !busy,
                    ToolTipText = running ? "Click to stop" : "Click to start",
                };
                var id = inst.Id;
                item.Click += (_, _) => Run(() => running ? _services.StopAsync(id) : _services.StartAsync(id));
                menu.Items.Add(item);
            }

            menu.Items.Add(new ToolStripSeparator());
            menu.Items.Add(new ToolStripMenuItem("Start all services", null, (_, _) => Run(async () =>
            {
                foreach (var i in list.Where(i => i.Status == ServiceStatus.Stopped || i.Status == ServiceStatus.Error))
                    await _services.StartAsync(i.Id);
            })) { Enabled = list.Any(i => i.Status != ServiceStatus.Running) });
            menu.Items.Add(new ToolStripMenuItem("Stop all services", null, (_, _) => _stopAll())
                { Enabled = list.Any(i => i.Status == ServiceStatus.Running) });
            menu.Items.Add(new ToolStripSeparator());
            menu.Items.Add(new ToolStripMenuItem("Exit Zenvix", null, (_, _) => _exit()));
        }

        private static string Label(RuntimeServiceInstance i) => i.Type switch
        {
            RuntimeServiceType.Nginx => "Nginx",
            RuntimeServiceType.Apache => "Apache",
            RuntimeServiceType.MySQL => "MySQL",
            RuntimeServiceType.MariaDB => "MariaDB",
            RuntimeServiceType.PhpFpm => "PHP",
            RuntimeServiceType.Mailpit => "Mailpit",
            RuntimeServiceType.Redis => "Redis",
            _ => i.Name,
        };

        private void UpdateTooltip()
        {
            try
            {
                var running = _services.Instances.Count(i => CoreServices.Contains(i.Type) && i.Status == ServiceStatus.Running);
                var text = running == 0 ? "Zenvix – no services running" : $"Zenvix – {running} service(s) running";
                _icon.Text = text.Length > 63 ? text[..63] : text;
            }
            catch { }
        }

        private static void Run(Func<Task> action) => _ = Task.Run(async () =>
        {
            try { await action(); }
            catch (Exception ex) { Serilog.Log.Warning(ex, "[Tray] action failed"); }
        });

        /// <summary>Shown the first time the window is closed, so it is clear Zenvix is still running.</summary>
        public void ShowHint()
        {
            if (_hintShown) return;
            _hintShown = true;
            _icon.ShowBalloonTip(4000, "Zenvix is still running",
                "Your sites keep working. Click the Zenvix icon here to open it, or right-click → Exit Zenvix.", ToolTipIcon.Info);
        }

        public void Dispose()
        {
            _icon.Visible = false;
            _icon.Dispose();
        }
    }
}
