<#
  Builds the Microsoft Store (MSIX) edition of Zenvix. The setup .exe (release.ps1) is not touched.

  For the Store (values from Partner Center > your app > Product identity):
    .\msix\build-msix.ps1 -IdentityName "12345CodersCircle.Zenvix" -Publisher "CN=XXXXXXXX-XXXX-XXXX-XXXX-XXXXXXXXXXXX"
  Upload the .msix from msix\out. The Store signs it; no certificate is needed.

  Local test (needs Windows Developer Mode):
    .\msix\build-msix.ps1 -Register -Check     # install from the build folder and verify inside the package
    .\msix\build-msix.ps1 -Unregister          # remove the test install
#>
[CmdletBinding()]
param(
    [string]$IdentityName = "CodersCircle.Zenvix",
    [string]$Publisher = "CN=00000000-0000-0000-0000-000000000000",
    [string]$PublisherDisplayName = "Coders Circle",
    [string]$DisplayName = "Zenvix",   # must be a name reserved in Partner Center
    [string]$Version,                  # x.y.z.0; default: the version in zenvix.iss
    [switch]$Register,
    [switch]$Check,
    [switch]$Unregister
)

$ErrorActionPreference = "Stop"
$root = Split-Path $PSScriptRoot -Parent
$out = Join-Path $PSScriptRoot "out"
$layout = Join-Path $out "layout"

if ($Unregister) {
    Get-AppxPackage -Name $IdentityName | Remove-AppxPackage
    "Removed $IdentityName (data in C:\ZenvixData is kept)."
    return
}

if (-not $Version) {
    if ((Get-Content "$root\zenvix.iss" -Raw) -notmatch '#define AppVersion "(\d+\.\d+\.\d+)"') { throw "AppVersion not found in zenvix.iss" }
    $Version = "$($Matches[1]).0"
}
if ($Version -notmatch '^\d+\.\d+\.\d+\.0$') { throw "Store versions must look like 1.2.0.0 (last number 0)." }
if ($Publisher -notmatch '^CN=') { throw "-Publisher must start with CN= (copy it from Partner Center)." }

function Find-SdkTool([string]$name) {
    $tool = Get-ChildItem "${env:ProgramFiles(x86)}\Windows Kits\10\bin\*\x64\$name" -ErrorAction SilentlyContinue |
        Sort-Object FullName | Select-Object -Last 1 -ExpandProperty FullName
    if (-not $tool) { throw "$name not found. Install the Windows 10/11 SDK." }
    $tool
}
$makepri = Find-SdkTool "makepri.exe"
$makeappx = Find-SdkTool "makeappx.exe"

if (Get-AppxPackage -Name $IdentityName | Where-Object InstallLocation -eq $layout) {
    Get-AppxPackage -Name $IdentityName | Remove-AppxPackage   # release the old test files before rebuilding
}
if (Test-Path $out) { Remove-Item $out -Recurse -Force }
New-Item -ItemType Directory -Force $layout | Out-Null

"== 1. Publish Zenvix $Version (self-contained)"
dotnet publish "$root\src\Zenvix.UI\Zenvix.UI.csproj" -c Release -r win-x64 --self-contained true `
    -p:DebugType=none -o $layout --nologo -v quiet
if ($LASTEXITCODE -ne 0) { throw "dotnet publish failed." }

"== 2. Add shipped files"
Copy-Item "$root\runtime-manifest.json" $layout -Force
Copy-Item "$root\LICENSE.txt", "$root\THIRD-PARTY-NOTICES.md" $layout
Copy-Item "$root\tools" "$layout\tools" -Recurse -Force
New-Item -ItemType Directory -Force "$layout\Assets\Store" | Out-Null
Copy-Item "$PSScriptRoot\Assets\*.png" "$layout\Assets\Store"

$manifest = Get-Content "$PSScriptRoot\AppxManifest.xml" -Raw -Encoding UTF8
$values = @{ IdentityName = $IdentityName; Publisher = $Publisher; Version = $Version
             PublisherDisplayName = $PublisherDisplayName; DisplayName = $DisplayName }
foreach ($key in $values.Keys) { $manifest = $manifest.Replace("{{$key}}", [Security.SecurityElement]::Escape($values[$key])) }
[IO.File]::WriteAllText("$layout\AppxManifest.xml", $manifest, (New-Object Text.UTF8Encoding $false))

"== 3. Index image resources"
& $makepri createconfig /cf "$out\priconfig.xml" /dq en-US /o | Out-Null
if ($LASTEXITCODE -ne 0) { throw "makepri createconfig failed." }
# one resources.pri for everything: a single package, no per-scale resource packs
$config = [xml](Get-Content "$out\priconfig.xml" -Raw)
if ($config.resources.packaging) { [void]$config.resources.RemoveChild($config.resources.SelectSingleNode("packaging")) }
$config.Save("$out\priconfig.xml")
& $makepri new /pr $layout /cf "$out\priconfig.xml" /mn "$layout\AppxManifest.xml" /of "$layout\resources.pri" /o | Out-Null
if ($LASTEXITCODE -ne 0) { throw "makepri failed." }

"== 4. Pack"
$package = Join-Path $out "Zenvix_${Version}_x64.msix"
$log = & $makeappx pack /d $layout /p $package /o
if ($LASTEXITCODE -ne 0) { $log | Select-Object -Last 15; throw "makeappx failed (manifest or files are invalid)." }
"  package: $package  ($([math]::Round((Get-Item $package).Length / 1MB, 1)) MB)"
if ($Publisher -like "CN=00000000*") { "  NOTE: placeholder identity. Rebuild with the Partner Center values before uploading." }

if ($Register -or $Check) {
    "== 5. Register the test install"
    Add-AppxPackage -Register "$layout\AppxManifest.xml"
}
if ($Check) {
    "== 6. Check inside the package (does not start any service)"
    $family = (Get-AppxPackage -Name $IdentityName).PackageFamilyName
    $report = Join-Path $env:PUBLIC "zenvix-package-check.txt"
    Remove-Item $report -ErrorAction SilentlyContinue
    Invoke-CommandInDesktopPackage -PackageFamilyName $family -AppId Zenvix -Command "$layout\Zenvix.exe" -Args "--package-check `"$report`""
    for ($i = 0; $i -lt 60 -and -not (Test-Path $report); $i++) { Start-Sleep -Milliseconds 500 }
    if (-not (Test-Path $report)) { throw "The packaged app did not report back." }
    Get-Content $report
    Remove-Item $report
}
