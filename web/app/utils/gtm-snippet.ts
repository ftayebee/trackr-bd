/** A GTM web container id, e.g. GTM-ABC1234 (not a GA4 G- id or a server container config). */
export function isGtmWebId(id: string): boolean {
  return /^GTM-[A-Z0-9]{4,10}$/.test(id)
}

/**
 * Clean the server container's "Tag serving path" (web container client). A full URL pasted from GTM's own install
 * code is cut down to its path. Returns '/abc123', '' for none, or null when it isn't a path.
 */
export function parseServingPath(value: string, serverUrl = ''): string | null {
  let path = value.trim()
  const base = serverUrl.replace(/\/+$/, '')
  if (base && path.startsWith(`${base}/`)) path = path.slice(base.length)
  else path = path.replace(/^https?:\/\/[^/]+/i, '')
  path = path.replace(/[?#].*$/, '').replace(/^\/+|\/+$/g, '')
  if (path === '' || path === 'gtm.js') return ''
  return /^[\w~-][\w.~-]*(\/[\w~-][\w.~-]*)*$/.test(path) ? `/${path}` : null
}

/**
 * Google's standard GTM install snippet, but loading gtm.js and ns.html from the customer's
 * own server URL, so the web container is served first-party through their Trackr container.
 * With a Tag serving path the server container serves its one web container at <server URL><path>/, without gtm.js or
 * an id, and may answer /gtm.js with HTTP 400.
 */
export function gtmSnippet(serverUrl: string, gtmId: string, servingPath = ''): { head: string, body: string } {
  if (!isGtmWebId(gtmId)) throw new Error(`Not a GTM web container id: ${gtmId}`)
  const path = parseServingPath(servingPath)
  if (path === null) throw new Error(`Not a Tag serving path: ${servingPath}`)
  const base = serverUrl.replace(/\/+$/, '')
  const src = path ? `'${base}${path}/'+dl` : `'${base}/gtm.js?id='+i+dl`
  const head = `<!-- Google Tag Manager (served by Trackr BD) -->
<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
j=d.createElement(s),dl=l!='dataLayer'?'${path ? '?' : '&'}l='+l:'';j.async=true;j.src=
${src};f.parentNode.insertBefore(j,f);
})(window,document,'script','dataLayer','${gtmId}');</script>
<!-- End Google Tag Manager -->`
  const body = `<!-- Google Tag Manager (noscript) -->
<noscript><iframe src="${base}/ns.html?id=${gtmId}"
height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
<!-- End Google Tag Manager (noscript) -->`
  return { head, body }
}
