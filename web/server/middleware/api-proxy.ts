// Forwards /api, /auth and /sanctum to the Laravel control plane so the browser only
// ever talks to this origin (first-party Sanctum cookies, no CORS).
// Not a routeRules proxy: h3 drops the Accept header there, and it follows redirects
// server-side, which swallows Laravel's Set-Cookie.
const PREFIXES = ['/api/', '/auth/', '/sanctum/']

export default defineEventHandler((event) => {
  const path = event.path
  if (!PREFIXES.some(p => path.startsWith(p))) return

  const origin = useRuntimeConfig(event).apiOrigin as string
  return proxyRequest(event, origin + path, {
    headers: {
      accept: getRequestHeader(event, 'accept') ?? 'application/json',
      'x-forwarded-host': getRequestHost(event),
      'x-forwarded-proto': getRequestProtocol(event),
    },
    fetchOptions: { redirect: 'manual' },
  })
})
