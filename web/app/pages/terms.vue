<script setup lang="ts">
import { LIMIT_POLICY } from '~/data/landing/limits'

definePageMeta({ layout: 'marketing' })

const [warnFirst, warnSecond] = LIMIT_POLICY.warnAt
</script>

<template>
  <LegalPage
    title="Terms of service"
    description="The terms for using Trackr BD's hosted server-side tracking: accounts, plans and limits, payment, cancellation, no refunds, and liability."
    path="/terms"
    updated="23 December 2026"
  >
    <p>
      These terms are an agreement between you and <strong>Trackr BD</strong> ("Trackr", "we", "us"), based in Dhaka,
      Bangladesh, for the use of trackr.bd and our hosted server-side Google Tag Manager service (the "service"). By
      creating an account or using the service, you accept these terms and our <NuxtLink to="/privacy">privacy policy</NuxtLink>.
      If you use Trackr for a company, you confirm that you may accept these terms on its behalf.
    </p>

    <h2>1. The service</h2>
    <p>
      Trackr runs server-side GTM containers for you on your own subdomain. It receives the tracking requests your website
      sends and forwards them to the destinations your container is set up for. We may improve or change features over
      time. If we remove something you pay for, we will tell you in advance.
    </p>
    <p>Google Tag Manager is a trademark of Google LLC. Trackr is not affiliated with Google.</p>

    <h2>2. Your account</h2>
    <ul>
      <li>You must be at least 18 and give accurate details when you sign up.</li>
      <li>Keep your password and two-factor codes safe. You are responsible for what happens in your account and its workspaces, including the actions of team members you invite.</li>
      <li>Tell us straight away at <a href="mailto:support@trackr.bd">support@trackr.bd</a> if you think someone else has access to your account.</li>
    </ul>

    <h2>3. Plans and limits</h2>
    <p>
      Each container is on a plan with a monthly request limit, a number of custom domains and, on paid plans, a log
      period. The current plans and prices are on the <NuxtLink to="/pricing">pricing page</NuxtLink>.
    </p>
    <p>
      We email you at {{ warnFirst }}% and {{ warnSecond }}% of a container's monthly requests. At {{ LIMIT_POLICY.blockAt }}%,
      a Free container stops accepting requests, and a paid container gets {{ LIMIT_POLICY.paidGraceDays }} days' grace
      first. Nothing is deleted, and tracking resumes when you upgrade or when the month resets. We never charge for overage.
    </p>

    <h2>4. Payment</h2>
    <ul>
      <li>Paid plans are paid in advance, in Bangladeshi taka, for the period you choose (one, three, six or twelve months). Payments go through EPS or another payment provider shown at checkout.</li>
      <li>Prices are final. Trackr BD is not registered for VAT, so no VAT is added.</li>
      <li>Before each period ends we issue an invoice for the next one. If it is not paid by the end of the period, the container stays on its plan for 7 more days. After that, the paid plan ends and the container moves to the Free plan's limits.</li>
      <li>We may change prices. A new price applies only from your next period, and we will tell you before it does.</li>
    </ul>

    <h2>5. Cancellation and refunds</h2>
    <p>
      You can cancel a paid plan at any time in your dashboard. It stays active until the end of the period you have paid
      for and does not renew after that.
    </p>
    <p>
      <strong>Payments are not refundable</strong>, including for unused time in a period and for periods you did not
      use. The Free plan lets you try the service before you pay. If we charge you by mistake, for example twice for the
      same invoice, we will refund the extra payment.
    </p>

    <h2>6. Acceptable use</h2>
    <p>You agree not to use Trackr to:</p>
    <ul>
      <li>break any law, or collect or send personal data without the notice or consent the law requires;</li>
      <li>run a website or campaign that is fraudulent, deceptive, or sells illegal goods or services;</li>
      <li>send malware, spam or traffic designed to overload the service or other people's systems;</li>
      <li>try to get into other customers' containers or data, or around our limits and security;</li>
      <li>resell the service as your own without our written agreement.</li>
    </ul>
    <p>We may suspend a container that breaks these rules or puts the service at risk. Where we can, we will tell you first and give you a chance to fix it.</p>

    <h2>7. Your data and your visitors</h2>
    <p>
      You own the data your website sends through Trackr. We handle it only to run the service, as described in the
      <NuxtLink to="/privacy">privacy policy</NuxtLink>. You are responsible for your website's privacy notice, for getting
      your visitors' consent where needed, and for following the terms of the platforms you send data to, such as Google
      and Meta.
    </p>

    <h2>8. Availability</h2>
    <p>
      We work to keep the service running at all times, but we do not promise it will be uninterrupted or error-free.
      There may be planned maintenance and occasional outages. Ad platforms and analytics tools change how they work, and
      we cannot promise any particular result in your reports or ad performance.
    </p>

    <h2>9. Liability</h2>
    <p>
      The service is provided "as is". To the extent the law allows, Trackr is not liable for lost profits, lost sales,
      lost data or other indirect losses, and our total liability for any claim is limited to the amount you paid us in the
      three months before it. Nothing in these terms limits liability that cannot be limited under Bangladeshi law.
    </p>

    <h2>10. Ending the agreement</h2>
    <p>
      You can stop using Trackr and ask us to close your account at any time. We may close an account that seriously or
      repeatedly breaks these terms. When an account is closed, its containers stop, and we delete its data as the privacy
      policy describes.
    </p>

    <h2>11. Changes to these terms</h2>
    <p>
      We may update these terms. We will change the date at the top of this page and, for important changes, email
      account owners before they take effect. If you keep using the service after that, the new terms apply.
    </p>

    <h2>12. Governing law</h2>
    <p>These terms are governed by the laws of Bangladesh, and the courts of Dhaka have jurisdiction over any dispute.</p>

    <h2>13. Contact</h2>
    <p>Trackr BD, Dhaka, Bangladesh. Email: <a href="mailto:support@trackr.bd">support@trackr.bd</a>.</p>
  </LegalPage>
</template>
