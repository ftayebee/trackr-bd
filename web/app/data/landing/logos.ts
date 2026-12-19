import type { SimpleIcon } from 'simple-icons'
import {
  siGoogleads, siGoogleanalytics, siGooglebigquery, siGoogletagmanager, siHotjar, siHubspot, siMailchimp, siMeta,
  siMixpanel, siPinterest, siReddit, siShopify, siSnapchat, siSquarespace, siTiktok, siWebflow, siWix, siWoocommerce,
  siWordpress, siX,
} from 'simple-icons'

/** A logo in the homepage marquee: a simple-icons mark beside the product name, or the name alone (no CC0 icon). */
export interface MarqueeLogo { name: string, icon?: SimpleIcon }

/** Where server-side GTM sends data: the ad and analytics tools. Names stay as they are in every language. */
export const DESTINATION_LOGOS: MarqueeLogo[] = [
  { name: 'Google Tag Manager', icon: siGoogletagmanager },
  { name: 'Google Analytics 4', icon: siGoogleanalytics },
  { name: 'Google Ads', icon: siGoogleads },
  { name: 'Meta', icon: siMeta },
  { name: 'TikTok', icon: siTiktok },
  { name: 'Snapchat', icon: siSnapchat },
  { name: 'Pinterest', icon: siPinterest },
  { name: 'X', icon: siX },
  { name: 'Reddit', icon: siReddit },
  { name: 'LinkedIn' },
  { name: 'Microsoft Ads' },
  { name: 'BigQuery', icon: siGooglebigquery },
]

/** Where the tracking starts: site platforms, and tools tags commonly feed. */
export const PLATFORM_LOGOS: MarqueeLogo[] = [
  { name: 'WordPress', icon: siWordpress },
  { name: 'WooCommerce', icon: siWoocommerce },
  { name: 'Shopify', icon: siShopify },
  { name: 'Webflow', icon: siWebflow },
  { name: 'Wix', icon: siWix },
  { name: 'Squarespace', icon: siSquarespace },
  { name: 'HubSpot', icon: siHubspot },
  { name: 'Mailchimp', icon: siMailchimp },
  { name: 'Klaviyo' },
  { name: 'Mixpanel', icon: siMixpanel },
  { name: 'Hotjar', icon: siHotjar },
]
