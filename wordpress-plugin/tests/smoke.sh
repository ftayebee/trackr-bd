#!/usr/bin/env bash
# Smoke test of the built plugin zip in a real WordPress + WooCommerce (Docker).
#
#   bash scripts/build-wp-plugin.sh && bash wordpress-plugin/tests/smoke.sh
#
# 1. Without WooCommerce: activates cleanly, no PHP notices from the plugin, GTM snippet on the home page, no customer
#    data or webhooks on.
# 1b. Contact Form 7: a sent form answers with a lead; a validation error or failed email does not.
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

check "no customer data, order webhooks or shop events are on without a shop" '[ "$(wp option list --search="trackr_bd_*" --field=option_name | grep -cE "user_data|webhooks|ecommerce")" = 0 ]'
wp option update trackr_bd_gtm_serving_path /abc123 >/dev/null
HOME_HTML=$(curl -s "$BASE/")
check "with a Tag serving path GTM loads from it, without gtm.js" '[[ "$HOME_HTML" == *"data.smoke.example.com/abc123/"* && "$HOME_HTML" != *"gtm.js?id="* ]]'
wp option delete trackr_bd_gtm_serving_path >/dev/null

echo "1b. Contact Form 7 leads, without WooCommerce"
wp plugin install contact-form-7 --activate >/dev/null 2>&1
# No mail server here: pretend the email was accepted, or refused when the message says so.
$DC exec -T wp sh -c 'mkdir -p wp-content/mu-plugins && cat > wp-content/mu-plugins/mail.php' <<'PHP'
<?php
// The server container as the plugin's own check sees it: it serves the container at its serving path only.
add_filter( 'pre_http_request', function ( $r, $a, $url ) {
	if ( 0 !== strpos( $url, 'https://data.smoke.example.com/' ) ) { return $r; }
	$ok = 'https://data.smoke.example.com/abc123/' === $url;
	return array( 'response' => array( 'code' => $ok ? 200 : 400, 'message' => '' ), 'body' => $ok ? 'GTM-SMOKE01' : '', 'headers' => array(), 'cookies' => array() );
}, 10, 3 );
add_filter( 'pre_wp_mail', function ( $r, $a ) { return false === strpos( $a['message'], 'BOUNCE' ); }, 10, 2 );
PHP
wp option update trackr_bd_phone_country US >/dev/null
wp option update trackr_bd_data_layer_event_names '{"generate_lead":"Lead"}' --format=json >/dev/null
FORM=$(wp eval '$f = WPCF7_ContactForm::get_template( array( "title" => "Ask a Question" ) ); $f->set_properties( array( "form" => "[text* your-name][email* your-email][tel your-phone][textarea your-message][submit]" ) ); $f->save(); echo $f->id();')
submit_form() { curl -s -F "_wpcf7=$FORM" -F "_wpcf7_unit_tag=wpcf7-f$FORM-o1" -F your-name=Ann -F "your-email=$1" --form-string 'your-phone=(212) 555-0123' -F "your-message=$2" "$BASE/?rest_route=/contact-form-7/v1/contact-forms/$FORM/feedback"; }
SENT=$(submit_form ann@example.com Hello)
check "a sent form answers with a lead" '[[ $SENT == *mail_sent* && $SENT == *\"event_id\":\"generate_lead_* && $SENT == *\"form_name\":\"Ask\ a\ Question\"* ]]'
check "the lead has no customer data by default" '[[ $SENT != *user_data* ]]'
wp option update trackr_bd_data_layer_user_data yes >/dev/null
SENT=$(submit_form ann@example.com Hello)
check "with user data on, the lead has the email and the US phone" '[[ $SENT == *\"email\":\"ann@example.com\"* && $SENT == *\"phone\":\"12125550123\"* ]]'
INVALID=$(submit_form not-an-email Hello)
check "a validation error is not a lead" '[[ $INVALID == *validation_failed* && $INVALID != *trackr_bd* ]]'
wp option update trackr_bd_data_layer_lead_forms '[999999]' --format=json >/dev/null
OTHER=$(submit_form ann@example.com Hello)
check "a form that is not chosen is not a lead" '[[ $OTHER == *mail_sent* && $OTHER == *\"skip\":true* && $OTHER != *event_id* ]]'
wp option delete trackr_bd_data_layer_lead_forms >/dev/null
BOUNCED=$(submit_form ann@example.com BOUNCE)
check "a failed email is not a lead" '[[ $BOUNCED == *mail_failed* && $BOUNCED != *trackr_bd* ]]'
HOME_HTML=$(curl -s "$BASE/")
check "the listener is loaded with the changed event name" '[[ $HOME_HTML == *contact-form-7.js* && $HOME_HTML == *varTrackrBdLead*\"Lead\"* ]]'
check "no PHP notices from the plugin with Contact Form 7" '! debug_log | grep -i "trackr-bd" >/dev/null'
wp option delete trackr_bd_phone_country >/dev/null
wp option delete trackr_bd_data_layer_event_names >/dev/null

echo "2. With WooCommerce"
# A new install on a shop: no version recorded, and WooCommerce active before the plugin.
wp plugin deactivate trackr-bd >/dev/null
wp option delete trackr_bd_version trackr_bd_data_layer_user_data >/dev/null
wp plugin install woocommerce --activate >/dev/null 2>&1
wp option update woocommerce_default_country BD:BD-13 >/dev/null
# Twice: right after WooCommerce is installed, WP-CLI's first activation of any plugin ends silently, doing nothing.
wp plugin activate trackr-bd >/dev/null
wp plugin activate trackr-bd >/dev/null 2>&1
check "the plugin is active on the shop" '[ "$(wp plugin get trackr-bd --field=status)" = active ]'
wp option update woocommerce_currency BDT >/dev/null
wp wc payment_gateway update cod --enabled=true --user=admin >/dev/null
PRODUCT=$(wp wc product create --name="Smoke Book" --regular_price=500 --user=admin --porcelain)
PRODUCT_HTML=$(curl -s "$BASE/?post_type=product&p=$PRODUCT")
check "product page pushes view_item" '[[ "$PRODUCT_HTML" == *view_item* ]]'
# Activation on a shop turns ecommerce events and order webhooks on, as the guide promises: nothing is switched on by hand.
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
