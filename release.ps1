<#
  Builds a Zenvix release and (with a code signing certificate) signs everything:
    dist\Zenvix.exe -> uninstaller (unins000.exe) -> setup .exe, each with a timestamp.

  Signed release:
    .\release.ps1 -Thumbprint "AB12...EF"
  Unsigned build (as before):
    .\release.ps1 -Unsigned

  The thumbprint is the certificate's, as shown in Windows once your USB token / cloud signing app is running:
    Get-ChildItem Cert:\CurrentUser\My -CodeSigningCert | Format-List Subject, Thumbprint, NotAfter

  See SIGNING.md for the full guide.
#>
[CmdletBinding()]
param(
    [string]$Thumbprint,
    [string]$TimestampUrl = "http://timestamp.digicert.com",   # use your CA's server if they give one
    [switch]$Unsigned,
    [string]$OutDir,                                           # default: versions\
    [switch]$Force,                                            # allow replacing an existing installer
    [string]$TestPfx,                                          # pipeline testing only (self-signed .pfx)
    [string]$TestPfxPassword
)

$ErrorActionPreference = "Stop"
$root = $PSScriptRoot
Set-Location $root

$signing = -not $Unsigned
if ($signing -and -not $Thumbprint -and -not $TestPfx) {
    throw "Give -Thumbprint <certificate thumbprint> for a signed release, or -Unsigned for an unsigned build."
}

# Version must match in both places.
$iss = Get-Content "$root\zenvix.iss" -Raw
if ($iss -notmatch '#define AppVersion "([\d\.]+)"') { throw "AppVersion not found in zenvix.iss" }
$version = $Matches[1]
$proj = Get-Content "$root\src\Zenvix.UI\Zenvix.UI.csproj" -Raw
if ($proj -notmatch "<FileVersion>$([regex]::Escape($version))\.0</FileVersion>") {
    throw "Version mismatch: zenvix.iss says $version, src\Zenvix.UI\Zenvix.UI.csproj has a different FileVersion."
}

if (-not $OutDir) { $OutDir = Join-Path $root "versions" }
$name = "Zenvix-Setup-V" + ($version -replace '\.', '')
$setup = Join-Path $OutDir "$name.exe"
if ((Test-Path $setup) -and -not $Force) {
    throw "$setup already exists. Published installers should not change: raise the version (zenvix.iss + csproj), or pass -Force."
}

$iscc = @("$env:LOCALAPPDATA\Programs\Inno Setup 6\ISCC.exe", "${env:ProgramFiles(x86)}\Inno Setup 6\ISCC.exe") |
    Where-Object { Test-Path $_ } | Select-Object -First 1
if (-not $iscc) { throw "Inno Setup 6 not found." }

if ($signing) {
    $signtool = Get-ChildItem "${env:ProgramFiles(x86)}\Windows Kits\10\bin\*\x64\signtool.exe" -ErrorAction SilentlyContinue |
        Sort-Object FullName | Select-Object -Last 1 -ExpandProperty FullName
    if (-not $signtool) { throw "signtool.exe not found. Install the Windows SDK (Signing Tools)." }
    if ($TestPfx) { $certArgs = @("/f", (Resolve-Path $TestPfx).Path, "/p", $TestPfxPassword) }
    else {
        $Thumbprint = ($Thumbprint -replace '[^0-9A-Fa-f]', '').ToUpper()
        $certArgs = @("/sha1", $Thumbprint)
    }
}

function Assert-Signed([string]$file) {
    $s = Get-AuthenticodeSignature $file
    if (-not $s.SignerCertificate) { throw "$file is NOT signed." }
    if (-not $s.TimeStamperCertificate) { throw "$file has no timestamp (it would stop being valid when the certificate expires)." }
    if ($s.Status -ne "Valid" -and -not $TestPfx) { throw "$file signature is not valid: $($s.Status) - $($s.StatusMessage)" }
    "  signed: $(Split-Path $file -Leaf)  [$($s.Status)]  $($s.SignerCertificate.Subject)"
}

"== 1. Publish Zenvix $version"
Remove-Item "$root\dist\Zenvix.exe" -Force -ErrorAction SilentlyContinue   # never reuse an older (signed) file
dotnet publish "$root\src\Zenvix.UI\Zenvix.UI.csproj" -c Release -r win-x64 --self-contained true `
    -p:PublishSingleFile=true -p:IncludeNativeLibrariesForSelfExtract=true -p:EnableCompressionInSingleFile=true `
    -p:DebugType=none -o "$root\dist" --nologo -v quiet
if ($LASTEXITCODE -ne 0) { throw "dotnet publish failed." }
Copy-Item "$root\runtime-manifest.json" "$root\dist\" -Force
robocopy "$root\tools" "$root\dist\tools" /E /NFL /NDL /NJH /NJS | Out-Null
if ($LASTEXITCODE -ge 8) { throw "Copying tools failed." }

if ($signing) {
    "== 2. Sign Zenvix.exe"
    & $signtool sign /fd SHA256 /tr $TimestampUrl /td SHA256 @certArgs /d "Zenvix" "$root\dist\Zenvix.exe"
    if ($LASTEXITCODE -ne 0) { throw "Signing Zenvix.exe failed. Is the token plugged in / the cloud signing app logged in?" }
    Assert-Signed "$root\dist\Zenvix.exe"
}

"== 3. Build installer$(if ($signing) { ' (signs uninstaller and setup)' })"
$isccArgs = @("/Q", "/O$OutDir", "/F$name")
if ($signing) {
    # Inno's own syntax: $q = quote, $f = the file to sign.
    $certText = if ($TestPfx) { '/f $q' + (Resolve-Path $TestPfx).Path + '$q /p ' + $TestPfxPassword } else { "/sha1 $Thumbprint" }
    $command = '$q' + $signtool + '$q sign /fd SHA256 /tr ' + $TimestampUrl + ' /td SHA256 ' + $certText + ' /d Zenvix $f'
    $isccArgs += "/DSign"
    $isccArgs += "/Szenvixsign=$command"
}
& $iscc @isccArgs "$root\zenvix.iss"
if ($LASTEXITCODE -ne 0) { throw "Inno Setup failed." }

if ($signing) {
    "== 4. Verify"
    Assert-Signed $setup
}

"== Done"
"  installer: $setup"
"  SHA256   : $((Get-FileHash $setup -Algorithm SHA256).Hash)"
if ($signing -and -not $TestPfx) {
    "  Next: push the installer to main (creates the GitHub Release), then submit it to Microsoft (SIGNING.md, step 5)."
}
