using System;
using System.Windows;
using Microsoft.Extensions.DependencyInjection;
using Zenvix.Core.Services;
using Zenvix.Runtime.Services;
using Zenvix.ViewModels;
using Zenvix.ViewModels.Services;
using Zenvix.Modules.Services;
using Zenvix.UI.Services;

namespace Zenvix.UI
{
    public partial class App : System.Windows.Application
    {
        public static IServiceProvider ServiceProvider { get; private set; } = null!;

        /// <summary>True when Zenvix is really quitting (tray → Exit, Windows shutdown, update); otherwise closing hides to the tray.</summary>
        public static bool IsExiting { get; private set; }

        private static System.Threading.Mutex? _singleInstance;
        private static System.Threading.EventWaitHandle? _showSignal;
        private Zenvix.UI.Services.TrayIcon? _tray;

        /// <summary>A packaged app starts in System32 and cannot write to its own folder.</summary>
        private static void PrepareStoreEdition()
        {
            System.IO.Directory.CreateDirectory(Zenvix.Shared.AppPaths.DataRoot);
            Zenvix.Shared.AppPaths.SeedShippedFiles(Zenvix.Shared.AppPaths.InstallDir, Zenvix.Shared.AppPaths.DataRoot);
            Environment.CurrentDirectory = Zenvix.Shared.AppPaths.DataRoot;
        }

        protected override void OnStartup(StartupEventArgs e)
        {
            if (Zenvix.Shared.AppPaths.IsStoreEdition) PrepareStoreEdition();

            // Packaging check (used by msix\build-msix.ps1): report paths and exit without touching any service.
            if (e.Args.Length == 2 && e.Args[0] == "--package-check")
            {
                System.IO.File.WriteAllLines(e.Args[1], new[]
                {
                    "store=" + Zenvix.Shared.AppPaths.IsStoreEdition,
                    "install=" + Zenvix.Shared.AppPaths.InstallDir,
                    "data=" + Zenvix.Shared.AppPaths.DataRoot,
                    "manifest=" + System.IO.File.Exists(System.IO.Path.Combine(Zenvix.Shared.AppPaths.InstallDir, "runtime-manifest.json")),
                    "seededTools=" + System.IO.Directory.Exists(System.IO.Path.Combine(Zenvix.Shared.AppPaths.DataRoot, "tools")),
                });
                IsExiting = true;
                Shutdown();
                return;
            }

            // One Zenvix at a time: starting it again (Start menu, desktop icon) shows the running one,
            // instead of a second copy fighting over ports 80/3307.
            var id = "Zenvix-" + Environment.UserName;
            _singleInstance = new System.Threading.Mutex(true, id + "-instance", out var isFirst);
            _showSignal = new System.Threading.EventWaitHandle(false, System.Threading.EventResetMode.AutoReset, id + "-show");
            if (!isFirst)
            {
                _showSignal.Set();
                IsExiting = true;
                Shutdown();
                return;
            }
            System.Threading.ThreadPool.RegisterWaitForSingleObject(_showSignal,
                (_, _) => Dispatcher.BeginInvoke(ShowMainWindow), null, -1, false);

            Zenvix.Shared.LoggingConfiguration.Setup();
            RegisterGlobalExceptionHandlers();

            base.OnStartup(e);

            var serviceCollection = new ServiceCollection();
            ConfigureServices(serviceCollection);

            ServiceProvider = serviceCollection.BuildServiceProvider();

            // Initialize Services
            var stateManager = ServiceProvider.GetRequiredService<IRuntimeStateManager>();
            stateManager.AddEvent("Zenvix started.");

            // Launch Main Window
            var mainWindow = new MainWindow();
            var mainVm = ServiceProvider.GetRequiredService<MainViewModel>();
            mainWindow.DataContext = mainVm;
            MainWindow = mainWindow;
            mainWindow.Show();

            // Runs in the tray like XAMPP / Laragon, with the dashboard's service controls.
            var flyout = new Zenvix.UI.Views.TrayFlyout(
                ServiceProvider.GetRequiredService<IServicesOrchestrator>(),
                ServiceProvider.GetRequiredService<IAppUpdaterService>().CurrentVersion,
                open: ShowMainWindow,
                openPage: page => { ShowMainWindow(); mainVm.NavigateCommand.Execute(page); },
                stopAll: () => { if (mainVm.StopAllServicesCommand.CanExecute(null)) mainVm.StopAllServicesCommand.Execute(null); },
                exit: ExitZenvix);
            _tray = new Zenvix.UI.Services.TrayIcon(ServiceProvider.GetRequiredService<IServicesOrchestrator>(), flyout);
            SessionEnding += (_, _) => IsExiting = true; // Windows shutdown / installer closing Zenvix

            // Quietly copy databases from XAMPP / WAMP / Laragon / a local MySQL into Zenvix MySQL, once per
            // database, so projects keep their data even if that stack is uninstalled. Log only, no UI.
            var importer = ServiceProvider.GetRequiredService<ILegacyDatabaseImporter>();
            _ = System.Threading.Tasks.Task.Run(async () =>
            {
                try
                {
                    await System.Threading.Tasks.Task.Delay(TimeSpan.FromSeconds(20));
                    await importer.AutoImportAsync();
                }
                catch (Exception ex) { Serilog.Log.Warning(ex, "[Import] background import failed"); }
            });
        }

