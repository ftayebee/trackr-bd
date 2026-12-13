#!/usr/bin/env bash
# Smoke test of the built plugin zip in a real WordPress + WooCommerce (Docker).
#
#   bash scripts/build-wp-plugin.sh && bash wordpress-plugin/tests/smoke.sh
#
# 1. Without WooCommerce: activates cleanly, no PHP notices from the plugin, GTM snippet on the home page.
# 2. With WooCommerce: a product page has view_item with an event_id.
# 3. Timing "at checkout": a COD checkout through the Store API sends one POST /trackr/wp, purchase_<order id>.
# 4. Timing "confirmed": a COD checkout sends nothing; On hold -> Processing sends one purchase; Completed sends no more.
# 5. With the site language set to bn_BD, the plugin's strings come out in Bangla.
# Set KEEP=1 to leave the containers running afterwards.
set -euo pipefail
# Git Bash on Windows would rewrite container paths like /tmp/... into Windows paths.
export MSYS_NO_PATHCONV=1

cd "$(dirname "$0")"
DC="docker compose -f docker-compose.yml"
BASE="http://127.0.0.1:8089"
FAILS=0

pass() { echo "  ok   $*"; }
fail() { echo "  FAIL $*"; FAILS=$((FAILS + 1)); }
# Checks pipe into grep without -q: -q stops at the first match, and the writer's SIGPIPE fails the pipeline.
check() { if eval "$2"; then pass "$1"; else fail "$1"; fi; }

wp() { $DC exec -T -u www-data -e WP_CLI_CACHE_DIR=/tmp/wpcli wp php -d memory_limit=512M /tmp/wp-cli.phar "$@"; }
catches() { $DC exec -T catcher sh -c 'cat /tmp/catch.log 2>/dev/null || true'; }
clear_catches() { $DC exec -T catcher sh -c ': > /tmp/catch.log'; }
debug_log() { $DC exec -T wp sh -c 'cat /var/www/html/wp-content/debug.log 2>/dev/null || true'; }
count_posts() { catches | grep -c '"path":"\\/trackr\\/wp"' || true; }

teardown() { if [ "${KEEP:-}" != "1" ]; then $DC down -v --remove-orphans >/dev/null 2>&1 || true; fi; }
trap teardown EXIT

# A COD checkout through the WooCommerce Store API, the way the block checkout does it. Prints the order ID.
checkout() {
	local headers token nonce
	headers=$(curl -s -D - -o /dev/null "$BASE/?rest_route=/wc/store/v1/cart")
	token=$(printf '%s' "$headers" | tr -d '\r' | awk -F': ' 'tolower($1)=="cart-token"{print $2}')
	nonce=$(printf '%s' "$headers" | tr -d '\r' | awk -F': ' 'tolower($1)=="nonce"{print $2}')
	curl -s -o /dev/null -H "Cart-Token: $token" -H "Nonce: $nonce" -H 'Content-Type: application/json' \
		-d "{\"id\":$PRODUCT,\"quantity\":1}" "$BASE/?rest_route=/wc/store/v1/cart/add-item"
	curl -s -H "Cart-Token: $token" -H "Nonce: $nonce" -H 'Content-Type: application/json' \
		-d '{"billing_address":{"first_name":"Rahim","last_name":"Uddin","address_1":"House 1, Road 2","city":"Dhaka","postcode":"1207","country":"BD","state":"BD-13","email":"rahim@example.com","phone":"01712-345678"},"shipping_address":{"first_name":"Rahim","last_name":"Uddin","address_1":"House 1, Road 2","city":"Dhaka","postcode":"1207","country":"BD","state":"BD-13"},"payment_method":"cod"}' \
		"$BASE/?rest_route=/wc/store/v1/checkout" | php_json order_id
}
php_json() { python -I -c "import json,sys; print(json.load(sys.stdin).get('$1',''))"; }

echo "Starting WordPress (Docker)..."
$DC down -v --remove-orphans >/dev/null 2>&1 || true
$DC up -d --quiet-pull >/dev/null
for _ in $(seq 1 60); do curl -s -o /dev/null "$BASE/wp-admin/install.php" && break; sleep 2; done
$DC exec -T wp php -r "copy('https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar', '/tmp/wp-cli.phar');"
wp core install --url="$BASE" --title=Smoke --admin_user=admin --admin_password=smoke-only-not-secret --admin_email=admin@example.com --skip-email >/dev/null

