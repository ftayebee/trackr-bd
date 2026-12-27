import type { ActionFunctionArgs } from "react-router";
import { authenticate } from "../shopify.server";
import { handleOrder } from "../services/orders.server";
import { webhookDeps } from "../services/webhook-deps.server";

// orders/create, orders/paid, orders/fulfilled and orders/partially_fulfilled.
export const action = async ({ request }: ActionFunctionArgs) => {
  const { shop, topic, payload, admin } = await authenticate.webhook(request);

  // No Admin API client means the app is no longer installed on this shop.
  if (!admin) return new Response();

  const status = await handleOrder(webhookDeps(admin), shop, topic, payload);
  return new Response(null, { status });
};
