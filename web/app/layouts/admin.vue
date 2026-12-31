<script setup lang="ts">
import { Building2, CreditCard, Inbox, MailPlus, LayoutDashboard, LayoutGrid, ScrollText, Settings2, TicketPercent, Wallet } from 'lucide-vue-next'
import type { ShellNavSection } from '~/components/app/AppShell.vue'

const sections: ShellNavSection[] = [
  {
    items: [
      { to: '/admin', label: 'Overview', icon: LayoutDashboard, exact: true },
    ],
  },
  {
    label: 'Customers',
    icon: Building2,
    items: [
      { to: '/admin/customers', label: 'Workspaces', icon: Building2 },
      { to: '/admin/users', label: 'Users', icon: Building2 },
      { to: '/admin/invites', label: 'Invitations', icon: MailPlus },
      { to: '/admin/containers', label: 'Containers', icon: Building2 },
      { to: '/admin/domains', label: 'Domains', icon: Building2 },
    ],
  },
  {
    label: 'Billing',
    icon: CreditCard,
    items: [
      { to: '/admin/subscriptions', label: 'Subscriptions', icon: CreditCard },
      { to: '/admin/invoices', label: 'Invoices', icon: CreditCard },
      { to: '/admin/plans', label: 'Plans & pricing', icon: CreditCard },
      { to: '/admin/plan-requests', label: 'Plan requests', icon: Inbox },
      { to: '/admin/coupons', label: 'Coupons', icon: TicketPercent },
      { to: '/admin/payment-gateways', label: 'Payment gateways', icon: Wallet },
    ],
  },
  {
    label: 'Platform',
    icon: Settings2,
    items: [
      { to: '/admin/notifications', label: 'Notifications', icon: Settings2 },
      { to: '/admin/followup-texts', label: 'Follow-up texts', icon: MailPlus },
      { to: '/admin/settings', label: 'Settings', icon: Settings2 },
    ],
  },
  {
    items: [
      { to: '/admin/audit', label: 'Audit log', icon: ScrollText },
    ],
  },
]
</script>

<template>
  <AppShell home="/admin" area="Admin" subtitle="Admin console" :sections="sections" wide>
    <template #sidebar-bottom="{ collapsed }">
      <NuxtLink to="/app" :title="collapsed ? 'Customer dashboard' : undefined" class="flex h-10 items-center gap-3 rounded-xl px-3 text-[13px] text-brand-50/75 transition hover:bg-white/10 hover:text-white">
        <LayoutGrid class="size-[18px] shrink-0" />
        <span class="truncate transition-opacity" :class="collapsed && 'lg:opacity-0'">Customer dashboard</span>
      </NuxtLink>
    </template>
    <slot />
  </AppShell>
</template>
