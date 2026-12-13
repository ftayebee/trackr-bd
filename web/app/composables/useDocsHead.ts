import notoBengali from '@fontsource-variable/noto-sans-bengali/files/noto-sans-bengali-bengali-wght-normal.woff2?url'

/**
 * Head for a docs page in the current language: lang, canonical, hreflang en/bn/x-default and
 * the social tags. `path` is the English path, e.g. /docs or /docs/connect-domain.
 */
export function useDocsHead(path: string, title: string, description: string) {
  const { locale } = useI18n()
  const site = useSiteConfig()
  const bn = locale.value === 'bn'
  const origin = site.url.replace(/\/$/, '')
  const urls = { en: `${origin}${path}`, bn: `${origin}/bn${path}` }

  useHead({
    htmlAttrs: { lang: locale.value },
    link: [
      { key: 'canonical', rel: 'canonical', href: bn ? urls.bn : urls.en },
      { key: 'hreflang-en', rel: 'alternate', hreflang: 'en', href: urls.en },
      { key: 'hreflang-bn', rel: 'alternate', hreflang: 'bn', href: urls.bn },
      { key: 'hreflang-x-default', rel: 'alternate', hreflang: 'x-default', href: urls.en },
      ...(bn ? [{ rel: 'preload', as: 'font', type: 'font/woff2', href: notoBengali, crossorigin: 'anonymous' as const }] : []),
    ],
  })
  useSeoMeta({
    title,
    description,
    ogTitle: title,
    ogDescription: description,
    ogType: 'article',
    ogUrl: bn ? urls.bn : urls.en,
    ogLocale: bn ? 'bn_BD' : 'en_US',
    ogLocaleAlternate: bn ? 'en_US' : 'bn_BD',
    themeColor: '#f7f9fa',
  })
}
