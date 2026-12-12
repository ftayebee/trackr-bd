<script setup lang="ts">
import type { ShellNavSection } from '~/components/app/AppShell.vue'

const sections: ShellNavSection[] = [
  {
    items: [
      { to: '/admin', label: 'Overview', icon: 'M4 13h6V4H4v9Zm10 7h6V4h-6v16ZM4 20h6v-3H4v3Z', exact: true },
    ],
  },
  {
    label: 'Customers',
    items: [
      { to: '/admin/customers', label: 'Customers', icon: 'M3 21V8l9-5 9 5v13M9 21v-7h6v7' },
      { to: '/admin/users', label: 'Users', icon: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM4 21a8 8 0 0 1 16 0' },
      { to: '/admin/containers', label: 'Containers', icon: 'M3 7.5 12 3l9 4.5v9L12 21l-9-4.5v-9ZM3 7.5l9 4.5 9-4.5M12 12v9' },
      { to: '/admin/domains', label: 'Domains', icon: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Zm-9-9h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3Z' },
    ],
  },
  {
    label: 'Billing',
    items: [
      { to: '/admin/subscriptions', label: 'Subscriptions', icon: 'M4 12a8 8 0 0 1 14-5.3M20 12a8 8 0 0 1-14 5.3M18 3v4h-4M6 21v-4h4' },
      { to: '/admin/invoices', label: 'Invoices', icon: 'M7 3h10v18l-2.5-1.5L12 21l-2.5-1.5L7 21V3Zm3 5h4m-4 4h4' },
      { to: '/admin/plans', label: 'Plans & pricing', icon: 'M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8ZM7.5 7.5h.01' },
      { to: '/admin/payment-gateways', label: 'Payment gateways', icon: 'M19 7V5a2 2 0 0 0-2-2H5a2 2 0 0 0 0 4h14a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4' },
    ],
  },
  {
    label: 'Platform',
    items: [
      { to: '/admin/notifications', label: 'Notifications', icon: 'M6 16V11a6 6 0 1 1 12 0v5l2 2H4l2-2Zm4 4h4' },
      { to: '/admin/settings', label: 'Settings', icon: 'M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M14 4v4M8 10v4M16 16v4' },
      { to: '/admin/audit', label: 'Audit log', icon: 'M9 5H5v16h14V5h-4M9 3h6v4H9zM8.5 12h7M8.5 16h5' },
    ],
  },
]
</script>

<template>
  <AppShell home="/admin" area="Admin" :sections="sections" wide>
    <slot />
  </AppShell>
</template>
