export type SourceKey = 'itp' | 'easyprivacy' | 'thirdPartyJs'

// Cited sources. The label shown for each is per language (sources.<key> in the locale messages).
export const SOURCES: Record<SourceKey, { url: string }> = {
  itp: { url: 'https://webkit.org/blog/8613/intelligent-tracking-prevention-2-1/' },
  easyprivacy: { url: 'https://easylist.to/' },
  thirdPartyJs: { url: 'https://web.dev/articles/optimizing-content-efficiency-loading-third-party-javascript' },
}

/** The cap Safari puts on cookies set by JavaScript (ITP 2.1, source `itp`). */
export const ITP_SCRIPT_COOKIE_DAYS = 7
