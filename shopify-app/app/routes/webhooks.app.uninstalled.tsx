import type { ActionFunctionArgs } from "react-router";
import { authenticate } from "../shopify.server";
import { deleteShop } from "../models/settings.server";

export const action = async ({ request }: ActionFunctionArgs) => {
  const { shop } = await authenticate.webhook(request);

  // This webhook can arrive more than once, and after the shop's rows are already gone.
  await deleteShop(shop);

  return new Response();
};
