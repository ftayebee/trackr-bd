import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'
import { ENTERPRISE, PLANS, bdtPer1k } from '~/data/landing/plans'
import { flatten, LOCALES, MESSAGES } from '../messages'

const seeder = readFileSync(join(dirname(fileURLToPath(import.meta.url)), '..', '..', '..', 'api', 'database', 'seeders', 'CatalogSeeder.php'), 'utf-8')

/** The seeder's prices for a plan code, in cents: 'prices' => ['month' => 2000, 'year' => 20000]. */
function seededCents(code: string): { month: number, year: number } | null {
  const line = seeder.split('\n').findIndex(l => l.includes(`'code' => '${code}'`))
  const block = seeder.split('\n').slice(line, line + 5).join('\n')
  const m = block.match(/'prices' => \['month' => (\d+), 'year' => (\d+)\]/)
  return m ? { month: Number(m[1]), year: Number(m[2]) } : null
}

/** The seeder's taka prices for a plan code, in poisha: 'price_bdt_month' => 99_900, 'price_bdt_year' => 999_000. */
function seededBdt(code: string): { month: number, year: number } | null {
  const line = seeder.split('\n').findIndex(l => l.includes(`'code' => '${code}'`))
  const block = seeder.split('\n').slice(line, line + 5).join('\n')
  const m = block.match(/'price_bdt_month' => ([\d_]+), 'price_bdt_year' => ([\d_]+)/)
  return m ? { month: Number(m[1]!.replace(/_/g, '')), year: Number(m[2]!.replace(/_/g, '')) } : null
}

describe('homepage prices', () => {
  it('match the catalog seeder', () => {
    for (const p of PLANS) {
      const cents = seededCents(p.code) ?? { month: 0, year: 0 }
      expect(p.usdMonth * 100, `${p.code} month`).toBe(cents.month)
      expect(p.usdYear * 100, `${p.code} year`).toBe(cents.year)
    }
    expect(PLANS.map(p => p.code)).toEqual(['free', 'pro', 'plus', 'business'])
    expect(PLANS.map(p => p.usdMonth)).toEqual([0, 9, 19, 49])
  })

  it('show the catalog seeder\'s taka prices, yearly 10× monthly', () => {
    for (const p of PLANS) {
      const poisha = seededBdt(p.code)
      expect(p.bdtMonth * 100, `${p.code} month`).toBe(poisha?.month ?? 0)
      expect(p.bdtYear * 100, `${p.code} year`).toBe(poisha?.year ?? 0)
      expect(p.bdtYear).toBe(p.bdtMonth * 10)
    }
    expect(PLANS.map(p => p.bdtMonth)).toEqual([0, 999, 1999, 4999])
  })

  it('match the seeder\'s limits: requests, custom domains, log days', () => {
    expect(PLANS.map(p => [p.requests, p.domains, p.logsDays])).toEqual([
      [10_000, 1, null], [300_000, 1, 3], [1_000_000, 3, 7], [5_000_000, 5, 30],
    ])
    for (const p of PLANS) {
      const line = seeder.split('\n').find(l => l.includes(`'code' => '${p.code}'`))!
      expect(line.replace(/(\d)_(?=\d)/g, '$1'), p.code).toContain(`'request_limit' => ${p.requests}, 'domain_limit' => ${p.domains}`)
    }
  })

  it('give taka per 1,000 requests', () => {
    expect(PLANS.map(bdtPer1k)).toEqual([null, '3.33', '2.00', '1.00'])
  })

  it('mark only Plus as most popular, and start Enterprise at ৳14,999 for 10M+', () => {
    expect(PLANS.filter(p => p.featured).map(p => p.code)).toEqual(['plus'])
    expect(ENTERPRISE).toEqual({ fromBdt: 14_999, requests: 10_000_000 })
  })

  it.each(LOCALES)('%s no longer says prices come at launch', (locale) => {
    const flat = flatten(MESSAGES[locale])
    expect(flat.filter(([, v]) => /announced at launch|price at launch/i.test(v)).map(([k]) => k)).toEqual([])
    expect(flat.map(([k]) => k)).not.toContain('plans.pricingAtLaunch')
    expect(flat.map(([k]) => k)).not.toContain('compare.cells.proPriceAtLaunch')
  })
})
