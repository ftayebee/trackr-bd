// Checks in a real browser what the page source can't show: which GTM URL is requested and how often, what reaches the
// dataLayer, and that the browser and server copies of a lead share an event ID.
//
//   KEEP=1 bash wordpress-plugin/tests/smoke.sh && node wordpress-plugin/tests/browser.mjs
//
// Needs the smoke test's WordPress still running, and Playwright (web/node_modules, or PLAYWRIGHT_DIR);
// PLAYWRIGHT_CHANNEL=chrome uses the installed Chrome. The server container
// and GTM are stand-ins answered here: no request leaves the machine.
import { execFileSync } from 'node:child_process'
import { createRequire } from 'node:module'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const here = dirname(fileURLToPath(import.meta.url))
const require = createRequire(process.env.PLAYWRIGHT_DIR ? join(process.env.PLAYWRIGHT_DIR, 'x.js') : join(here, '..', '..', 'web', 'x.js'))
const { chromium } = require('playwright')

const BASE = 'http://127.0.0.1:8089'
const SERVER = 'https://data.smoke.example.com'
const ID = 'GTM-SMOKE01'
const opts = { servingPath: '/abc123/' }
let fails = 0 // ONLY=shop runs section 3 alone
const check = (name, ok, got) => { console.log(`  ${ok ? 'ok  ' : 'FAIL'} ${name}${ok ? '' : `\n       got ${JSON.stringify(got)}`}`); if (!ok) fails++ }
const same = (name, got, want) => check(name, JSON.stringify(got) === JSON.stringify(want), got)

const wp = (...args) => execFileSync('docker', ['compose', '-f', join(here, 'docker-compose.yml'), 'exec', '-T', '-u', 'www-data', 'wp', 'php', '-d', 'memory_limit=512M', '/tmp/wp-cli.phar', ...args], { encoding: 'utf-8', stdio: ['ignore', 'pipe', 'ignore'] }).trim()
const set = (name, value) => wp('option', 'update', `trackr_bd_${name}`, typeof value === 'string' ? value : JSON.stringify(value), ...(typeof value === 'string' ? [] : ['--format=json']))

// GTM's part in the test: its tags fire on "Lead". One is the Meta pixel, one the GA4 tag that feeds the server
// container; both take their event ID from the dataLayer.
const GTM = `(function(){window.google_tag_manager={'${ID}':{}};var send=function(e){if(e&&e.event==='Lead'){
  fetch('https://pixel.test/tr?eid='+e.event_id,{mode:'no-cors'});fetch('${SERVER}/g/collect?ep.event_id='+e.event_id,{mode:'no-cors'});}};
  var push=dataLayer.push;dataLayer.push=function(){var r=push.apply(dataLayer,arguments);[].forEach.call(arguments,send);return r;};
  /*LISTENER*/})();`

const browser = await chromium.launch({ channel: process.env.PLAYWRIGHT_CHANNEL })

/** Open a page of the test site. `servingPath`: the only path the stand-in server container serves GTM at. */
async function open(path, { servingPath = '/gtm.js', listener = '', actions = async () => {} } = {}) {
  const context = await browser.newContext()
  const page = await context.newPage()
  const loaders = [], hits = [], navigations = []
  page.on('framenavigated', f => { if (f === page.mainFrame()) navigations.push(f.url()) })
  await context.route(u => u.origin !== BASE, (route) => {
    const url = new URL(route.request().url())
    if (url.pathname === '/tr' || url.pathname === '/g/collect') { hits.push(url); return route.fulfill({ status: 204 }) }
    if (url.origin === SERVER || url.hostname === 'www.googletagmanager.com') {
      if (route.request().resourceType() !== 'script') return route.fulfill({ status: 200, body: '' })
      const ok = url.origin !== SERVER || url.pathname === servingPath
      loaders.push(`${ok ? 200 : 400} ${url.origin}${url.pathname}${url.search}`)
      return ok ? route.fulfill({ contentType: 'text/javascript', body: GTM.replace('/*LISTENER*/', listener) }) : route.fulfill({ status: 400 })
    }
    return route.abort()
  })
  await page.goto(BASE + path)
  await page.waitForTimeout(600)
  navigations.length = 0 // from here on: what the actions cause
  await actions(page)
  const layer = await page.evaluate(() => JSON.parse(JSON.stringify(window.dataLayer || [])))
  await context.close()
  return { loaders, hits, navigations, layer, events: layer.map(e => e.event).filter(e => e && !e.startsWith('gtm.')) }
}

