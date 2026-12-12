import { COMPETITOR_LIMITS, LIMIT_POLICY, limitPolicySentence } from '~/data/landing/limits'

function overLimit(name: string): string {
  const entry = COMPETITOR_LIMITS.find(c => c.name === name)
  if (!entry) throw new Error(`No limit behaviour for ${name}`)
  return `${entry.behaviour}.`
}

function source(name: string): string {
  const entry = COMPETITOR_LIMITS.find(c => c.name === name)
  if (!entry) throw new Error(`No source for ${name}`)
  return entry.source
}

const COMPETITORS = ['Stape', 'TAGGRS', 'PixelFly']

export const COMPARE: {
  checkedOn: string
  columns: string[]
  rows: { label: string, cells: [string, string, string, string] }[]
  sources: { name: string, url: string }[]
} = {
  checkedOn: '2026-12-12',
  columns: ['Trackr', ...COMPETITORS],
  rows: [
    { label: 'Real server-side GTM', cells: ['Yes, Google\'s image', 'Yes', 'Yes', 'Yes'] },
    { label: 'Free tier', cells: ['10k requests/mo', '10k requests/mo', '10k requests/mo', '15k events/mo'] },
    {
      label: 'Around 500k/mo',
      cells: ['Pro, price at launch', '$17/mo billed yearly', '750k: €22/mo billed yearly', '৳1,200/mo (about $10)'],
    },
    {
      label: 'Over the limit',
      cells: [`${limitPolicySentence()} (${LIMIT_POLICY.status})`, overLimit('Stape'), overLimit('TAGGRS'), overLimit('PixelFly')],
    },
    {
      label: 'DNS diagnostics per resolver',
      cells: ['Yes', 'Not shown publicly', 'Not shown publicly', 'Not shown publicly'],
    },
  ],
  sources: [
    { name: 'Stape pricing', url: 'https://stape.io/price' },
    { name: 'Stape request limits', url: source('Stape') },
    { name: 'TAGGRS pricing', url: source('TAGGRS') },
    { name: 'PixelFly pricing', url: source('PixelFly') },
  ],
}
