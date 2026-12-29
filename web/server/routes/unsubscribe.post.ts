// Mail apps' own "Unsubscribe" button (RFC 8058 one-click) POSTs to the address in the List-Unsubscribe header,
// which is the /unsubscribe page. This passes that POST on to the API and answers its status with no body.
// The page itself (GET) is app/pages/unsubscribe.vue.
export default defineEventHandler(async (event) => {
  const token = getQuery(event).t
  if (typeof token !== 'string' || token === '') {
    setResponseStatus(event, 404)
    return ''
  }

  const origin = useRuntimeConfig(event).apiOrigin as string
  try {
    const response = await $fetch.raw(`${origin}/api/v1/unsubscribe`, {
      method: 'POST',
      query: { t: token },
      headers: { accept: 'application/json' },
      ignoreResponseError: true,
    })
    setResponseStatus(event, response.status)
  } catch {
    setResponseStatus(event, 502)
  }
  return ''
})
