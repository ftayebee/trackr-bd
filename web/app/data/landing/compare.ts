import { COMPETITOR_LIMITS, limitPolicySentence } from '~/data/landing/limits'

function overLimit(name: string): string {
  const entry = COMPETITOR_LIMITS.find(c => c.name === name)
  if (!entry) throw new Error(`No limit behaviour for ${name}`)
  return `${entry.behaviour}.`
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
      cells: ['Pro, price at launch', '$20/mo ($17 billed yearly)', '750k: €25/mo (€22 billed yearly)', '৳1,200/mo (~$10)'],
    },
    {
      label: 'Over the limit',
      cells: [limitPolicySentence(), overLimit('Stape'), overLimit('TAGGRS'), overLimit('PixelFly')],
    },
    {
      label: 'DNS diagnostics per resolver',
      cells: ['Yes', 'Not shown publicly', 'Not shown publicly', 'Not shown publicly'],
    },
  ],
  sources: COMPETITORS.map((name) => {
    const entry = COMPETITOR_LIMITS.find(c => c.name === name)
    if (!entry) throw new Error(`No source for ${name}`)
    return { name, url: entry.source }
  }),
}
