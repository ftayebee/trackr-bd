#!/usr/bin/env bash
# Fails if the Trackr BD plugin still talks to, links to or brands Stape, or if any PHP file does not lint.
# The only allowed mentions are the GPL credit lines ("Based on Stape Conversion Tracking by Stape, GPL-2.0+")
# in the main plugin header and readme.txt.
set -u
DIR="$(cd "$(dirname "$0")/../trackr-bd" && pwd)"
PHP="${PHP:-php}"
fail=0

matches=$(grep -rniE 'stape\.io|x-stape|api\.app\.stape|_sbp|stape' "$DIR" \
  --include='*.php' --include='*.js' --include='*.css' --include='*.txt' --include='*.po' --include='*.json' \
  | grep -vE '^[^:]*/(trackr-bd\.php|readme\.txt):[0-9]+:.*Based on Stape Conversion Tracking by Stape' || true)
if [ -n "$matches" ]; then
  echo "Stape references left:"
  echo "$matches" | head -50
  echo "($(echo "$matches" | wc -l) lines)"
  fail=1
fi

while IFS= read -r -d '' f; do
  out=$("$PHP" -l "$f" 2>&1) || { echo "$out"; fail=1; }
done < <(find "$DIR" -name '*.php' -print0)

[ $fail -eq 0 ] && echo "no-stape: OK ($(find "$DIR" -name '*.php' | wc -l) PHP files lint, no Stape references)"
exit $fail
