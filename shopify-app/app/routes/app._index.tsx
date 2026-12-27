import { useEffect, useRef, useState } from "react";
import type { ActionFunctionArgs, HeadersFunction, LoaderFunctionArgs } from "react-router";
import { useLoaderData } from "react-router";
import { useAppBridge } from "@shopify/app-bridge-react";
import { boundary } from "@shopify/shopify-app-react-router/server";
import { Notices, on, useSettingsForm } from "../components/settings-form";
import { getShop } from "../models/settings.server";
import { generalAction } from "../services/admin-actions.server";
import { formToObject } from "../services/form.server";
import { authenticate } from "../shopify.server";

/** The handle of the app embed block: extensions/trackr-theme/blocks/trackr.liquid. */
const EMBED_HANDLE = "trackr";

export const loader = async ({ request }: LoaderFunctionArgs) => {
  const { session } = await authenticate.admin(request);
  const record = await getShop(session.shop);
  return {
    shop: session.shop,
    // eslint-disable-next-line no-undef
    apiKey: process.env.SHOPIFY_API_KEY || "",
    settings: record.settings,
    connected: record.container ? { name: record.container.name, keyLast4: record.keyLast4 } : null,
  };
};

export const action = async ({ request }: ActionFunctionArgs) => {
  const { admin, session } = await authenticate.admin(request);
  return generalAction(admin, session.shop, formToObject(await request.formData()));
};

/** Whether the app embed is switched on in the live theme. App Bridge knows; it needs no extra access. */
function useEmbedStatus(): "checking" | "on" | "off" | "unknown" {
  const shopify = useAppBridge();
  const [status, setStatus] = useState<"checking" | "on" | "off" | "unknown">("checking");

  useEffect(() => {
    let current = true;
    shopify.app
      .extensions()
      .then((extensions) => {
        const active = extensions.some(
          (extension) =>
            extension.type === "theme_app_extension" &&
            (extension.activations as Array<{ handle?: string; status?: string }>).some(
              (block) => block.handle === EMBED_HANDLE && block.status === "active",
            ),
        );
        if (current) setStatus(active ? "on" : "off");
      })
      .catch(() => {
        if (current) setStatus("unknown");
      });
    return () => {
      current = false;
    };
  }, [shopify]);

  return status;
}

export default function General() {
  const { shop, apiKey, settings, connected } = useLoaderData<typeof loader>();
  const save = useSettingsForm();
  const connecting = useSettingsForm();
  const keyField = useRef<HTMLElementTagNameMap["s-password-field"]>(null);
  const embed = useEmbedStatus();

  const connect = () => {
    connecting.fetcher.submit({ intent: "connect", apiKey: keyField.current?.value ?? "" }, { method: "post" });
  };

  // The key is used once to look the container up. Clear it from the page when that worked.
  useEffect(() => {
    if (connecting.result?.ok && keyField.current) keyField.current.value = "";
  }, [connecting.result]);

  const themeEditor = `https://${shop}/admin/themes/current/editor?context=apps&activateAppId=${apiKey}/${EMBED_HANDLE}`;

  return (
    <s-page heading="General">
      <s-stack gap="base">
        <Notices result={connecting.result} />
        <Notices result={save.result} />

        <s-section heading="Connect with Trackr BD">
          <s-stack gap="base">
            {connected && (
              <s-paragraph>
                Connected to {connected.name} with the key ••••{connected.keyLast4}.
              </s-paragraph>
            )}
            <s-password-field
              ref={keyField}
              label="Container API key"
              name="apiKey"
              autocomplete="off"
              details="Paste the API key from your container page in Trackr BD and press Connect: the server URL below is filled in for you, your tracking subdomain once it is active, otherwise the built-in URL."
            />
            <s-stack direction="inline">
              <s-button onClick={connect} loading={on(connecting.busy)}>
                {connecting.busy ? "Connecting…" : "Connect"}
              </s-button>
            </s-stack>
          </s-stack>
        </s-section>

        <form key={JSON.stringify(settings)} method="post" data-save-bar onSubmit={save.onSubmit}>
          <s-stack gap="base">
            <s-section heading="Google Tag Manager">
              <s-stack gap="base">
                <s-choice-list label="GTM snippet" name="placement">
                  <s-choice value="code" selected={on(settings.placement === "code")}>
                    Add web GTM script onto every page of your shop
                    <s-text slot="details">
                      Select this option if you want to embed the web GTM snippet code onto every page of your shop.
                    </s-text>
                  </s-choice>
                  <s-choice value="consent" selected={on(settings.placement === "consent")}>
                    Load GTM with consent
                    <s-text slot="details">
                      Select this option if you want GTM not to execute until the visitor consent management platform
                      (CMP) grants ad_storage or analytics_storage consent. Without a CMP, Shopify's own cookie banner
                      decides.
                    </s-text>
                  </s-choice>
                  <s-choice value="disable" selected={on(settings.placement === "disable")}>
                    Disable
                    <s-text slot="details">
                      Use this option if you do not want to insert web GTM snippet code onto your shop. The Data Layer
                      events are still pushed.
                    </s-text>
                  </s-choice>
                </s-choice-list>

                <s-text-field
                  label="Web Google Tag Manager ID"
                  name="gtmId"
                  value={settings.gtmId}
                  placeholder="GTM-XXXXXX"
                  autocomplete="off"
                  details='Enter the WEB Google Tag Manager ID, should be formatted as "GTM-XXXXXX".'
                />
                <s-text-field
                  label="Server URL"
                  name="serverUrl"
                  value={settings.serverUrl}
                  placeholder="https://data.yourshop.com"
                  autocomplete="off"
                  details="Your Trackr BD server URL: your tracking subdomain once it is active, otherwise the built-in URL. Both are on your container page in Trackr BD. GTM loads from here; leave it empty to load GTM from Google."
                />
                <s-text-field
                  label="Tag serving path"
                  name="servingPath"
                  value={settings.servingPath}
                  placeholder="/abc123"
                  autocomplete="off"
                  details="In your server container, open Clients and the Google Tag Manager: Web Container client. If it shows a Tag serving path, copy it here. Leave it empty if there is none: GTM then loads from /gtm.js."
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

        <s-section heading="Theme">
          <s-stack gap="base">
            {embed === "on" && <s-paragraph>The Trackr BD app embed is on in your live theme.</s-paragraph>}
            {embed === "off" && (
              <s-banner tone="warning">
                <s-paragraph>
                  The Trackr BD app embed is off in your live theme. Nothing reaches your storefront until you switch it
                  on and save the theme.
                </s-paragraph>
              </s-banner>
            )}
            {embed === "checking" && <s-paragraph>Checking your live theme…</s-paragraph>}
            {embed === "unknown" && (
              <s-paragraph>
                Could not check your live theme. Open the theme editor and make sure the Trackr BD app embed is on.
              </s-paragraph>
            )}
            <s-stack direction="inline">
              <s-button href={themeEditor} target="_top">
                {embed === "on" ? "Open the theme editor" : "Switch it on in the theme editor"}
              </s-button>
            </s-stack>
          </s-stack>
        </s-section>
      </s-stack>
    </s-page>
  );
}

export const headers: HeadersFunction = (headersArgs) => {
  return boundary.headers(headersArgs);
};
