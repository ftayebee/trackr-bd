import { numericId } from "../../shared/items";
import { emptyOrder, type AddressLike, type OrderLike } from "../../shared/order";

/** The part of Shopify's Admin API client these queries use. */
export interface AdminLike {
  graphql: (
    query: string,
    options?: { variables?: Record<string, unknown> },
  ) => Promise<{ json: () => Promise<any> }>;
}

async function run(admin: AdminLike, query: string, variables?: Record<string, unknown>): Promise<any | null> {
  try {
    const response = await admin.graphql(query, variables ? { variables } : undefined);
    const json = await response.json();
    return json?.data ?? null;
  } catch {
    return null;
  }
}

function text(v: unknown): string {
  return typeof v === "string" ? v.trim() : "";
}

/**
 * Whether the order is its customer's first. A guest is new. Undefined when Shopify can't say, so the webhook
 * leaves new_customer out instead of guessing.
 */
export async function isNewCustomer(admin: AdminLike, o: OrderLike): Promise<boolean | undefined> {
  if (!o.customer?.id) return true;

  const data = await run(
    admin,
    `#graphql
      query TrackrCustomerOrders($id: ID!) {
        customer(id: $id) {
          numberOfOrders
        }
      }`,
    { id: `gid://shopify/Customer/${o.customer.id}` },
  );

  const count = Number(data?.customer?.numberOfOrders);
  if (!data?.customer || !isFinite(count)) return undefined;
  return count <= 1;
}

function address(a: any): AddressLike | undefined {
  if (!a || typeof a !== "object") return undefined;
  return {
    first_name: text(a.firstName),
    last_name: text(a.lastName),
    company: text(a.company),
    address1: text(a.address1),
    address2: text(a.address2),
    city: text(a.city),
    province_code: text(a.provinceCode),
    zip: text(a.zip),
    country_code: text(a.countryCodeV2).toUpperCase(),
    phone: text(a.phone),
  };
}

/** Read an order's shopper for a refund webhook. Null when Shopify doesn't return the order. */
export async function fetchOrder(admin: AdminLike, orderId: string): Promise<OrderLike | null> {
  const id = numericId(orderId);
  if (id === "") return null;

  const data = await run(
    admin,
    `#graphql
      query TrackrOrder($id: ID!) {
        order(id: $id) {
          id
          currencyCode
          presentmentCurrencyCode
          email
          phone
          createdAt
          processedAt
          cancelledAt
          sourceName
          clientIp
          statusPageUrl
          customAttributes {
            key
            value
          }
          customer {
            id
            firstName
            lastName
            defaultEmailAddress {
              emailAddress
            }
            defaultPhoneNumber {
              phoneNumber
            }
          }
          billingAddress {
            firstName
            lastName
            company
            address1
            address2
            city
            provinceCode
            zip
            countryCodeV2
            phone
          }
          shippingAddress {
            firstName
            lastName
            company
            address1
            address2
            city
            provinceCode
            zip
            countryCodeV2
            phone
          }
        }
      }`,
    { id: `gid://shopify/Order/${id}` },
  );

  const o = data?.order;
  if (!o) return null;

  const order = emptyOrder(id, text(o.presentmentCurrencyCode) || text(o.currencyCode));
  order.email = text(o.email);
  order.phone = text(o.phone);
  if (o.customer && numericId(o.customer.id) !== "") {
    order.customer = {
      id: numericId(o.customer.id),
      email: text(o.customer.defaultEmailAddress?.emailAddress),
      first_name: text(o.customer.firstName),
      last_name: text(o.customer.lastName),
      phone: text(o.customer.defaultPhoneNumber?.phoneNumber),
    };
  }
  order.billing = address(o.billingAddress);
  order.shipping_address = address(o.shippingAddress);
  for (const attribute of Array.isArray(o.customAttributes) ? o.customAttributes : []) {
    const key = text(attribute?.key);
    if (key !== "" && typeof attribute?.value === "string") order.attributes[key] = attribute.value;
  }
  order.ip = text(o.clientIp);
  const origin = /^(https:\/\/[^/?#\s]+)/.exec(text(o.statusPageUrl));
  order.storefront_origin = origin ? origin[1] : "";
  order.source_name = text(o.sourceName);
  order.processed_at = text(o.processedAt);
  order.created_ms = Date.parse(text(o.createdAt)) || Date.parse(order.processed_at) || 0;
  order.cancelled = text(o.cancelledAt) !== "";
  return order;
}

/** The shop's country, for phone numbers typed without a country code. '' when it can't be read. */
export async function fetchShopCountry(admin: AdminLike): Promise<string> {
  const data = await run(
    admin,
    `#graphql
      query TrackrShopCountry {
        shop {
          billingAddress {
            countryCodeV2
          }
        }
      }`,
  );
  const country = text(data?.shop?.billingAddress?.countryCodeV2).toUpperCase();
  return /^[A-Z]{2}$/.test(country) ? country : "";
}
