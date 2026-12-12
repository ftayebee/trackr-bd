export type SourceKey = 'itp' | 'easyprivacy' | 'thirdPartyJs'

export const SOURCES: Record<SourceKey, { label: string; url: string }> = {
  itp: {
    label: 'WebKit, Intelligent Tracking Prevention 2.1',
    url: 'https://webkit.org/blog/8613/intelligent-tracking-prevention-2-1/',
  },
  easyprivacy: {
    label: 'EasyPrivacy filter list',
    url: 'https://easylist.to/',
  },
  thirdPartyJs: {
    label: 'web.dev, Loading third-party JavaScript',
    url: 'https://web.dev/articles/optimizing-content-efficiency-loading-third-party-javascript',
  },
}
