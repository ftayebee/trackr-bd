// Facts the hero shows. Its copy is per language (hero.* in the locale messages); the OG image reads the English
// headline from the same messages, so the two never drift apart.

/** The DNS record the whole product hinges on, shown under the hero. Reserved example hosts only. */
export const HERO_RECORD = {
  host: 'data.example.com',
  type: 'CNAME',
  target: 'global.trk.example.com',
} as const

/** Vendors in the hero scene. Names stay as they are in every language; null is "Any HTTP API" (hero.scene.otherApi, short enough for the scene's right edge). */
export const SCENE_VENDORS: (string | null)[] = ['GA4', 'Meta CAPI', 'TikTok Events', 'Google Ads', null]
