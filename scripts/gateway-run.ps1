# Runs the Go gateway with settings from gateway/.env (git-ignored; copy gateway/.env.example).
#   powershell -ExecutionPolicy Bypass -File scripts\gateway-run.ps1
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$envFile = Join-Path $root 'gateway\.env'
if (Test-Path $envFile) {
  foreach ($line in Get-Content $envFile) {
    if ($line -match '^\s*([A-Z0-9_]+)\s*=\s*(.*)\s*$') {
      $value = $Matches[2]
      if ($Matches[1] -eq 'GW_ACME_CA_FILE' -and $value -and -not [IO.Path]::IsPathRooted($value)) {
        $value = Join-Path $root $value
      }
      [Environment]::SetEnvironmentVariable($Matches[1], $value, 'Process')
    }
  }
}
Set-Location (Join-Path $root 'gateway')
& 'C:\Program Files\Go\bin\go.exe' run ./cmd/gateway
exit $LASTEXITCODE
