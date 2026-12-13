/** A GTM web container id, e.g. GTM-ABC1234 (not a GA4 G- id or a server container config). */
export function isGtmWebId(id: string): boolean {
  return /^GTM-[A-Z0-9]{4,10}$/.test(id)
}

/**
 * Google's standard GTM install snippet, but loading gtm.js and ns.html from the customer's
 * own server URL, so the web container is served first-party through their Trackr container.
 */
export function gtmSnippet(serverUrl: string, gtmId: string): { head: string, body: string } {
  if (!isGtmWebId(gtmId)) throw new Error(`Not a GTM web container id: ${gtmId}`)
  const base = serverUrl.replace(/\/+$/, '')
  const head = `<!-- Google Tag Manager (served by Trackr BD) -->
<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
'${base}/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
})(window,document,'script','dataLayer','${gtmId}');</script>
<!-- End Google Tag Manager -->`
  const body = `<!-- Google Tag Manager (noscript) -->
<noscript><iframe src="${base}/ns.html?id=${gtmId}"
height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
<!-- End Google Tag Manager (noscript) -->`
  return { head, body }
}
