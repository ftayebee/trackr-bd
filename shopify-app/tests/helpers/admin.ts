import type { AdminLike } from "../../app/services/admin-queries.server";

export interface FakeAdmin extends AdminLike {
  calls: Array<{ query: string; variables?: Record<string, any> }>;
  /** The settings JSON last written to the app's metafield. */
  config: () => any;
}

/** Shopify's Admin API, as far as the settings pages use it. */
export function fakeAdmin(opt: { country?: string; userErrors?: unknown[]; installation?: string | null } = {}): FakeAdmin {
  const calls: FakeAdmin["calls"] = [];
  return {
    calls,
    config: () => {
      const sets = calls.filter((c) => c.query.includes("metafieldsSet"));
      return sets.length ? JSON.parse(sets[sets.length - 1].variables!.metafields[0].value) : undefined;
    },
    graphql: async (query, options) => {
      calls.push({ query, variables: options?.variables });
      let data: unknown = {};
      if (query.includes("currentAppInstallation")) {
        const id = opt.installation === undefined ? "gid://shopify/AppInstallation/1" : opt.installation;
        data = { currentAppInstallation: id ? { id } : null };
      } else if (query.includes("metafieldsSet")) {
        data = { metafieldsSet: { userErrors: opt.userErrors ?? [] } };
      } else if (query.includes("billingAddress")) {
        data = { shop: { billingAddress: { countryCodeV2: opt.country ?? "BD" } } };
      }
      return { json: async () => ({ data }) };
    },
  };
}
