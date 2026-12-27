import type { ActionFunctionArgs } from "react-router";
import { authenticate } from "../shopify.server";
import { deleteShop } from "../models/settings.server";
import { normalizeTopic } from "../../shared/decide";

// Shopify's three privacy webhooks. The app keeps no customer data (orders pass through to the shop's own
// server container and are not stored), so there is nothing to report or erase for a customer. When a shop's
// data must go, its settings and sent-event keys are deleted.
export const action = async ({ request }: ActionFunctionArgs) => {
  const { shop, topic } = await authenticate.webhook(request);

  if (normalizeTopic(topic) === "shop/redact") {
    await deleteShop(shop);
  }

  return new Response();
};
