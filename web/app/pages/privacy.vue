<script setup lang="ts">
definePageMeta({ layout: 'marketing' })
</script>

<template>
  <LegalPage
    title="Privacy policy"
    description="What Trackr BD collects about you and your website's visitors, why, how long it is kept, and how to ask for it to be deleted."
    path="/privacy"
    updated="27 December 2026"
  >
    <p>
      This policy explains what <strong>Trackr BD</strong> ("Trackr", "we", "us"), based in Dhaka, Bangladesh, collects
      when you visit trackr.bd or use our hosted server-side tracking service, why we collect it, and what you can ask us
      to do with it. If you have a question, write to <a href="mailto:support@trackr.bd">support@trackr.bd</a>.
    </p>

    <h2>Two kinds of data</h2>
    <p>We handle data in two different roles:</p>
    <ul>
      <li>
        <strong>Your account data.</strong> This is information about you as our customer: your account, your billing and
        how you use trackr.bd. We decide how it is used, and this policy covers it in full.
      </li>
      <li>
        <strong>Your visitors' data.</strong> This is the tracking data your website sends through the server container
        we host for you, such as page views, purchases and the identifiers your tags attach. We process it only on your
        behalf and on your instructions, to deliver it to the destinations you configure (for example Google Analytics,
        Google Ads, Meta or TikTok). You decide what is collected and where it goes. The requests we pass to your
        container carry the visitor's IP address and browser details, as web requests do. If you turn on GEO headers for a
        container, we add the visitor's IP address and approximate location (country) to the requests we pass to that
        container. We work out the country on our own server from a database
        (<a href="https://db-ip.com" target="_blank" rel="noopener">IP Geolocation by DB-IP</a>), and we do not store the
        IP address.
      </li>
    </ul>

    <h2>What we collect about you</h2>
    <ul>
      <li><strong>Account details:</strong> your name, email address, password (stored only as a secure hash), two-factor settings, and the workspaces and team members you add.</li>
      <li><strong>Service settings:</strong> your containers, the domains and DNS records you connect, your GTM container configuration, and the plan you are on.</li>
      <li><strong>Billing records:</strong> invoices, the amounts paid, the payment's status and the reference the payment provider gives us. We never receive or store your card, bank or mobile-wallet details: you enter those with the payment provider, not with us.</li>
      <li><strong>Usage and logs:</strong> how many requests each container handles each month, and, on plans that include it, a request log you can view in your dashboard. Logs are kept for your plan's log period (1 to 30 days) and then deleted. For each container we also count, per hour, how many hits carried each GA4 event name (for example page_view or purchase): these are counts only, with no visitor identifiers or event contents. An order our WordPress plugin sends from your server when you confirm it adds one to the purchase count; nothing about the order is kept.</li>
      <li><strong>Support messages:</strong> what you write to us by email, chat or the contact forms, and our replies.</li>
      <li><strong>Technical data:</strong> the IP address, browser and time of requests to trackr.bd, kept in server logs for security and troubleshooting.</li>
    </ul>

    <h2>How we use it</h2>
    <ul>
      <li>To create your account, run your containers and keep them working.</li>
      <li>To bill you, send invoices and receipts, and tell you when an invoice is due or a container is close to its monthly limit.</li>
      <li>To send service emails, such as sign-in codes, DNS problems, usage warnings and security notices.</li>
      <li>To answer support requests.</li>
      <li>To keep the service secure, prevent abuse and meet our legal obligations.</li>
      <li>To understand how people find and use trackr.bd and to measure our own advertising (see "Cookies and tags" below).</li>
    </ul>
    <p>We do not sell your personal data, and we do not use your visitors' data for our own purposes.</p>

    <h2>Cookies and tags on trackr.bd</h2>
    <p>
      trackr.bd uses a sign-in cookie to keep you logged in and a security cookie that protects forms from forgery.
      These are needed for the site to work.
    </p>
    <p>
      Our public website, sign-up pages and dashboard also load Google Tag Manager, and may load Google Analytics, the Meta
      Pixel and Google Ads tags. These measure visits and sign-ups and show how well our ads work. Google and Meta may set
      their own cookies to do this, under their own privacy policies. The admin area loads none of these tags. You can
      block or delete these cookies in your browser settings, or use your browser's tracking protection, without losing
      access to the service.
    </p>

    <h2>Who we share it with</h2>
    <p>We share data only with services that help us run Trackr, and only what each one needs:</p>
    <ul>
      <li><strong>Hosting:</strong> the data centres that rent us the servers your containers, our database and our mail server run on.</li>
      <li><strong>Payments:</strong> EPS (Easy Payment System) and any other payment provider shown at checkout, to take your payment.</li>
      <li><strong>Measurement:</strong> Google and Meta, through the tags described above.</li>
      <li><strong>The destinations you configure:</strong> your visitors' data goes where your GTM container sends it, and nowhere else.</li>
      <li><strong>Authorities:</strong> when Bangladeshi law requires it, or to protect our users or the service from fraud or abuse.</li>
    </ul>
    <p>Some of these services are outside Bangladesh, so your data may be stored or processed in other countries.</p>

    <h2>How long we keep it</h2>
    <ul>
      <li>Account and service data: while your account is open. After you ask us to close it, we delete it within 30 days.</li>
      <li>Billing records: as long as Bangladeshi tax and accounting law requires, even after your account is closed.</li>
      <li>Request logs: for your plan's log period only.</li>
      <li>Hourly counts of GA4 event names: 100 days.</li>
      <li>Server logs and support messages: up to 12 months.</li>
    </ul>

    <h2>Your choices and rights</h2>
    <p>
      You can see and change most of your details in your dashboard. You can also email
      <a href="mailto:support@trackr.bd">support@trackr.bd</a> to ask for a copy of your data, to correct it, or to close
      your account and delete it. We reply within 30 days. We may need to confirm that the request comes from the account's
      owner, and we keep what the law requires us to keep.
    </p>

    <h2>Your responsibilities for your visitors</h2>
    <p>
      If you use Trackr on your website, you are responsible for telling your visitors what you collect, and for getting
      their consent where the law requires it, including for data sent to Google, Meta or other destinations. Trackr does
      not decide what your tags collect.
    </p>

    <h2>Security</h2>
    <p>
      Traffic to trackr.bd and to your containers uses HTTPS. Passwords are hashed, two-factor sign-in is available, and
      access to our servers is limited to the people who run them. No system is perfectly secure: if a breach affects your
      data, we will tell you without undue delay.
    </p>

    <h2>Children</h2>
    <p>Trackr is a business service and is not meant for anyone under 18.</p>

    <h2>Changes to this policy</h2>
    <p>
      If we change this policy, we will update the date at the top of this page. For important changes, we will also
      email account owners before the change takes effect.
    </p>

    <h2>Contact</h2>
    <p>Trackr BD, Dhaka, Bangladesh. Email: <a href="mailto:support@trackr.bd">support@trackr.bd</a>.</p>
  </LegalPage>
</template>