if (process.env.ONLY !== 'shop') {
console.log('1. The GTM loader')
set('web_container_id', ID); set('web_container_url', SERVER)
set('gtm_serving_path', '')
same('no serving path: /gtm.js once', (await open('/')).loaders, [`200 ${SERVER}/gtm.js?id=${ID}`])
same('a container with a serving path refuses /gtm.js', (await open('/', { servingPath: '/abc123/' })).loaders, [`400 ${SERVER}/gtm.js?id=${ID}`])
set('gtm_serving_path', '/abc123')
same('with the path set: that path once, no gtm.js', (await open('/', { servingPath: '/abc123/' })).loaders, [`200 ${SERVER}/abc123/`])

set('placement', 'gtm_consent')
const waits = await open('/', { servingPath: '/abc123/' })
same('consent mode: nothing before consent', waits.loaders, [])
const granted = await open('/', { servingPath: '/abc123/', actions: async (p) => { await p.evaluate(() => { (function () { dataLayer.push(arguments) })('consent', 'update', { ad_storage: 'granted' }) }); await p.waitForTimeout(400) } })
same('consent mode: the path once after consent', granted.loaders, [`200 ${SERVER}/abc123/`])
set('placement', 'code')

wp('plugin', 'install', 'duracelltomi-google-tag-manager', '--activate')
wp('eval', `$o = (array) get_option( 'gtm4wp-options' ); $o['gtm-code'] = '${ID}'; $o['gtm-containers'] = array( array( 'id' => '${ID}' ) ); $o['gtm-code-placement'] = 0; update_option( 'gtm4wp-options', $o );`)
const both = await open('/', { servingPath: '/abc123/' })
check(`next to GTM4WP with the same container: loaded once (${both.loaders[0]})`, both.loaders.length === 1, both.loaders)
wp('plugin', 'deactivate', 'duracelltomi-google-tag-manager')

console.log('1b. The settings page')
const admin = await (await browser.newContext()).newPage()
await admin.goto(`${BASE}/wp-login.php`)
await admin.fill('#user_login', 'admin'); await admin.fill('#user_pass', 'smoke-only-not-secret') // set by smoke.sh for this throwaway site
await admin.click('#wp-submit'); await admin.waitForLoadState('load')
const save = async (path) => {
  await admin.goto(`${BASE}/wp-admin/options-general.php?page=trackr-bd-admin-settings`)
  await admin.fill('#trackr_bd_gtm_serving_path', path); await admin.click('#trackr-bd-btn-submit')
  await admin.waitForURL(/settings-updated/); await admin.waitForLoadState('load')
  return { notice: (await admin.locator('.notice, .error, .updated').allInnerTexts()).join(' '), value: await admin.inputValue('#trackr_bd_gtm_serving_path') }
}
const refused = await save('')
check('saving without the path says GTM does not load', /HTTP 400/.test(refused.notice), refused)
const good = await save(`${SERVER}/abc123/`)
check('a pasted URL is cut to its path, and there is no warning', good.value === '/abc123' && !/HTTP|not with the container/.test(good.notice), good)
const bad = await save("/a';alert(1)")
check('an unusable path is refused and the saved one kept', bad.value === '/abc123' && /Tag serving path:/.test(bad.notice) /* the smoke test leaves the site in Bangla */, bad)

console.log('2. Contact Form 7')
set('data_layer_leads', 'yes'); set('data_layer_user_data', 'yes'); set('phone_country', 'US'); set('data_layer_lead_forms', [])
set('data_layer_event_names', { generate_lead: 'Lead' })
const form = wp('post', 'list', '--post_type=wpcf7_contact_form', '--title=Ask a Question', '--field=ID').split('\n')[0]
const formPage = '/?page_id=' + wp('post', 'create', '--post_type=page', '--post_status=publish', '--post_title=Ask', `--post_content=[contact-form-7 id="${form}"]`, '--porcelain')
const submit = (email, times = 1) => async (p) => {
  for (let i = 0; i < times; i++) {
    await p.fill('[name=your-name]', 'Ann'); await p.fill('[name=your-email]', email); await p.fill('[name=your-phone]', '(212) 555-0123'); await p.fill('[name=your-message]', 'Hi')
    await p.click('.wpcf7-submit')
    await p.waitForFunction(() => /^(sent|invalid|failed)$/.test(document.querySelector('.wpcf7 form').dataset.status || '')); await p.waitForTimeout(400)
    if (i + 1 < times) await p.reload()
  }
}
const leads = r => r.layer.filter(e => e.event === 'Lead')
// The browser checks an email field itself; "a@b" passes there and fails in Contact Form 7.
const invalid = await open(formPage, { ...opts, actions: submit('a@b') })
same('a validation error: no lead, no hits', [leads(invalid).length, invalid.hits.length], [0, 0])
const sent = await open(formPage, { ...opts, actions: submit('ann@example.com') })
same('a sent form: one lead with the form name and US phone', leads(sent).map(l => [l.form_name, l.user_data]), [['Ask a Question', { email: 'ann@example.com', phone: '12125550123' }]])
const eids = sent.hits.map(u => u.searchParams.get('eid') || u.searchParams.get('ep.event_id'))
check(`browser and server copies share one event ID (${eids[0]})`, eids.length === 2 && eids[0] === eids[1] && eids[0] === leads(sent)[0]?.event_id, eids)
const dup = await open(formPage, { ...opts, actions: submit('ann@example.com'), listener: 'document.addEventListener("wpcf7mailsent",function(){dataLayer.push({event:"Lead"})});' })
same('GTM also listens and pushes the same event: still one lead', leads(dup).length, 1)
set('data_layer_lead_forms', [999999])
same('a form that is not chosen: no lead', leads(await open(formPage, { ...opts, actions: submit('ann@example.com') })).length, 0)
set('data_layer_lead_forms', [])
}

