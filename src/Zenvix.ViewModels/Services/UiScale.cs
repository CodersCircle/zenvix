using System;
using System.IO;
using System.Text.Json;

namespace Zenvix.ViewModels.Services
{
    /// <summary>
    /// Interface size chosen in Settings. "Auto" fits the window and makes the UI a bit smaller on
    /// high Windows scaling (125%, 150%); a percentage is used as-is (never larger than the window allows).
    /// </summary>
    public static class UiScale
    {
        public static readonly string[] Options = { "Auto", "70%", "80%", "90%", "100%", "110%" };

        private static readonly string ConfigFile = Path.Combine(AppDomain.CurrentDomain.BaseDirectory, "config", "ui.json");
        private static string? _current;

        public static event Action? Changed;

        public static string Current
        {
            get
            {
                if (_current != null) return _current;
                try
                {
                    if (File.Exists(ConfigFile))
                    {
                        using var doc = JsonDocument.Parse(File.ReadAllText(ConfigFile));
                        if (doc.RootElement.TryGetProperty("InterfaceSize", out var v) && Array.IndexOf(Options, v.GetString()) >= 0)
                            return _current = v.GetString()!;
                    }
                }
                catch { }
                return _current = "Auto";
            }
        }

        /// <summary>Fixed factor, or null for Auto.</summary>
        public static double? Fixed => Current == "Auto" ? null : int.Parse(Current.TrimEnd('%')) / 100.0;

        public static void Set(string option)
        {
            if (Array.IndexOf(Options, option) < 0 || option == Current) return;
            _current = option;
            try
            {
                Directory.CreateDirectory(Path.GetDirectoryName(ConfigFile)!);
                File.WriteAllText(ConfigFile, JsonSerializer.Serialize(new { InterfaceSize = option }));
            }
            catch { }
            Changed?.Invoke();
        }

        /// <summary>Ctrl + / Ctrl − step through the fixed sizes; Ctrl 0 goes back to Auto.</summary>
        public static void Step(int direction, double currentFactor)
        {
            if (direction == 0) { Set("Auto"); return; }
            var current = (int)Math.Round(currentFactor * 10) * 10;
            for (var i = direction > 0 ? 1 : Options.Length - 1; i > 0 && i < Options.Length; i += direction > 0 ? 1 : -1)
            {
                var pct = int.Parse(Options[i].TrimEnd('%'));
                if (direction > 0 ? pct > current : pct < current) { Set(Options[i]); return; }
            }
        }
    }
}
