import type { LoaderFunctionArgs } from "react-router";
import { redirect } from "react-router";

import styles from "./styles.module.css";

const SITE = "https://trackr.bd";
const SUPPORT = "support@trackr.bd";

// The app is installed and opened from Shopify, which names the shop in the address. This page never asks for
// a shop domain by hand: Shopify's App Store rules forbid it (requirement 2.3.1).
export const loader = async ({ request }: LoaderFunctionArgs) => {
  const url = new URL(request.url);

  if (url.searchParams.get("shop")) {
    throw redirect(`/app?${url.searchParams.toString()}`);
  }

  return null;
};

export const meta = () => [
  { title: "Trackr BD for Shopify: server-side tracking" },
  {
    name: "description",
    content:
      "Connect your Shopify store to a server-side Google Tag Manager container on your own subdomain. Storefront, checkout, purchase and refund events in GA4 format.",
  },
];

const FEATURES = [
  {
    title: "GTM from your own subdomain",
    text: "Your web container loads from your Trackr BD server URL, on every page or only after the visitor consents.",
  },
  {
    title: "Events ready for your tags",
    text: "Product views, cart changes, checkout, purchase, sign-ups and leads in GA4 format, with event IDs and customer details for matching.",
  },
  {
    title: "Purchases and refunds from the server",
    text: "Orders and refunds also go from Shopify to your server container, with the same event ID as the browser event.",
  },
  {
    title: "Made for cash on delivery",
    text: "Count a purchase only once the order is paid or fulfilled, so an order cancelled on the phone is not reported.",
  },
];

const STEPS = [
  {
    title: "Install the app",
    text: "Add Trackr BD to your store from Shopify. It opens inside your Shopify admin.",
  },
  {
    title: "Connect your container",
    text: "Paste the API key from your container page in Trackr BD. The server URL is filled in for you.",
  },
  {
    title: "Switch on the app embed",
    text: "One switch in the theme editor adds Google Tag Manager and the storefront events to your theme.",
  },
  {
    title: "Add the checkout pixel",
    text: "Copy the code from the app into a custom pixel, so checkout and purchase events are sent too.",
  },
];

const EVENTS = ["view_item", "add_to_cart", "begin_checkout", "purchase", "refund"];

export default function Landing() {
  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <a className={styles.brand} href={SITE}>
          <img src="/trackr-bd-logo.png" alt="Trackr BD" width="166" height="36" />
        </a>
        <nav className={styles.nav} aria-label="Trackr BD">
          <a href={`${SITE}/docs`}>Setup guide</a>
          <a href={`${SITE}/pricing`}>Pricing</a>
          <a className={styles.navButton} href={`${SITE}/login`}>
            Sign in
          </a>
        </nav>
      </header>

      <main>
        <section className={styles.hero}>
          <p className={styles.eyebrow}>Shopify app</p>
          <h1 className={styles.title}>Trackr BD for Shopify</h1>
          <p className={styles.lead}>
            Send your store&apos;s events through a server-side Google Tag Manager container on your own subdomain:
            storefront, checkout, purchases and refunds.
          </p>
          <div className={styles.actions}>
            <a className={styles.primary} href={`${SITE}/register`}>
              Create a Trackr BD account
            </a>
            <a className={styles.secondary} href={`${SITE}/docs`}>
              Read the setup guide
            </a>
          </div>
          <p className={styles.note}>Already have the app? Open it from the Apps menu of your Shopify admin.</p>

          <div className={styles.flow} aria-hidden="true">
            <div className={styles.node}>
              <span className={styles.nodeTitle}>Your store</span>
              <span className={styles.nodeText}>storefront, checkout, orders</span>
            </div>
            <span className={styles.wire} />
            <div className={`${styles.node} ${styles.nodeMain}`}>
              <span className={styles.nodeTitle}>Server-side GTM</span>
              <span className={styles.nodeText}>on your own subdomain</span>
            </div>
            <span className={styles.wire} />
            <div className={styles.node}>
              <span className={styles.nodeTitle}>Your platforms</span>
              <span className={styles.nodeText}>analytics and ads</span>
            </div>
          </div>
          <ul className={styles.events} aria-label="Some of the events the app sends">
            {EVENTS.map((event) => (
              <li key={event}>{event}</li>
            ))}
          </ul>
        </section>

        <section className={styles.section} aria-labelledby="what">
          <h2 id="what" className={styles.heading}>
            What the app does
          </h2>
          <ul className={styles.features}>
            {FEATURES.map((feature) => (
              <li key={feature.title} className={styles.card}>
                <h3>{feature.title}</h3>
                <p>{feature.text}</p>
              </li>
            ))}
          </ul>
        </section>

        <section className={styles.section} aria-labelledby="setup">
          <h2 id="setup" className={styles.heading}>
            Set up in four steps
          </h2>
          <ol className={styles.steps}>
            {STEPS.map((step, index) => (
              <li key={step.title} className={styles.step}>
                <span className={styles.stepNumber} aria-hidden="true">
                  {index + 1}
                </span>
                <div>
                  <h3>{step.title}</h3>
                  <p>{step.text}</p>
                </div>
              </li>
            ))}
          </ol>
          <p className={styles.requirement}>
            The app needs a Trackr BD account with a server container. <a href={`${SITE}/pricing`}>See the plans</a>.
          </p>
        </section>
      </main>

      <footer className={styles.footer}>
        <span>© Trackr BD</span>
        <nav aria-label="Legal and support">
          <a href={`${SITE}/privacy`}>Privacy</a>
          <a href={`${SITE}/terms`}>Terms</a>
          <a href={`mailto:${SUPPORT}`}>{SUPPORT}</a>
        </nav>
      </footer>
    </div>
  );
}
