# Recreates the local ACME test CA (Pebble) and its DNS helper, then saves Pebble's
# current root for curl and the API. Pebble makes a new root on every start, so this
# also resets the gateway's certificates when the API command exists.
#   powershell -ExecutionPolicy Bypass -File scripts\pebble-up.ps1
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$version = '2.10.3'
$network = 'trackr'

docker network inspect $network *> $null
if ($LASTEXITCODE -ne 0) { docker network create $network | Out-Null }

# The Docker host as seen from containers: Pebble must reach the gateway on it.
$hostIp = (docker exec trackr-redis getent hosts host.docker.internal) -split '\s+' | Select-Object -First 1
if (-not $hostIp) { throw 'Could not resolve host.docker.internal (is trackr-redis running?)' }
Write-Host "Docker host IP: $hostIp"

docker rm -f trackr-pebble trackr-challtestsrv *> $null

# DNS for Pebble: every name answers with the Docker host, so validation reaches the gateway.
docker run -d --name trackr-challtestsrv --network $network --restart unless-stopped `
  ghcr.io/letsencrypt/pebble-challtestsrv:$version `
  -defaultIPv4 $hostIp -defaultIPv6= -dnsserver=:8053 -management=:8055 `
  -http01= -https01= -tlsalpn01= -doh= | Out-Null

docker run -d --name trackr-pebble --network $network --restart unless-stopped `
  -e PEBBLE_VA_NOSLEEP=1 `
  -p 127.0.0.1:14000:14000 -p 127.0.0.1:15000:15000 `
  -v "$root\scripts\pebble:/config:ro" `
  ghcr.io/letsencrypt/pebble:$version `
  -config /config/pebble-config.json -dnsserver trackr-challtestsrv:8053 | Out-Null

$ca = "$root\gateway\testdata\pebble.minica.pem"
for ($i = 0; $i -lt 30; $i++) {
  curl.exe -s --ssl-no-revoke --cacert $ca https://localhost:14000/dir -o NUL
  if ($LASTEXITCODE -eq 0) { break }
  Start-Sleep -Seconds 1
}
if ($LASTEXITCODE -ne 0) { throw 'Pebble did not come up on https://localhost:14000/dir' }

$out = "$root\api\storage\pebble-root.pem"
$rootPem = curl.exe -s --ssl-no-revoke --cacert $ca https://localhost:15000/roots/0
$interPem = curl.exe -s --ssl-no-revoke --cacert $ca https://localhost:15000/intermediates/0
Set-Content -Path $out -Value (($rootPem + $interPem) -join "`n") -Encoding ascii
Write-Host "Pebble is up. Root + intermediate saved to $out"

$artisan = "$root\api\artisan"
& C:\xampp\php\php.exe $artisan list --raw 2>$null | Select-String -Quiet '^certificates:reset' | ForEach-Object {
  if ($_) { & C:\xampp\php\php.exe $artisan certificates:reset }
}
