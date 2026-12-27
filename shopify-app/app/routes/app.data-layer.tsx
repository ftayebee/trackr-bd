import type { ActionFunctionArgs, HeadersFunction, LoaderFunctionArgs } from "react-router";
import { useLoaderData } from "react-router";
import { useAppBridge } from "@shopify/app-bridge-react";
import { boundary } from "@shopify/shopify-app-react-router/server";
import { Notices, on, useSettingsForm } from "../components/settings-form";
import { getShop } from "../models/settings.server";
import { dataLayerAction, pixelFor } from "../services/admin-actions.server";
import { formToObject } from "../services/form.server";
import { shopCountry } from "../services/metafield.server";
import { authenticate } from "../shopify.server";
import { EVENT_NAMES, eventName } from "../../shared/events";
import { PHONE_COUNTRIES } from "../../shared/phone";

const COUNTRY_NAMES: Record<string, string> = {
  BD: "Bangladesh",
  US: "United States",
  CA: "Canada",
  AE: "United Arab Emirates",
  AU: "Australia",
  ES: "Spain",
  FR: "France",
  GB: "United Kingdom",
  IN: "India",
  NL: "Netherlands",
  PK: "Pakistan",
  SA: "Saudi Arabia",
  SG: "Singapore",
  ZA: "South Africa",
};

export const loader = async ({ request }: LoaderFunctionArgs) => {
  const { admin, session } = await authenticate.admin(request);
  // The pixel code holds the shop's country, so it is settled before the code is shown.
  await shopCountry(admin, session.shop);
  const record = await getShop(session.shop);
  const pixel = pixelFor(record);
  return {
    settings: record.settings,
    pixel: { code: pixel.code, stale: pixel.stale },
    countries: Object.keys(PHONE_COUNTRIES).map((code) => ({ code, name: COUNTRY_NAMES[code] || code, dial: PHONE_COUNTRIES[code][0] })),
  };
};

export const action = async ({ request }: ActionFunctionArgs) => {
  const { admin, session } = await authenticate.admin(request);
  return dataLayerAction(admin, session.shop, formToObject(await request.formData()));
};

/** Copy text from inside the admin's frame, where the clipboard API is not always allowed. */
async function copyText(text: string): Promise<boolean> {
  try {
    await navigator.clipboard.writeText(text);
    return true;
  } catch {
    // Fall through to the older way.
  }
  try {
    const area = document.createElement("textarea");
    area.value = text;
    area.setAttribute("readonly", "");
    area.style.position = "fixed";
    area.style.opacity = "0";
    document.body.appendChild(area);
    area.select();
    const copied = document.execCommand("copy");
    area.remove();
    return copied;
  } catch {
    return false;
  }
}

