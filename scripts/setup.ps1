# Railway Guard - one-time setup on a new Windows machine.
# Downloads portable PHP, creates the Python environment and fetches the two models.
# Safe to run again: every step is skipped when its result already exists.
#
#   powershell -ExecutionPolicy Bypass -File scripts\setup.ps1

$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12

$Root = Split-Path -Parent $PSScriptRoot
Set-Location $Root

$PhpZip = 'php-8.4.27-1-nts-Win32-vs17-x64.zip'
$PhpSha256 = 'dbae154a0a89791f36c3d48e68bae797878333e7d6cb5721e74617de59b63ab7'
$PhpUrls = @(
    "https://windows.php.net/downloads/releases/$PhpZip",
    "https://windows.php.net/downloads/releases/archives/$PhpZip"
)
$YoloUrl = 'https://github.com/ultralytics/assets/releases/download/v8.3.0/yolo11s.pt'
$RailRepo = 'https://huggingface.co/BhavanaMalla/Mask2Former_Finetuning_cityscapes_swin_railSem19_50epchs_1ptch_1024/resolve/main'

function Get-File($Url, $Destination) {
    Write-Host "  downloading $Url"
    Invoke-WebRequest -Uri $Url -OutFile $Destination -UseBasicParsing -UserAgent 'Mozilla/5.0'
}

Write-Host '[1/3] PHP 8.4 (portable)'
if (Test-Path 'runtime\php\php.exe') {
    Write-Host '  already installed'
} else {
    New-Item -ItemType Directory -Force 'runtime' | Out-Null
    $zip = Join-Path $Root 'runtime\php.zip'
    $done = $false
    foreach ($url in $PhpUrls) {
        try { Get-File $url $zip; $done = $true; break } catch { Write-Host "  not available at $url" }
    }
    if (-not $done) { throw 'Could not download PHP. Get the x64 Non Thread Safe zip from https://windows.php.net/download and unpack it into runtime\php' }
    $hash = (Get-FileHash $zip -Algorithm SHA256).Hash.ToLower()
    if ($hash -ne $PhpSha256) { Remove-Item $zip; throw "PHP download checksum mismatch ($hash)" }
    Expand-Archive -Path $zip -DestinationPath 'runtime\php' -Force
    Remove-Item $zip
    Write-Host '  installed and verified'
}

Write-Host '[2/3] Python environment'
if (-not (Get-Command python -ErrorAction SilentlyContinue)) { throw 'Python 3.10 or newer is required: https://www.python.org/downloads/' }
if (-not (Test-Path '.venv\Scripts\python.exe')) {
    python -m venv --system-site-packages .venv
    if ($LASTEXITCODE -ne 0) { throw 'Could not create the Python environment' }
}
& '.venv\Scripts\python.exe' -m pip install --disable-pip-version-check -q -r 'ai_service\requirements.txt'
if ($LASTEXITCODE -ne 0) { throw 'pip install failed' }
Write-Host '  packages installed'

Write-Host '[3/3] Models'
New-Item -ItemType Directory -Force 'ai_service\models\rail-seg' | Out-Null
if (-not (Test-Path 'ai_service\models\yolo11s.pt')) { Get-File $YoloUrl (Join-Path $Root 'ai_service\models\yolo11s.pt') }
foreach ($name in @('config.json', 'preprocessor_config.json', 'model.safetensors')) {
    $target = Join-Path $Root "ai_service\models\rail-seg\$name"
    if (-not (Test-Path $target)) { Get-File "$RailRepo/$name" $target }
}
Write-Host '  models ready'

Write-Host ''
Write-Host 'Setup complete. Start the system with start.bat'
