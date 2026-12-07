# Usa Node >= 20 del sistema o el runtime local de Codex.
$ErrorActionPreference = 'Stop'
$playwrightNode = (Get-Command node -ErrorAction SilentlyContinue).Source
if ($playwrightNode) {
    $playwrightNodeMajor = [int]((& $playwrightNode --version).TrimStart('v').Split('.')[0])
}
if (-not $playwrightNode -or $playwrightNodeMajor -lt 20) {
    $playwrightNode = Join-Path $env:USERPROFILE '.cache\codex-runtimes\codex-primary-runtime\dependencies\node\bin\node.exe'
    if (-not (Test-Path -LiteralPath $playwrightNode)) {
        throw 'Playwright requereix Node.js >= 20. Instal·la una versió LTS actual.'
    }
}
& $playwrightNode (Join-Path $PSScriptRoot 'node_modules\@playwright\test\cli.js') @args
exit $LASTEXITCODE
