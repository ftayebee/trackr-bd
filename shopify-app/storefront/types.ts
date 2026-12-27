// What the theme app embed (extensions/trackr-theme/blocks/trackr.liquid) prints into the page for the scripts.
import type { PublicConfig } from "../shared/settings";

/** A product variant. `price` is in the currency's smallest unit (cents, poisha), as Liquid gives it. */
export interface VariantData {
  id: number;
  sku: string | null;
  title: string;
  price: number;
  image?: string;
}

export interface ProductData {
  id: number;
  title: string;
  vendor: string;
  type: string;
  handle: string;
  image?: string;
  /** The variant the page opened on. */
  selected: number;
  variants: VariantData[];
}

export interface CollectionProduct {
  id: number;
  title: string;
  vendor: string;
  type: string;
  handle: string;
  image?: string;
  variant: VariantData;
}

export interface CollectionData {
  id: number | null;
  title: string;
  products: CollectionProduct[];
}

/** A cart line, as `{{ cart | json }}` and /cart.js write it. `final_price` is for one unit, in cents. */
export interface CartLine {
  variant_id: number;
  product_id: number;
  sku: string | null;
  product_title: string;
  variant_title: string | null;
  vendor: string;
  product_type: string;
  quantity: number;
  final_price: number;
  image?: string | null;
}

export interface CartData {
  token: string | null;
  currency: string;
  total_price: number;
  item_count: number;
  items: CartLine[];
}

export interface CustomerData {
  id: number;
  email: string | null;
  first_name: string | null;
  last_name: string | null;
  phone: string | null;
  address?: {
    first_name: string | null;
    last_name: string | null;
    address1: string | null;
    address2: string | null;
    city: string | null;
    province_code: string | null;
    zip: string | null;
    country_code: string | null;
    phone: string | null;
  };
}

export interface PageData {
  template: string;
  root: string;
  currency: string;
  loggedIn: boolean;
  customer?: CustomerData;
  product?: ProductData;
  collection?: CollectionData;
  cart: CartData;
}

export interface TrackrGlobal {
  config: PublicConfig;
  page: PageData;
  /** Set by the events script so it runs once. */
  started?: boolean;
}

declare global {
  interface Window {
    __trackr?: TrackrGlobal;
    dataLayer: unknown[];
  }
}
