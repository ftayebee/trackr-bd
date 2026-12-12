import type { SimpleIcon } from 'simple-icons'
import { siGoogleanalytics, siGoogleads, siMeta, siPinterest, siShopify, siSnapchat, siTiktok, siWoocommerce, siWordpress } from 'simple-icons'

// Product names stay as they are in every language. An entry with labelKey has no product name and is translated.
// LinkedIn, Microsoft Ads and Klaviyo have no icon in simple-icons, so they render as text only.
export interface IntegrationItem { name?: string, labelKey?: string, icon?: SimpleIcon }

export const INTEGRATIONS: IntegrationItem[] = [
  { name: 'GA4', icon: siGoogleanalytics },
  { name: 'Meta Conversions API', icon: siMeta },
  { name: 'Google Ads', icon: siGoogleads },
  { name: 'TikTok Events', icon: siTiktok },
  { name: 'LinkedIn' },
  { name: 'Snapchat', icon: siSnapchat },
  { name: 'Pinterest', icon: siPinterest },
  { name: 'Microsoft Ads' },
  { name: 'Klaviyo' },
]

export const PLATFORMS: IntegrationItem[] = [
  { name: 'Shopify', icon: siShopify },
  { name: 'WooCommerce', icon: siWoocommerce },
  { name: 'WordPress', icon: siWordpress },
  { labelKey: 'integrations.customSites' },
]
