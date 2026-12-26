import type { DocGroup } from '~/data/docs/steps'
import { parseDocBody } from '~/utils/doc-body'

const GROUPS: readonly DocGroup[] = ['start', 'connect', 'live']

/** The steps under their menu headings, in guide order. A group with no steps is left out. */
export function groupSteps<S extends { group: DocGroup }>(steps: readonly S[]): { group: DocGroup, steps: S[] }[] {
  return GROUPS.map(group => ({ group, steps: steps.filter(s => s.group === group) })).filter(g => g.steps.length)
}

/**
 * The steps whose text has every word of the query, whatever the case. `titles` holds the text to search for each
 * step key: its title and summary in the page's language. Normalised, as Bangla letters can be encoded in two ways.
 */
export function filterSteps<S extends { key: string }>(steps: readonly S[], titles: Record<string, string>, query: string): S[] {
  const fold = (s: string) => s.normalize('NFC').toLowerCase()
  const words = fold(query).split(/\s+/).filter(Boolean)
  return steps.filter((s) => {
    const text = fold(titles[s.key] ?? '')
    return words.every(w => text.includes(w))
  })
}

export interface DocHeading { id: string, text: string, level: 2 | 3 }

/**
 * The section headings of a step body (see doc-body.ts, whose only heading is "## "). DocsBody puts these ids on its
 * headings. They count position, not text, so a link to a section works in both languages.
 */
export function headingsOf(body: string): DocHeading[] {
  return parseDocBody(body).flatMap(b => b.type === 'h' ? [b.text.map(s => s.text).join('')] : [])
    .map((text, i) => ({ id: `section-${i + 1}`, text, level: 2 }))
}

/** "26 December 2026" in the page's language. Fixed to UTC and Latin digits, so the server and the browser agree. */
export function formatDocDate(iso: string, locale: string): string {
  return new Intl.DateTimeFormat(locale === 'bn' ? 'bn-BD-u-nu-latn' : 'en-GB', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' })
    .format(new Date(iso))
}
