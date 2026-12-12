export type Tone = 'ok' | 'warn' | 'bad'

export interface DnsScenario {
  id: 'wrong-target' | 'proxied' | 'caa' | 'propagation' | 'blocked-name'
  label: string
  resolvers: { name: 'Cloudflare' | 'Google'; ip: string; sees: string; tone: Tone }[]
  check: { label: string; tone: Tone; detail: string; fix: string }
}

const CF = { name: 'Cloudflare', ip: '1.1.1.1' } as const
const GOOGLE = { name: 'Google', ip: '8.8.8.8' } as const
const OLD = 'CNAME → usw.stape.io'
const OURS = 'CNAME → eu.trk.example.com'
const EDGE = 'A → 104.21.48.17, 172.67.190.4'

// Hosts are reserved example domains, except usw.stape.io: the deliberate "old target" of a migration.
export const DNS_SCENARIOS: DnsScenario[] = [
  {
    id: 'wrong-target',
    label: 'Wrong target',
    resolvers: [
      { ...CF, sees: OLD, tone: 'bad' },
      { ...GOOGLE, sees: OLD, tone: 'bad' },
    ],
    check: {
      label: 'CNAME target',
      tone: 'bad',
      detail: 'Cloudflare sees usw.stape.io, expected eu.trk.example.com.',
      fix: 'Already changed it? This is a cached answer; it expires in 212 s.',
    },
  },
  {
    id: 'proxied',
    label: 'Proxied',
    resolvers: [
      { ...CF, sees: EDGE, tone: 'warn' },
      { ...GOOGLE, sees: EDGE, tone: 'warn' },
    ],
    check: {
      label: 'Proxy',
      tone: 'warn',
      detail: 'Google sees Cloudflare edge IPs instead of a CNAME (orange cloud).',
      fix: 'Set the record to "DNS only" so traffic and the certificate reach us.',
    },
  },
  {
    id: 'caa',
    label: 'CAA',
    resolvers: [
      { ...CF, sees: OURS, tone: 'ok' },
      { ...GOOGLE, sees: OURS, tone: 'ok' },
    ],
    check: {
      label: 'CAA',
      tone: 'bad',
      detail: 'example.com  CAA  0 issue "digicert.com"',
      fix: 'Add  0 issue "letsencrypt.org"  next to it.',
    },
  },
  {
    id: 'propagation',
    label: 'Propagation',
    resolvers: [
      { ...CF, sees: OURS, tone: 'ok' },
      { ...GOOGLE, sees: OLD, tone: 'warn' },
    ],
    check: {
      label: 'Propagation',
      tone: 'warn',
      detail: 'Cloudflare sees the new target; Google still returns the old one.',
      fix: 'Nothing to change. Wait; we re-check every minute.',
    },
  },
  {
    id: 'blocked-name',
    label: 'Blocked name',
    resolvers: [
      { ...CF, sees: OURS, tone: 'ok' },
      { ...GOOGLE, sees: OURS, tone: 'ok' },
    ],
    check: {
      label: 'Hostname',
      tone: 'warn',
      detail: 'tracking.example.com resolves correctly, but names like "tracking" are commonly blocked by filter lists.',
      fix: 'Pick a neutral name such as  data.example.com  instead.',
    },
  },
]
