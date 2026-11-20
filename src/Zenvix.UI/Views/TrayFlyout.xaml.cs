using System;
using System.Collections.ObjectModel;
using System.Linq;
using System.Threading.Tasks;
using System.Windows;
using System.Windows.Input;
using System.Windows.Media;
using Brush = System.Windows.Media.Brush;
using Brushes = System.Windows.Media.Brushes;
using Color = System.Windows.Media.Color;
using Zenvix.Core.Models;
using Zenvix.Runtime.Services;

namespace Zenvix.UI.Views
{
    public sealed class TrayServiceRow
    {
        public Guid Id { get; init; }
        public string Name { get; init; } = "";
        public string State { get; init; } = "";
        public bool Running { get; init; }
        public bool CanAct { get; init; }
        public string ActionText => Running ? "Stop" : "Start";
        public Brush ActionBrush => Running ? Brushes.IndianRed : (Brush)System.Windows.Application.Current.FindResource("AccentBrush");
        public Brush DotBrush { get; init; } = Brushes.Gray;
    }

    /// <summary>Zenvix-styled popup shown from the tray icon (instead of a native Windows menu).</summary>
    public partial class TrayFlyout : System.Windows.Window
    {
        private static readonly RuntimeServiceType[] CoreServices =
        {
            RuntimeServiceType.Nginx, RuntimeServiceType.Apache, RuntimeServiceType.MySQL,
            RuntimeServiceType.MariaDB, RuntimeServiceType.PhpFpm, RuntimeServiceType.Mailpit, RuntimeServiceType.Redis,
        };

        private readonly IServicesOrchestrator _services;
        private readonly Action _open;
        private readonly Action<string> _openPage;
        private readonly Action _stopAll;
        private readonly Action _exit;
        private readonly string _version;
        private readonly ObservableCollection<TrayServiceRow> _rows = new();
        private DateTime _shownAt;

        public TrayFlyout(IServicesOrchestrator services, string version, Action open, Action<string> openPage, Action stopAll, Action exit)
        {
            InitializeComponent();
            _services = services;
            _version = version;
            _open = open;
            _openPage = openPage;
            _stopAll = stopAll;
            _exit = exit;
            ServiceList.ItemsSource = _rows;
            // Opening from Windows' hidden-icons panel: that panel closing steals focus right away; don't hide then.
            Deactivated += (_, _) =>
            {
                if ((DateTime.Now - _shownAt).TotalMilliseconds < 600) { Dispatcher.BeginInvoke(() => { Activate(); Focus(); }); return; }
                Hide();
            };
            KeyDown += (_, e) => { if (e.Key == Key.Escape) Hide(); };
            SizeChanged += (_, _) => { if (IsVisible) Reposition(); };
            _services.InstanceStateChanged += _ => Dispatcher.BeginInvoke(() => { if (IsVisible) Refresh(); });
        }

        /// <summary>Shows the popup above the tray (bottom-right of the work area, or near a top/side taskbar).</summary>
        public void ShowNearTray()
        {
            Refresh();
            _shownAt = DateTime.Now;
            Show();
            Reposition();
            Activate();
            Focus();
        }

        /// <summary>Keeps the popup just above the tray, using its real height (it changes with the service list).</summary>
        private void Reposition()
        {
            UpdateLayout();
            var area = SystemParameters.WorkArea;
            var screen = new Rect(0, 0, SystemParameters.PrimaryScreenWidth, SystemParameters.PrimaryScreenHeight);
            var h = Math.Min(ActualHeight, area.Height);
            Left = area.Left > screen.Left + 1 ? area.Left - 4 : area.Right - ActualWidth + 4;   // taskbar left / otherwise right
            Top = area.Top > screen.Top + 1 ? area.Top - 4 : area.Bottom - h + 4;                // taskbar top / otherwise bottom
        }

        private void Refresh()
        {
            var list = _services.Instances.Where(i => CoreServices.Contains(i.Type)).ToList();
            _rows.Clear();
            foreach (var i in list)
            {
                var running = i.Status == ServiceStatus.Running;
                var busy = i.Status is ServiceStatus.Starting or ServiceStatus.Stopping;
                _rows.Add(new TrayServiceRow
                {
                    Id = i.Id,
                    Name = Label(i),
                    Running = running,
                    CanAct = !busy,
                    State = busy ? $"{i.Status}..." : running ? $"Running · port {i.Port}" : i.Status == ServiceStatus.Error ? "Error" : "Stopped",
                    DotBrush = running ? (Brush)FindResource("SuccessBrush")
                             : busy ? (Brush)FindResource("WarningBrush")
                             : i.Status == ServiceStatus.Error ? (Brush)FindResource("ErrorBrush") : Brushes.LightGray,
                });
            }

            var up = list.Count(i => i.Status == ServiceStatus.Running);
            Subtitle.Text = $"v{_version} · {up} of {list.Count} services running";
            var errors = list.Count(i => i.Status == ServiceStatus.Error);
            (StatusPill.Background, StatusPillText.Foreground, StatusPillText.Text) =
                errors > 0 ? (new SolidColorBrush(Color.FromRgb(0xFE, 0xE2, 0xE2)), new SolidColorBrush(Color.FromRgb(0xB9, 0x1C, 0x1C)), "Needs attention")
                : up > 0 ? (new SolidColorBrush(Color.FromRgb(0xDC, 0xFC, 0xE7)), new SolidColorBrush(Color.FromRgb(0x15, 0x80, 0x3D)), "Running")
                : (new SolidColorBrush(Color.FromRgb(0xF1, 0xF5, 0xF9)), new SolidColorBrush(Color.FromRgb(0x47, 0x55, 0x69)), "Idle");
            StartAllButton.IsEnabled = list.Any(i => i.Status is ServiceStatus.Stopped or ServiceStatus.Error);
            StopAllButton.IsEnabled = up > 0;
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

        private void OnToggleService(object sender, RoutedEventArgs e)
        {
            if ((sender as FrameworkElement)?.Tag is not TrayServiceRow row) return;
            Run(() => row.Running ? _services.StopAsync(row.Id) : _services.StartAsync(row.Id));
        }

        private void OnStartAll(object sender, RoutedEventArgs e) => Run(async () =>
        {
            foreach (var i in _services.Instances.Where(i => CoreServices.Contains(i.Type) && i.Status is ServiceStatus.Stopped or ServiceStatus.Error).ToList())
                await _services.StartAsync(i.Id);
        });

        private void OnStopAll(object sender, RoutedEventArgs e) => _stopAll();
        private void OnOpen(object sender, RoutedEventArgs e) { Hide(); _open(); }
        private void OnOpenPage(object sender, RoutedEventArgs e) { Hide(); _openPage((string)((FrameworkElement)sender).Tag); }
        private void OnExit(object sender, RoutedEventArgs e) { Hide(); _exit(); }

        private static void Run(Func<Task> action) => _ = Task.Run(async () =>
        {
            try { await action(); }
            catch (Exception ex) { Serilog.Log.Warning(ex, "[Tray] action failed"); }
        });
    }
}
