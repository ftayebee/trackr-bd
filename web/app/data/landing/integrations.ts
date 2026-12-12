import type { SimpleIcon } from 'simple-icons'
import { siGoogleanalytics, siGoogleads, siMeta, siPinterest, siShopify, siSnapchat, siTiktok, siWoocommerce, siWordpress } from 'simple-icons'

// LinkedIn, Microsoft Ads and Klaviyo have no icon in simple-icons, so they render as text only.
export const INTEGRATIONS: { name: string, icon?: SimpleIcon }[] = [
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

export const PLATFORMS: { name: string, icon?: SimpleIcon }[] = [
  { name: 'Shopify', icon: siShopify },
  { name: 'WooCommerce', icon: siWoocommerce },
  { name: 'WordPress', icon: siWordpress },
  { name: 'Custom sites' },
]
