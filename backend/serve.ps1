param(
    [int]$Port = 8000
)

$ErrorActionPreference = 'Stop'

$php = (Get-Command php -ErrorAction Stop).Source
$router = Join-Path $PSScriptRoot 'vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php'
$publicDirectory = Join-Path $PSScriptRoot 'public'
$env:PHP_INI_SCAN_DIR = Join-Path $PSScriptRoot 'php-config'

Push-Location $publicDirectory
try {
    & $php -S "0.0.0.0:$Port" $router
    exit $LASTEXITCODE
}
finally {
    Pop-Location
}
