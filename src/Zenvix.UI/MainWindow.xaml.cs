using System;
using System.ComponentModel;
using System.Windows;
using System.Windows.Input;
using System.Windows.Media;
using MahApps.Metro.Controls;
using Zenvix.ViewModels.Services;

namespace Zenvix.UI;
public partial class MainWindow : MetroWindow
{
    // The layout is designed for this content size (the default 1300x800 window minus the title bar).
    private const double DesignWidth = 1290;
    private const double DesignHeight = 770;
    private const double MinScale = 0.6;

    private double _scale = 1;
    private bool _applied;

    public MainWindow()
    {
        InitializeComponent();
        Loaded += (_, _) => { FitToScreen(); ApplyScale(); };
        SizeChanged += (_, _) => ApplyScale();
        StateChanged += (_, _) => ApplyScale();
        DpiChanged += (_, _) => ApplyScale();
        UiScale.Changed += () => Dispatcher.BeginInvoke(ApplyScale);
        PreviewKeyDown += OnZoomKeys;
    }

    /// <summary>Closing the window keeps Zenvix (and your sites) running in the tray, like XAMPP or Laragon.</summary>
    protected override void OnClosing(CancelEventArgs e)
    {
        if (!App.IsExiting)
        {
            e.Cancel = true;
            Hide();
            App.ShowTrayHint();
            return;
        }
        base.OnClosing(e);
    }

    /// <summary>On small screens (1366x768, 125% or 150% scaling) the window must fit the work area.</summary>
    private void FitToScreen()
    {
        var area = SystemParameters.WorkArea;
        if (Width > area.Width || Height > area.Height || Top < area.Top || Left < area.Left)
        {
            Width = Math.Min(Width, area.Width);
            Height = Math.Min(Height, area.Height);
            Left = area.Left + (area.Width - Width) / 2;
            Top = area.Top + (area.Height - Height) / 2;
        }
    }

    /// <summary>
    /// Scales the whole UI (layout and fonts together). "Auto" fits the window and is slightly smaller on
    /// high Windows scaling; a size picked in Settings (or Ctrl + / Ctrl −) is used but never overflows.
    /// </summary>
    private void ApplyScale()
    {
        if (Content is not FrameworkElement root || ActualWidth <= 0) return;
        var fit = Math.Min(ActualWidth / DesignWidth, (ActualHeight - TitleBarHeight) / DesignHeight);
        var dpi = VisualTreeHelper.GetDpi(this).DpiScaleX;            // 1.25 at 125% Windows scaling
        var preferred = UiScale.Fixed ?? Math.Clamp(1 - (dpi - 1) * 0.4, 0.8, 1.0);
        var scale = Math.Round(Math.Clamp(Math.Min(fit, preferred), MinScale, 1.25), 2);
        if (_applied && Math.Abs(scale - _scale) < 0.004) return;
        _applied = true;
        _scale = scale;

        if (Math.Abs(scale - 1) < 0.005)
        {
            root.LayoutTransform = Transform.Identity;
            TextOptions.SetTextFormattingMode(this, TextFormattingMode.Display);
        }
        else
        {
            root.LayoutTransform = new ScaleTransform(scale, scale);
            // Scaled text stays sharp with Ideal layout; Display mode blurs when resized.
            TextOptions.SetTextFormattingMode(this, TextFormattingMode.Ideal);
        }
    }

    private void OnZoomKeys(object sender, System.Windows.Input.KeyEventArgs e)
    {
        if ((Keyboard.Modifiers & ModifierKeys.Control) == 0) return;
        switch (e.Key)
        {
            case Key.OemPlus: case Key.Add: UiScale.Step(+1, _scale); e.Handled = true; break;
            case Key.OemMinus: case Key.Subtract: UiScale.Step(-1, _scale); e.Handled = true; break;
            case Key.D0: case Key.NumPad0: UiScale.Step(0, _scale); e.Handled = true; break;
        }
    }
}
