import type { Translate } from '~/data/landing/translate'

// Mirrors the regions in api/database/seeders/CatalogSeeder.php. Keep the two in step.
// Region names are per language (regions.<code> in the locale messages). The locations are where each region is
// planned to run; every region is served from one data centre today, so the site does not show them.
export const REGIONS = [
  { code: 'global', location: 'Worldwide' },
  { code: 'eu', location: 'Falkenstein, DE' },
  { code: 'usw', location: 'Hillsboro, OR' },
  { code: 'use', location: 'Ashburn, VA' },
] as const

export type RegionCode = (typeof REGIONS)[number]['code']

/** The region to pick from Bangladesh and the rest of Asia (the app's region picker says the same). */
export const RECOMMENDED_REGION: RegionCode = 'global'

export function regionName(t: Translate, code: RegionCode): string {
  return t(`regions.${code}`)
}

/** A region as the site names it: its name only, until the region has hosting of its own at its location. */
export function regionLabel(t: Translate, r: { code: RegionCode }): string {
  return regionName(t, r.code)
}