echo "1. Without WooCommerce"
wp plugin install /dist/trackr-bd.zip --activate >/dev/null
wp option update trackr_bd_web_container_id GTM-SMOKE01 >/dev/null
wp option update trackr_bd_web_container_url https://data.smoke.example.com >/dev/null
HOME_HTML=$(curl -s "$BASE/")
check "home page has the GTM snippet for GTM-SMOKE01" '[[ "$HOME_HTML" == *GTM-SMOKE01* ]]'
check "GTM loads from the server URL" '[[ "$HOME_HTML" == *data.smoke.example.com* ]]'
check "no PHP notices from the plugin" '! debug_log | grep -i "trackr-bd" >/dev/null'

echo "2. With WooCommerce"
wp plugin install woocommerce --activate >/dev/null 2>&1
wp option update woocommerce_default_country BD:BD-13 >/dev/null
wp option update woocommerce_currency BDT >/dev/null
wp wc payment_gateway update cod --enabled=true --user=admin >/dev/null
PRODUCT=$(wp wc product create --name="Smoke Book" --regular_price=500 --user=admin --porcelain)
PRODUCT_HTML=$(curl -s "$BASE/?post_type=product&p=$PRODUCT")
check "product page pushes view_item" '[[ "$PRODUCT_HTML" == *view_item* ]]'
# Activation turns ecommerce events and order webhooks on, as the guide promises: nothing is switched on by hand.
BAKED_ID='view_item_[a-f0-9]{16}'
check "view_item gets its event_id in the browser" '[[ $PRODUCT_HTML == *getRandomValues* && $PRODUCT_HTML == *\"view_item_\"* ]]'
check "no event_id is baked into the cacheable page" '! [[ $PRODUCT_HTML =~ $BAKED_ID ]]'

echo "3. Purchase at checkout"
# The catcher stands in for the server container; the processing/completed webhooks are optional extras, on to test send-once.
wp option update trackr_bd_webhooks_container_url http://catcher:8080 >/dev/null
wp option update trackr_bd_webhooks_processing yes >/dev/null
wp option update trackr_bd_webhooks_completed yes >/dev/null
clear_catches
ORDER1=$(checkout)
check "checkout created an order ($ORDER1)" '[[ "$ORDER1" =~ ^[0-9]+$ ]]'
check "exactly one POST to /trackr/wp" '[ "$(count_posts)" = 1 ]'
check "it is purchase with event_id purchase_$ORDER1" 'catches | grep "\"event\":\"purchase\",\"event_id\":\"purchase_$ORDER1\"" >/dev/null'
check "the phone is sent as 8801712345678" 'catches | grep "\"billing_phone\":\"8801712345678\"" >/dev/null'

echo "4. Purchase when the order is confirmed"
wp option update trackr_bd_purchase_timing confirmed >/dev/null
clear_catches
ORDER2=$(checkout)
check "checkout created an order ($ORDER2)" '[[ "$ORDER2" =~ ^[0-9]+$ ]]'
check "no POST at checkout (COD's automatic Processing does not count)" '[ "$(count_posts)" = 0 ]'
wp wc shop_order update "$ORDER2" --status=on-hold --user=admin >/dev/null
wp wc shop_order update "$ORDER2" --status=processing --user=admin >/dev/null
check "Processing after On hold sends one POST" '[ "$(count_posts)" = 1 ]'
check "it is purchase_$ORDER2" 'catches | grep "\"event\":\"purchase\",\"event_id\":\"purchase_$ORDER2\"" >/dev/null'
wp wc shop_order update "$ORDER2" --status=completed --user=admin >/dev/null
check "Completed sends no second purchase" '[ "$(count_posts)" = 1 ]'
check "still no PHP notices from the plugin" '! debug_log | grep -i "trackr-bd" >/dev/null'

echo "5. Bangla"
# The site language only switches once the Bangla core language pack is installed, as on a real site.
wp language core install bn_BD --activate >/dev/null 2>&1
BN_LABEL=$(wp eval 'echo __( "Connect with Trackr BD", "trackr-bd" );')
check "the plugin's strings load in Bangla" '[ "$BN_LABEL" = "Trackr BD-র সাথে কানেক্ট করুন" ]'

if [ "$FAILS" -gt 0 ]; then
	echo "smoke: $FAILS check(s) failed"
	debug_log | grep -i "trackr" | tail -20 || true
	exit 1
fi
echo "smoke: OK"
