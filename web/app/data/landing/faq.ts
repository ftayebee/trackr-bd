import { limitPolicySentence } from '~/data/landing/limits'
import { REGIONS, regionLabel } from '~/data/landing/regions'

const REGION_LIST = REGIONS.map(regionLabel)
const REGION_SENTENCE = `${REGION_LIST.slice(0, -1).join(', ')} or ${REGION_LIST[REGION_LIST.length - 1]}`

export interface FaqItem { q: string, a: string }

// Plain text only: the same strings feed the accordion and the FAQPage JSON-LD.
export const FAQ: FaqItem[] = [
  {
    q: 'What is server-side GTM, and do I still need my web GTM container?',
    a: 'Server-side GTM runs your tags on a server container on your own subdomain instead of in each visitor\'s browser. Yes, you keep your web container: it sends events to your server container, which forwards them to your vendors. Trackr hosts that server container using Google\'s official gtm-cloud-image.',
  },
  {
    q: 'What counts as a request?',
    a: 'Every hit your website sends to your server container counts as one request: a GA4 event, a Meta event, or a script loaded through your tracking domain. A typical page view sends 2 or more.',
  },
  {
    q: 'What happens when I reach my limit?',
    a: `${limitPolicySentence()} This applies from launch.`,
  },
  {
    q: 'Can I keep Cloudflare\'s orange cloud on my tracking subdomain?',
    a: 'No, the record needs to be set to "DNS only". Trackr\'s DNS check detects Cloudflare proxying and tells you so, because the proxy stops the certificate and traffic from reaching your container. It shows what Cloudflare\'s and Google\'s resolvers each see, so you can confirm the change.',
  },
  {
    q: 'Does it work with Google Consent Mode?',
    a: 'Trackr runs Google\'s standard server container, so Consent Mode works as it does on any GTM server container: you set it up in your GTM web and server containers. Trackr does not add or change consent logic.',
  },
  {
    q: 'How do I move from Stape or another host?',
    a: 'Create a container and paste the same GTM server config, then point your existing tracking subdomain\'s CNAME to Trackr. Your tracking URL does not change, and you can check it in GTM Preview.',
  },
  {
    q: 'Where is my data processed?',
    a: `You pick a region per container: ${REGION_SENTENCE}. Regions are available at launch.`,
  },
  {
    q: 'Why not Cloudflare Zaraz or Meta\'s one-click Conversions API?',
    a: 'Cloudflare\'s docs recommend proxying your site through Cloudflare before you use Zaraz. Trackr hosts a standard Google server-side GTM container on your own subdomain, so it works whatever your site runs on. Instead of a separate one-click integration, your Meta Conversions API tag runs in your GTM server container next to GA4 and your other server-side tags.',
  },
]
