import type { ActionFunctionArgs, HeadersFunction, LoaderFunctionArgs } from "react-router";
import { useLoaderData } from "react-router";
import { boundary } from "@shopify/shopify-app-react-router/server";
import { Notices, on, useSettingsForm } from "../components/settings-form";
import { getShop } from "../models/settings.server";
import { webhooksAction } from "../services/admin-actions.server";
import { formToObject } from "../services/form.server";
import { authenticate } from "../shopify.server";
import { webhookEndpoint } from "../../shared/settings";

export const loader = async ({ request }: LoaderFunctionArgs) => {
  const { session } = await authenticate.admin(request);
  const { settings } = await getShop(session.shop);
  return { settings, endpoint: webhookEndpoint(settings) };
};

export const action = async ({ request }: ActionFunctionArgs) => {
  const { admin, session } = await authenticate.admin(request);
  return webhooksAction(admin, session.shop, formToObject(await request.formData()));
};

export default function Webhooks() {
  const { settings, endpoint } = useLoaderData<typeof loader>();
  const save = useSettingsForm();

  return (
    <s-page heading="Webhooks">
      <s-stack gap="base">
        <Notices result={save.result} />
        {settings.webhooks && endpoint === null && (
          <s-banner tone="warning">
            <s-paragraph>
              No webhooks are sent yet: there is no server URL. Connect with Trackr BD on the General tab, or enter a
              Server GTM container URL here.
            </s-paragraph>
          </s-banner>
        )}

        <form key={JSON.stringify(settings)} method="post" data-save-bar onSubmit={save.onSubmit}>
          <s-stack gap="base">
            <s-section heading="Webhooks">
              <s-stack gap="base">
                <s-checkbox
                  label="Send webhooks to server GTM container"
                  name="webhooks"
                  checked={on(settings.webhooks)}
                  details="Sends orders and refunds from Shopify straight to your server GTM container, so a purchase is tracked even when the browser never fires it."
                />
                <s-paragraph>
                  <s-link href="https://trackr.bd/docs/point-gtm-to-domain" target="_blank">
                    How to set this up
                  </s-link>
                </s-paragraph>
                <s-text-field
                  label="Server GTM container URL"
                  name="webhookUrl"
                  value={settings.webhookUrl}
                  placeholder={settings.serverUrl || "https://data.yourshop.com"}
                  autocomplete="off"
                  details="Leave empty to use the server URL from the General tab. Orders are sent to its /trackr/wp path, where the Trackr Webhook Client in your server container receives them."
                />
              </s-stack>
            </s-section>

            <s-section heading="Purchase">
              <s-stack gap="base">
                <s-checkbox
                  label="Purchase webhook"
                  name="webhookPurchase"
                  checked={on(settings.webhookPurchase)}
                  details="Purchase event will be sent whenever a new order is created."
                />
                <s-choice-list
                  label="When should Meta count a Purchase?"
                  name="purchaseTiming"
                  details="If you wait for confirmation, an order cancelled before it is paid or fulfilled sends neither a purchase nor a refund."
                >
                  <s-choice value="checkout" selected={on(settings.purchaseTiming === "checkout")}>
                    At checkout
                    <s-text slot="details">
                      When the shopper places the order. The browser and the server both send Purchase with the same
                      event ID.
                    </s-text>
                  </s-choice>
                  <s-choice value="confirmed" selected={on(settings.purchaseTiming === "confirmed")}>
                    When the order is confirmed
                    <s-text slot="details">
                      Only when the order is marked as paid or is fulfilled, whichever happens first, sent from the
                      server once per order. Best for cash on delivery orders you confirm by phone: fake and cancelled
                      orders are never counted. The browser sends no Purchase, so copy the checkout pixel code again
                      after changing this.
                    </s-text>
                  </s-choice>
                </s-choice-list>
              </s-stack>
            </s-section>

            <s-section heading="Other order events">
              <s-stack gap="base">
                <s-checkbox
                  label="Order paid webhook"
                  name="webhookPaid"
                  checked={on(settings.webhookPaid)}
                  details="order_paid event will be sent whenever an order is marked as paid."
                />
                <s-checkbox
                  label="Order fulfilled webhook"
                  name="webhookFulfilled"
                  checked={on(settings.webhookFulfilled)}
                  details="order_completed event will be sent whenever an order is fulfilled, in full or in part."
                />
                <s-checkbox
                  label="Refund webhook"
                  name="webhookRefund"
                  checked={on(settings.webhookRefund)}
                  details="refund event will be sent whenever a refund is created for an order."
                />
              </s-stack>
            </s-section>

            <s-stack direction="inline">
              <s-button type="submit" variant="primary" loading={on(save.busy)}>
                Save
              </s-button>
            </s-stack>
          </s-stack>
        </form>
      </s-stack>
    </s-page>
  );
}

export const headers: HeadersFunction = (headersArgs) => {
  return boundary.headers(headersArgs);
};
