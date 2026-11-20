using System;
using System.Drawing;
using System.Linq;
using System.Windows.Forms;
using Zenvix.Core.Models;
using Zenvix.Runtime.Services;
using Zenvix.UI.Views;

namespace Zenvix.UI.Services
{
    /// <summary>
    /// Zenvix's icon next to the clock. Zenvix keeps running there when the window is closed. Clicking the
    /// icon (left or right) opens a Zenvix-styled popup (<see cref="TrayFlyout"/>) with the dashboard's
    /// core controls, instead of a native Windows menu.
    /// </summary>
    public sealed class TrayIcon : IDisposable
    {
        private readonly NotifyIcon _icon;
        private readonly IServicesOrchestrator _services;
        private readonly TrayFlyout _flyout;
        private DateTime _lastHidden;
        private bool _hintShown;

        public TrayIcon(IServicesOrchestrator services, TrayFlyout flyout)
        {
            _services = services;
            _flyout = flyout;
            _flyout.IsVisibleChanged += (_, _) => { if (!_flyout.IsVisible) _lastHidden = DateTime.Now; };

            Icon icon;
            try { icon = Icon.ExtractAssociatedIcon(Environment.ProcessPath!) ?? SystemIcons.Application; }
            catch { icon = SystemIcons.Application; }

            _icon = new NotifyIcon { Icon = icon, Text = "Zenvix", Visible = true };
            _icon.MouseUp += (_, _) => Toggle();
            _icon.BalloonTipClicked += (_, _) => Toggle();

            _services.InstanceStateChanged += _ => UpdateTooltip();
            UpdateTooltip();
        }

        private void Toggle()
        {
            // Clicking the icon while the popup is open first deactivates (hides) it: don't reopen it then.
            if (_flyout.IsVisible || (DateTime.Now - _lastHidden).TotalMilliseconds < 300) { _flyout.Hide(); return; }
            _flyout.ShowNearTray();
        }

        private void UpdateTooltip()
        {
            try
            {
                var running = _services.Instances.Count(i => i.Status == ServiceStatus.Running);
                var text = running == 0 ? "Zenvix – no services running" : $"Zenvix – {running} service(s) running";
                _icon.Text = text.Length > 63 ? text[..63] : text;
            }
            catch { }
        }

        /// <summary>Shown the first time the window is closed, so it is clear Zenvix is still running.</summary>
        public void ShowHint()
        {
            if (_hintShown) return;
            _hintShown = true;
            _icon.ShowBalloonTip(4000, "Zenvix is still running",
                "Your sites keep working. Click the Zenvix icon here for services, or Exit Zenvix.", ToolTipIcon.Info);
        }

        public void Dispose()
        {
            _icon.Visible = false;
            _icon.Dispose();
            _flyout.Close();
        }
    }
}
