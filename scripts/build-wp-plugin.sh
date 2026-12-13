#!/usr/bin/env bash
# Build the Trackr BD WordPress plugin for download.
#
# Writes, from wordpress-plugin/:
#   web/public/downloads/trackr-bd.zip                 the plugin, with trackr-bd/ at the root of the zip
#   web/public/downloads/trackr-webhook-client.tpl     the server container client template
#   api/resources/wp-plugin.json                       the update feed the plugin reads (GET /api/v1/plugin/update)
#
# The version comes from the "Version:" header of trackr-bd.php; the changelog is that version's entry in readme.txt.
# The zip is reproducible: files sorted, timestamps fixed, so rebuilding an unchanged plugin changes nothing in git.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PY="${PYTHON:-python}"
command -v "$PY" >/dev/null 2>&1 || PY=python3

"$PY" -I - "$ROOT" <<'PYEOF'
import json, os, re, sys, zipfile

root = sys.argv[1]
src = os.path.join(root, 'wordpress-plugin', 'trackr-bd')
downloads = os.path.join(root, 'web', 'public', 'downloads')
os.makedirs(downloads, exist_ok=True)

main = open(os.path.join(src, 'trackr-bd.php'), encoding='utf-8').read()
m = re.search(r'^\s*\*\s*Version:\s*(\S+)', main, re.M)
if not m:
    sys.exit('build-wp-plugin: no Version header in trackr-bd.php')
version = m.group(1)

readme = open(os.path.join(src, 'readme.txt'), encoding='utf-8').read()
if not re.search(r'^Stable tag:\s*' + re.escape(version) + r'\s*$', readme, re.M):
    sys.exit(f'build-wp-plugin: readme.txt Stable tag is not {version}')
entry = re.search(r'^= ' + re.escape(version) + r' =\n(.*?)(?=^= |^== |\Z)', readme, re.M | re.S)
if not entry:
    sys.exit(f'build-wp-plugin: readme.txt has no changelog entry for {version}')
changelog = ' '.join(line.lstrip('* ').strip() for line in entry.group(1).strip().splitlines() if line.strip())

zip_path = os.path.join(downloads, 'trackr-bd.zip')
files = []
for dirpath, dirnames, filenames in os.walk(src):
    dirnames.sort()
    for name in sorted(filenames):
        full = os.path.join(dirpath, name)
        files.append((full, 'trackr-bd/' + os.path.relpath(full, src).replace(os.sep, '/')))
with zipfile.ZipFile(zip_path, 'w', zipfile.ZIP_DEFLATED) as z:
    for full, arc in files:
        info = zipfile.ZipInfo(arc, date_time=(2026, 1, 1, 0, 0, 0))
        info.compress_type = zipfile.ZIP_DEFLATED
        info.external_attr = 0o644 << 16
        z.writestr(info, open(full, 'rb').read())

tpl = open(os.path.join(root, 'wordpress-plugin', 'sgtm-templates', 'trackr-webhook-client.tpl'), 'rb').read()
open(os.path.join(downloads, 'trackr-webhook-client.tpl'), 'wb').write(tpl)

feed = {
    'version': version,
    'download_url': 'https://trackr.bd/downloads/trackr-bd.zip',
    'requires': '5.8',
    'tested': '6.7',
    'requires_php': '7.4',
    'changelog': changelog,
}
with open(os.path.join(root, 'api', 'resources', 'wp-plugin.json'), 'w', encoding='utf-8', newline='\n') as f:
    json.dump(feed, f, indent=4, ensure_ascii=False)
    f.write('\n')

print(f'build-wp-plugin: trackr-bd {version}, {len(files)} files -> web/public/downloads/trackr-bd.zip')
PYEOF