        private bool _errorDialogOpen;
        private string? _lastErrorMessage;
        private DateTime _lastErrorShown;

        private void RegisterGlobalExceptionHandlers()
        {
            DispatcherUnhandledException += (_, args) =>
            {
                Serilog.Log.Error(args.Exception, "Unhandled UI exception");
                args.Handled = true;

                // One error can repeat for every item in a list – show a single dialog, never a pile.
                var message = args.Exception.InnerException?.Message ?? args.Exception.Message;
                if (_errorDialogOpen || (message == _lastErrorMessage && DateTime.Now - _lastErrorShown < TimeSpan.FromSeconds(30)))
                    return;

                _errorDialogOpen = true;
                _lastErrorMessage = message;
                _lastErrorShown = DateTime.Now;
                try
                {
                    System.Windows.MessageBox.Show(
                        $"Something went wrong:\n\n{message}\n\nDetails were written to logs\\zenvix.log.",
                        "Zenvix", MessageBoxButton.OK, MessageBoxImage.Error);
                }
                finally { _errorDialogOpen = false; }
            };

            AppDomain.CurrentDomain.UnhandledException += (_, args) =>
            {
                Serilog.Log.Fatal(args.ExceptionObject as Exception, "Fatal unhandled exception");
                Serilog.Log.CloseAndFlush();
            };

            System.Threading.Tasks.TaskScheduler.UnobservedTaskException += (_, args) =>
            {
                Serilog.Log.Error(args.Exception, "Unobserved task exception");
                args.SetObserved();
            };
        }

        private void ShowMainWindow()
        {
            if (MainWindow == null) return;
            MainWindow.Show();
            if (MainWindow.WindowState == WindowState.Minimized) MainWindow.WindowState = WindowState.Normal;
            MainWindow.Activate();
            MainWindow.Topmost = true;  // bring to front even when another app has focus
            MainWindow.Topmost = false;
            MainWindow.Focus();
        }

        public static void ShowTrayHint() => (Current as App)?._tray?.ShowHint();

        /// <summary>Tray → Exit Zenvix: stop services and quit for real.</summary>
        public void ExitZenvix()
        {
            IsExiting = true;
            MainWindow?.Close();
            Shutdown();
        }

        protected override void OnExit(ExitEventArgs e)
        {
            _tray?.Dispose();
            if (ServiceProvider == null) { base.OnExit(e); return; } // second instance: nothing to stop
            Serilog.Log.Information("Zenvix shutting down – stopping managed services.");
            try { ServiceProvider?.GetService<Zenvix.Modules.Deployment.IShareTunnelService>()?.StopAll(); } catch { }
            try { ServiceProvider?.GetService<Zenvix.Modules.Scaling.IScalingManager>()?.StopAll(); } catch { }
            try { ServiceProvider?.GetService<Zenvix.Modules.Containers.IContainerEngine>()?.StopAllAsync().Wait(TimeSpan.FromSeconds(20)); } catch { }
            try
            {
                // Don't leave orphaned nginx/mysqld/php-cgi holding ports after the window closes.
                var orchestrator = ServiceProvider?.GetService<IServicesOrchestrator>();
                if (orchestrator != null)
                {
                    var running = orchestrator.Instances
                        .Where(i => i.ProcessId.HasValue || i.Status == Zenvix.Core.Models.ServiceStatus.Running)
                        .Select(i => orchestrator.StopAsync(i.Id))
                        .ToArray();
                    System.Threading.Tasks.Task.WaitAll(running, TimeSpan.FromSeconds(30)); // databases shut down cleanly
                }
            }
            catch (Exception ex) { Serilog.Log.Warning(ex, "Failed to stop services on exit"); }
            Serilog.Log.CloseAndFlush();
            base.OnExit(e);
        }

