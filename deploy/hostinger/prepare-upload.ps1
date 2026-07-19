param(
    [string]$OutputPath = (Join-Path (Get-Location) 'release\hostinger')
)

$projectRoot = Resolve-Path (Join-Path $PSScriptRoot '..\..')
$publicSource = Join-Path $projectRoot 'public'
$privateOutput = Join-Path $OutputPath 'app-root'
$publicOutput = Join-Path $OutputPath 'public_html'

if (Test-Path $OutputPath) {
    Remove-Item -LiteralPath $OutputPath -Recurse -Force
}
New-Item -ItemType Directory -Path $privateOutput, $publicOutput -Force | Out-Null

# These files must sit next to public_html on Hostinger, never inside it.
$privateItems = @('app', 'bin', 'database', 'storage', 'vendor', '.env', 'composer.json', 'composer.lock')
foreach ($item in $privateItems) {
    $source = Join-Path $projectRoot $item
    if (-not (Test-Path $source)) {
        if ($item -eq '.env') { throw 'Missing .env. Copy .env.example to .env and fill in production values first.' }
        throw "Missing required deployment item: $item"
    }
    Copy-Item -LiteralPath $source -Destination $privateOutput -Recurse -Force
}

Copy-Item -Path (Join-Path $publicSource '*') -Destination $publicOutput -Recurse -Force
Write-Host "Hostinger upload folders created in: $OutputPath"