console.log('3. WooCommerce events')
set('web_container_id', ID); set('web_container_url', SERVER); set('gtm_serving_path', '/abc123')
wp('option', 'update', 'woocommerce_coming_soon', 'no')
const ids = JSON.parse(wp('eval', `
  if ( ! ( $id = wc_get_product_id_by_sku( 'TILE' ) ) ) {
    $a = new WC_Product_Attribute(); $a->set_name( 'Size' ); $a->set_options( array( 'S', 'L' ) ); $a->set_visible( true ); $a->set_variation( true );
    $p = new WC_Product_Variable(); $p->set_name( 'Tile' ); $p->set_sku( 'TILE' ); $p->set_attributes( array( $a ) ); $id = $p->save();
    foreach ( array( 'S' => 10, 'L' => 20 ) as $s => $price ) { $v = new WC_Product_Variation(); $v->set_parent_id( $id ); $v->set_attributes( array( 'size' => $s ) ); $v->set_sku( 'TILE-' . $s ); $v->set_regular_price( $price ); $v->save(); }
    WC_Product_Variable::sync( $id );
    $t = wp_insert_term( 'Tiles', 'product_cat' ); wp_set_object_terms( $id, (int) $t['term_id'], 'product_cat' );
    $s = new WC_Product_Simple(); $s->set_name( 'Grout' ); $s->set_sku( 'GROUT' ); $s->set_regular_price( 5 ); $s->set_category_ids( array( (int) $t['term_id'] ) ); $s->save();
  }
  $p = wc_get_product( $id );
  echo wp_json_encode( array( 'parent' => $id, 'variations' => $p->get_children(), 'simple' => wc_get_product_id_by_sku( 'GROUT' ), 'cat' => get_term_by( 'name', 'Tiles', 'product_cat' )->term_id, 'cart' => wc_get_cart_url(), 'checkout' => wc_get_checkout_url() ) );`))
const local = u => u.replace(BASE, '')
const itemIds = (r, event) => r.layer.filter(e => e.event === event).map(e => e.ecommerce.items[0].item_id)
const pick = async (p) => { for (const size of ['S', 'L']) { await p.selectOption('.variations select', size); await p.waitForTimeout(500) } }

async function shop(label, name) {
  const variable = await open(`/?post_type=product&p=${ids.parent}`, { ...opts, actions: pick })
  same(`${label}: view_item for the product and each variation, with their IDs`, itemIds(variable, name('view_item')), [ids.parent, ...ids.variations].map(String))
  same(`${label}: picking variations adds no page view, reload or second GTM load`, [variable.navigations.length, variable.loaders.length, variable.layer.filter(e => /page_?view/i.test(e.event || '')).length, variable.layer.filter(e => e.event === 'gtm.js').length], [0, 1, 0, 1])
  same(`${label}: nothing but view_item is pushed`, [...new Set(variable.events)], [name('view_item')])

  const seen = []
  await open(`/?post_type=product&p=${ids.simple}`, { ...opts, actions: async (p) => {
    await p.click('.single_add_to_cart_button'); await p.waitForLoadState('load'); await p.waitForTimeout(800)
    const read = async () => seen.push(...await p.evaluate(() => (window.dataLayer || []).filter(e => e.event && !e.event.startsWith('gtm.')).map(e => [e.event, e.ecommerce?.items?.[0]?.item_id])))
    await read()
    await p.goto(BASE + local(ids.cart)); await p.waitForTimeout(1200); await read()
    await p.goto(BASE + local(ids.checkout)); await p.waitForTimeout(1200); await read()
  } })
  const names = seen.map(s => s[0])
  same(`${label}: add_to_cart, view_cart and begin_checkout under their names`, ['add_to_cart', 'view_cart', 'begin_checkout'].map(e => names.filter(n => n === name(e)).length), [1, 1, 1])
  check(`${label}: the simple product has its own ID`, seen.filter(s => s[1]).every(s => s[1] === String(ids.simple)), seen)
  const list = await open(`/?product_cat=tiles`, opts)
  same(`${label}: a category page pushes view_item_list`, list.events, [name('view_item_list')])
}
set('data_layer_ecommerce', 'yes'); set('data_layer_event_names', {}); set('data_layer_custom_event_name', '')
await shop('GA4 names', e => e)
set('data_layer_custom_event_name', 'yes')
await shop('_trackr suffix', e => `${e}_trackr`)
const own = { view_item: 'ViewContent', add_to_cart: 'AddToCart', begin_checkout: 'InitiateCheckout' }
set('data_layer_event_names', own)
await shop('own names + suffix', e => own[e] || `${e}_trackr`)
set('data_layer_custom_event_name', ''); set('data_layer_event_names', {}); set('gtm_serving_path', '')

await browser.close()
console.log(fails ? `browser: ${fails} check(s) failed` : 'browser: OK')
process.exit(fails ? 1 : 0)