        private void ConfigureServices(IServiceCollection services)
        {
            // Infrastructure & Runtime
            services.AddSingleton<IProcessManager, ProcessManager>();
            services.AddSingleton<IServiceOrchestrator, ServiceOrchestrator>();
            services.AddSingleton<IRuntimeEngine, RuntimeEngine>();
            services.AddSingleton<ICommunicationServer, NamedPipeServer>();
            services.AddSingleton<IEmbeddedToolsOrchestrator, EmbeddedToolsOrchestrator>();
            services.AddSingleton<IDatabaseOrchestrationService, DatabaseOrchestrationService>();
            services.AddSingleton<IPhpMyAdminService, PhpMyAdminService>();
            services.AddSingleton<ILocalStackConflictResolver, LocalStackConflictResolver>();
            services.AddSingleton<IServicesOrchestrator, ServicesOrchestrator>();

            // Modules
            services.AddSingleton<IDomainManager, HostsManager>();
            services.AddSingleton<ISSLManager, SSLManager>();
            services.AddSingleton<IEnvironmentManager, EnvironmentManager>();
            services.AddSingleton<IProjectScanner, ProjectScanner>();
            services.AddSingleton<ITemplateGenerator, TemplateGenerator>();
            services.AddSingleton<IAIDiagnosticService, AIDiagnosticService>();
            services.AddSingleton<IRuntimeVersionManager, RuntimeVersionManager>();
            services.AddSingleton<IThemeService, ThemeService>();
            services.AddSingleton<IDispatcherService, DispatcherService>();
            services.AddSingleton<IDialogService, WpfDialogService>();
            services.AddSingleton<IRuntimeStateManager, RuntimeStateManager>();
            services.AddSingleton<IRuntimeStateBridge, RuntimeStateBridge>();
            services.AddSingleton<IAppUpdaterService, AppUpdaterService>();
            services.AddSingleton<IClipboardService, WpfClipboardService>();
            services.AddSingleton<IRuntimeLocator, RuntimeLocator>();
            services.AddSingleton<IRuntimeInstaller, RuntimeInstaller>();
            services.AddSingleton<IDatabaseCredentialsManager, DatabaseCredentialsManager>();
            services.AddSingleton<IRuntimeConfigGenerator, RuntimeConfigGenerator>();
            services.AddSingleton<IWebsiteOrchestrator, WebsiteOrchestrator>();
            services.AddSingleton<Zenvix.Modules.Services.ILegacyDatabaseImporter, Zenvix.Modules.Services.LegacyDatabaseImporter>();

            // Deployment & containers
            services.AddSingleton<Zenvix.Modules.Deployment.IDeploymentStore, Zenvix.Modules.Deployment.DeploymentStore>();
            services.AddSingleton<Zenvix.Modules.Deployment.ISshDeployService, Zenvix.Modules.Deployment.SshDeployService>();
            services.AddSingleton<Zenvix.Modules.Deployment.IGitDeployService, Zenvix.Modules.Deployment.GitDeployService>();
            services.AddSingleton<Zenvix.Modules.Deployment.IShareTunnelService, Zenvix.Modules.Deployment.ShareTunnelService>();
            services.AddSingleton<Zenvix.Modules.Deployment.IDemoShareService, Zenvix.Modules.Deployment.DemoShareService>();
            services.AddSingleton<Zenvix.Modules.Containers.IContainerEngine, Zenvix.Modules.Containers.ContainerEngine>();
            services.AddSingleton<Zenvix.Modules.Toolchain.IToolchainManager, Zenvix.Modules.Toolchain.ToolchainManager>();
            services.AddSingleton<Zenvix.Modules.Toolchain.IProjectScaffolder, Zenvix.Modules.Toolchain.ProjectScaffolder>();
            services.AddSingleton<Zenvix.Modules.Toolchain.IUpdateService, Zenvix.Modules.Toolchain.UpdateService>();
            services.AddSingleton<UpdatesViewModel>();

            // ViewModels
            services.AddSingleton<Zenvix.ViewModels.Deployment.DeploymentViewModel>();
            services.AddSingleton<Zenvix.ViewModels.Containers.ContainersViewModel>();
            services.AddSingleton<LogsViewModel>();
            services.AddSingleton<Zenvix.Modules.Scaling.IScalingManager, Zenvix.Modules.Scaling.ScalingManager>();
            services.AddSingleton<Zenvix.Modules.ApiTesting.IApiTestingService, Zenvix.Modules.ApiTesting.ApiTestingService>();
            services.AddSingleton<ScalingViewModel>();
            services.AddSingleton<ApiTestingViewModel>();
            services.AddSingleton<DatabasesViewModel>();
            services.AddSingleton<ServicesViewModel>();
            services.AddSingleton<WebsitesViewModel>();
            services.AddSingleton<SettingsViewModel>();
            services.AddSingleton<MainViewModel>();
        }
    }
}
