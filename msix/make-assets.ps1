# Creates the Store tile images in msix\Assets from the Zenvix icon. Run again if the logo changes.
# -Source can be a larger PNG (1024px or more gives the sharpest result).
param([string]$Source)

$ErrorActionPreference = "Stop"
Add-Type -AssemblyName System.Drawing, PresentationCore
$root = Split-Path $PSScriptRoot -Parent
$out = Join-Path $PSScriptRoot "Assets"
New-Item -ItemType Directory -Force $out | Out-Null

if ($Source) { $logo = [Drawing.Image]::FromFile((Resolve-Path $Source).Path) }
else {
    $stream = [IO.File]::OpenRead("$root\src\Zenvix.UI\Assets\Icons\zenvix.ico")
    $decoder = [Windows.Media.Imaging.BitmapDecoder]::Create($stream, "None", "OnLoad")
    $frame = $decoder.Frames | Sort-Object PixelWidth | Select-Object -Last 1
    $encoder = New-Object Windows.Media.Imaging.PngBitmapEncoder
    $encoder.Frames.Add([Windows.Media.Imaging.BitmapFrame]::Create($frame))
    $memory = New-Object IO.MemoryStream
    $encoder.Save($memory)
    $stream.Close()
    $logo = [Drawing.Image]::FromStream($memory)
}

# name, width, height, share of the shorter side the logo fills
function Save-Tile([string]$name, [int]$w, [int]$h, [double]$fill) {
    $bitmap = New-Object Drawing.Bitmap $w, $h, ([Drawing.Imaging.PixelFormat]::Format32bppArgb)
    $g = [Drawing.Graphics]::FromImage($bitmap)
    $g.InterpolationMode = "HighQualityBicubic"
    $g.PixelOffsetMode = "HighQuality"
    $g.SmoothingMode = "HighQuality"
    $side = [int][Math]::Round([Math]::Min($w, $h) * $fill)
    $g.DrawImage($logo, [int](($w - $side) / 2), [int](($h - $side) / 2), $side, $side)
    $g.Dispose()
    $bitmap.Save((Join-Path $out $name), [Drawing.Imaging.ImageFormat]::Png)
    $bitmap.Dispose()
}

foreach ($scale in 100, 125, 150, 200, 400) {
    $f = $scale / 100
    Save-Tile "Square44x44Logo.scale-$scale.png" ([int](44 * $f)) ([int](44 * $f)) 0.82
    Save-Tile "StoreLogo.scale-$scale.png" ([int](50 * $f)) ([int](50 * $f)) 0.9
}
foreach ($scale in 100, 125, 150, 200) {
    $f = $scale / 100
    Save-Tile "Square150x150Logo.scale-$scale.png" ([int](150 * $f)) ([int](150 * $f)) 0.6
    Save-Tile "Wide310x150Logo.scale-$scale.png" ([int](310 * $f)) ([int](150 * $f)) 0.6
    Save-Tile "SmallTile.scale-$scale.png" ([int](71 * $f)) ([int](71 * $f)) 0.7
}
Save-Tile "LargeTile.scale-100.png" 310 310 0.6
foreach ($size in 16, 24, 32, 48, 256) {
    Save-Tile "Square44x44Logo.targetsize-$size.png" $size $size 1.0
    Save-Tile "Square44x44Logo.targetsize-${size}_altform-unplated.png" $size $size 1.0
}

# Store listing image (uploaded in Partner Center, not part of the package)
New-Item -ItemType Directory -Force "$PSScriptRoot\store" | Out-Null
$listing = Join-Path $PSScriptRoot "store"
$previous = $out; $out = $listing
Save-Tile "store-logo-300x300.png" 300 300 0.8
$out = $previous
$logo.Dispose()
"Assets written to $out"
