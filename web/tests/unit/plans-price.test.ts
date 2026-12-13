import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'
import { PLANS, bdtFor } from '~/data/landing/plans'
import { flatten, LOCALES, MESSAGES } from '../messages'

const seeder = readFileSync(join(dirname(fileURLToPath(import.meta.url)), '..', '..', '..', 'api', 'database', 'seeders', 'CatalogSeeder.php'), 'utf-8')

/** The seeder's prices for a plan code, in cents: 'prices' => ['month' => 2000, 'year' => 20000]. */
function seededCents(code: string): { month: number, year: number } | null {
  const line = seeder.split('\n').findIndex(l => l.includes(`'code' => '${code}'`))
  const block = seeder.split('\n').slice(line, line + 4).join('\n')
  const m = block.match(/'prices' => \['month' => (\d+), 'year' => (\d+)\]/)
  return m ? { month: Number(m[1]), year: Number(m[2]) } : null
}

describe('homepage prices', () => {
  it('match the catalog seeder', () => {
    for (const p of PLANS) {
      const cents = seededCents(p.code) ?? { month: 0, year: 0 }
      expect(p.usdMonth * 100, `${p.code} month`).toBe(cents.month)
      expect(p.usdYear * 100, `${p.code} year`).toBe(cents.year)
    }
    expect(PLANS.map(p => p.usdMonth)).toEqual([0, 20, 100])
  })

  it('converts to taka rounded to the nearest 10', () => {
    expect(bdtFor(20, 122)).toBe(2440)
    expect(bdtFor(100, 122)).toBe(12200)
    expect(bdtFor(20, 121.7)).toBe(2430)
    expect(bdtFor(0, 122)).toBe(0)
  })

  it.each(LOCALES)('%s no longer says prices come at launch', (locale) => {
    const flat = flatten(MESSAGES[locale])
    expect(flat.filter(([, v]) => /announced at launch|price at launch/i.test(v)).map(([k]) => k)).toEqual([])
    expect(flat.map(([k]) => k)).not.toContain('plans.pricingAtLaunch')
    expect(flat.map(([k]) => k)).not.toContain('compare.cells.proPriceAtLaunch')
  })
})
