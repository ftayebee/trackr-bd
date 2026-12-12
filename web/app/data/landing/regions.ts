// Mirrors the regions in api/database/seeders/CatalogSeeder.php. Keep the two in step.
export const REGIONS = [
  { code: 'eu', name: 'Europe', location: 'Falkenstein, DE' },
  { code: 'usw', name: 'US West', location: 'Hillsboro, OR' },
  { code: 'use', name: 'US East', location: 'Ashburn, VA' },
] as const

export function regionLabel(r: { name: string, location: string }): string {
  return `${r.name} (${r.location})`
}
