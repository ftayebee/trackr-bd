export type Tone = 'ok' | 'warn' | 'bad'

export type DnsScenarioId = 'wrong-target' | 'proxied' | 'caa' | 'propagation' | 'blocked-name'

/**
 * One example DNS state. Its wording is per language (dns.scenarios.<id>.label / check / detail / fix in the locale
 * messages); the hosts, records and numbers it quotes are facts, kept here and passed in as params.
 */
export interface DnsScenario {
  id: DnsScenarioId
  host: string
  resolvers: { name: 'Cloudflare' | 'Google'; ip: string; sees: string; tone: Tone }[]
  check: { tone: Tone; params?: Record<string, string | number> }
}

const CF = { name: 'Cloudflare', ip: '1.1.1.1' } as const
const GOOGLE = { name: 'Google', ip: '8.8.8.8' } as const
export const DNS_EXPECTED = 'CNAME → global.trk.example.com'
const OLD = 'CNAME → usw.stape.io'
const OURS = DNS_EXPECTED
const EDGE = 'A → 104.21.48.17, 172.67.190.4'

// Hosts are reserved example domains, except usw.stape.io: the deliberate "old target" of a migration.
export const DNS_SCENARIOS: DnsScenario[] = [
  {
    id: 'wrong-target',
    host: 'data.example.com',
    resolvers: [
      { ...CF, sees: OLD, tone: 'bad' },
      { ...GOOGLE, sees: OLD, tone: 'bad' },
    ],
    check: { tone: 'bad', params: { found: 'usw.stape.io', expected: 'global.trk.example.com', ttl: 212 } },
  },
  {
    id: 'proxied',
    host: 'data.example.com',
    resolvers: [
      { ...CF, sees: EDGE, tone: 'warn' },
      { ...GOOGLE, sees: EDGE, tone: 'warn' },
    ],
    check: { tone: 'warn' },
  },
  {
    id: 'caa',
    host: 'data.example.com',
    resolvers: [
      { ...CF, sees: OURS, tone: 'ok' },
      { ...GOOGLE, sees: OURS, tone: 'ok' },
    ],
    // The detail is the blocking record; the fix is the record to add.
    check: { tone: 'bad', params: { record: 'example.com  CAA  0 issue "digicert.com"', add: '0 issue "letsencrypt.org"' } },
  },
  {
    id: 'propagation',
    host: 'data.example.com',
    resolvers: [
      { ...CF, sees: OURS, tone: 'ok' },
      { ...GOOGLE, sees: OLD, tone: 'warn' },
    ],
    check: { tone: 'warn' },
  },
  {
    id: 'blocked-name',
    host: 'tracking.example.com',
    resolvers: [
      { ...CF, sees: OURS, tone: 'ok' },
      { ...GOOGLE, sees: OURS, tone: 'ok' },
    ],
    check: { tone: 'warn', params: { host: 'tracking.example.com', word: 'tracking', suggested: 'data.example.com' } },
  },
]
