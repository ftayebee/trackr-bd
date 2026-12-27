import type { LoaderFunctionArgs } from "react-router";
import { redirect, Form, useLoaderData } from "react-router";

import { login } from "../../shopify.server";

import styles from "./styles.module.css";

export const loader = async ({ request }: LoaderFunctionArgs) => {
  const url = new URL(request.url);

  if (url.searchParams.get("shop")) {
    throw redirect(`/app?${url.searchParams.toString()}`);
  }

  return { showForm: Boolean(login) };
};

export default function App() {
  const { showForm } = useLoaderData<typeof loader>();

  return (
    <div className={styles.index}>
      <div className={styles.content}>
        <h1 className={styles.heading}>Trackr BD for Shopify</h1>
        <p className={styles.text}>
          Server-side tracking for your Shopify shop: Google Tag Manager from your own tracking subdomain, the full
          e-commerce dataLayer, and orders sent straight to your server container.
        </p>
        {showForm && (
          <Form className={styles.form} method="post" action="/auth/login">
            <label className={styles.label}>
              <span>Shop domain</span>
              <input className={styles.input} type="text" name="shop" />
              <span>e.g: my-shop-domain.myshopify.com</span>
            </label>
            <button className={styles.button} type="submit">
              Log in
            </button>
          </Form>
        )}
        <ul className={styles.list}>
          <li>
            <strong>GTM from your own subdomain</strong>. Your web container loads from your Trackr BD server URL, on
            every page or only after consent.
          </li>
          <li>
            <strong>E-commerce events, ready for your tags</strong>. Product views, cart changes, checkout, purchase,
            sign-ups and leads, with event IDs and customer data for matching.
          </li>
          <li>
            <strong>Purchases that are never missed</strong>. Orders and refunds go from Shopify to your server
            container, at checkout or only once an order is confirmed.
          </li>
        </ul>
      </div>
    </div>
  );
}
