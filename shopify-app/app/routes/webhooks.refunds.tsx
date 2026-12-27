import type { ActionFunctionArgs } from "react-router";
import { authenticate } from "../shopify.server";
import { handleRefund } from "../services/orders.server";
import { webhookDeps } from "../services/webhook-deps.server";

// refunds/create.
export const action = async ({ request }: ActionFunctionArgs) => {
  const { shop, payload, admin } = await authenticate.webhook(request);

  if (!admin) return new Response();

  const status = await handleRefund(webhookDeps(admin), shop, payload);
  return new Response(null, { status });
};