export default function DataLayer() {
  const { settings, pixel, countries } = useLoaderData<typeof loader>();
  const save = useSettingsForm();
  const copied = useSettingsForm();
  const shopify = useAppBridge();

  const copy = async () => {
    if (await copyText(pixel.code)) {
      shopify.toast.show("Code copied.");
      copied.fetcher.submit({ intent: "pixel-copied" }, { method: "post" });
    } else {
      shopify.toast.show("Could not copy. Select the code and copy it yourself.", { isError: true });
    }
  };

  return (
    <s-page heading="Data Layer">
      <s-stack gap="base">
        <Notices result={save.result} />

        <form key={JSON.stringify(settings)} method="post" data-save-bar onSubmit={save.onSubmit}>
          <s-stack gap="base">
            <s-section heading="Events">
              <s-stack gap="base">
                <s-checkbox
                  label="Add ecommerce Data Layer events"
                  name="ecommerce"
                  checked={on(settings.ecommerce)}
                  details="Adds the events and their data: view_item_list, select_item, view_item, add_to_cart, remove_from_cart, view_cart, begin_checkout, purchase, login and sign_up. begin_checkout and purchase come from the checkout pixel below."
                />
                <s-checkbox
                  label="Add user data to Data Layer events"
                  name="userData"
                  checked={on(settings.userData)}
                  details="All events for logged-in customers will have their personal details (name, surname, email, etc.) available. Their billing details will be available on the purchase event."
                />
                <s-checkbox
                  label="Decorate dataLayer event name"
                  name="decorate"
                  checked={on(settings.decorate)}
                  details="We will append '_trackr' to event names in your dataLayer to avoid potential conflicts and/or tag misfire with your existing events."
                />
                <s-paragraph>
                  sign_up is sent only on shops that use classic customer accounts: with Shopify's new customer accounts
                  the sign-up form is not part of your theme. login works with both.
                </s-paragraph>
              </s-stack>
            </s-section>

            <s-section heading="Leads">
              <s-stack gap="base">
                <s-checkbox
                  label="Track leads"
                  name="leads"
                  checked={on(settings.leads)}
                  details="Pushes generate_lead with the form name each time a contact form or a newsletter signup in your theme is sent. Failed submissions are not counted. With user data on, the visitor's email and phone are included."
                />
                <s-choice-list
                  label="Forms that count as a lead"
                  name="leadForms"
                  multiple
                  details="Select none to count both."
                >
                  <s-choice value="contact" selected={on(settings.leadForms.includes("contact"))}>
                    Contact form
                  </s-choice>
                  <s-choice value="newsletter" selected={on(settings.leadForms.includes("newsletter"))}>
                    Newsletter signup
                  </s-choice>
                </s-choice-list>
                <s-select
                  label="Phone number country"
                  name="phoneCountry"
                  value={settings.phoneCountry}
                  details="Adds the country code to phone numbers typed without one. Orders use the country of their address; this is for numbers without an address, such as contact forms. Automatic uses your shop's country, or Bangladesh when Shopify does not give one."
                >
                  <s-option value="">Automatic</s-option>
                  {countries.map((country) => (
                    <s-option key={country.code} value={country.code}>
                      {country.name} (+{country.dial})
                    </s-option>
                  ))}
                </s-select>
              </s-stack>
            </s-section>

            <s-section heading="Event names">
              <s-stack gap="base">
                <s-paragraph>
                  If your GTM triggers already listen for other names, such as Lead or ViewContent, enter them here.
                  Leave a field empty to keep the name shown. Names are case-sensitive.
                </s-paragraph>
                {EVENT_NAMES.map((name) => (
                  <s-text-field
                    key={name}
                    label={name}
                    name={`eventNames[${name}]`}
                    value={settings.eventNames[name] || ""}
                    placeholder={eventName({ decorate: settings.decorate, eventNames: {} }, name)}
                    autocomplete="off"
                  />
                ))}
              </s-stack>
            </s-section>

            <s-section heading="Advanced Data Layer settings">
              <s-stack gap="base">
                <s-select
                  label="item_id"
                  name="itemIdSource"
                  value={settings.itemIdSource}
                  details="Choose what matches the product IDs in the catalog you give Meta, Google or TikTok. A variant without a SKU uses its variant ID."
                >
                  <s-option value="variant_id">Variant ID</s-option>
                  <s-option value="product_id">Product ID</s-option>
                  <s-option value="sku">SKU</s-option>
                  <s-option value="shopify_feed">{"Google's Shopify feed: shopify_{country}_{product id}_{variant id}"}</s-option>
                </s-select>
                <s-text-field
                  label="item_id prefix"
                  name="itemIdPrefix"
                  value={settings.itemIdPrefix}
                  autocomplete="off"
                  details="Optional. Put in front of the ID, for a catalog that uses one. Not used with Google's Shopify feed format."
                />
                <s-select
                  label="item_brand"
                  name="itemBrand"
                  value={settings.itemBrand}
                  details="item_sku is always the variant's SKU."
                >
                  <s-option value="vendor">Vendor</s-option>
                  <s-option value="none">None</s-option>
                </s-select>
              </s-stack>
            </s-section>

            <s-stack direction="inline">
              <s-button type="submit" variant="primary" loading={on(save.busy)}>
                Save
              </s-button>
            </s-stack>
          </s-stack>
        </form>

        <s-section heading="Checkout pixel">
          <s-stack gap="base">
            <s-paragraph>
              Shopify's checkout runs outside your theme, so begin_checkout and purchase are sent by a custom pixel that
              you add once. The code holds your settings: copy it again whenever you change them.
            </s-paragraph>
            {pixel.stale && (
              <s-banner tone="warning">
                <s-paragraph>
                  Your settings changed since you copied this code. Copy it again and replace the code in your custom
                  pixel.
                </s-paragraph>
              </s-banner>
            )}
            <s-ordered-list>
              <s-list-item>Press Copy code.</s-list-item>
              <s-list-item>
                In your Shopify admin, open Settings, then Customer events, and choose Add custom pixel. Name it Trackr
                BD.
              </s-list-item>
              <s-list-item>Paste the code in place of what is there, and press Save.</s-list-item>
              <s-list-item>Press Connect.</s-list-item>
            </s-ordered-list>
            <s-text-area label="Custom pixel code" value={pixel.code} rows={8} readOnly />
            <s-stack direction="inline">
              <s-button onClick={copy}>Copy code</s-button>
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
