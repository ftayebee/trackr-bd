<script setup lang="ts">
import { Activity, Boxes, CreditCard, Plus, ShieldCheck, UserRound, Users } from 'lucide-vue-next'
import type { ShellNavSection } from '~/components/app/AppShell.vue'

const auth = useAuth()
const route = useRoute()
const platform = usePlatform()
const { resend, sending } = useVerificationResend()
onMounted(() => platform.load())

const sections = computed<ShellNavSection[]>(() => [
  {
    items: [
      { to: '/app', label: 'Containers', icon: Boxes, match: p => p === '/app' || p.startsWith('/app/containers') },
      { to: '/app/activity', label: 'Activity', icon: Activity },
      { to: '/app/team', label: 'Team', icon: Users },
      ...(auth.canManageBilling ? [{ to: '/app/billing', label: 'Billing', icon: CreditCard }] : []),
      { to: '/app/settings', label: 'Account', icon: UserRound },
    ],
  },
])
</script>

<template>
  <AppShell home="/app" subtitle="Server-side tracking" :sections="sections">
    <template #topbar>
      <NuxtLink v-if="auth.canManageInfra && route.path !== '/app/containers/new'" to="/app/containers/new" class="btn-primary hidden h-10 px-4 md:inline-flex" aria-label="New container">
        <Plus class="size-4" /><span class="hidden xl:inline">New container</span>
      </NuxtLink>
      <AppWorkspaceSwitcher class="hidden md:block" />
    </template>
    <template #sidebar-bottom="{ collapsed }">
      <NuxtLink v-if="auth.user?.is_admin" to="/admin" :title="collapsed ? 'Admin console' : undefined" class="flex h-10 items-center gap-3 rounded-xl px-3 text-[13px] text-brand-50/75 transition hover:bg-white/10 hover:text-white">
        <ShieldCheck class="size-[18px] shrink-0" />
        <span class="truncate transition-opacity" :class="collapsed && 'lg:opacity-0'">Admin console</span>
      </NuxtLink>
    </template>
    <template #banners>
      <div v-if="platform.info.value?.maintenance.enabled && platform.info.value.maintenance.message" class="mb-6 rounded-2xl border border-warn/30 bg-warn/10 px-4 py-3 text-sm font-medium text-warn" role="status">
        {{ platform.info.value.maintenance.message }}
      </div>
      <div v-if="auth.user?.needs_verification && !auth.user.intended_plan" class="mb-6 flex flex-wrap items-center gap-3 rounded-2xl border border-warn/30 bg-warn/10 px-4 py-3 text-sm" role="status">
        <p class="min-w-0 flex-1 text-fg">
          Check your inbox to verify <strong class="font-semibold">{{ auth.user.email }}</strong>. You can create containers once it's verified.
        </p>
        <button class="btn-ghost h-9 px-3 text-xs" :disabled="sending" @click="resend"><UiSpinner v-if="sending" /> Resend email</button>
      </div>
      <div v-if="auth.workspace?.suspended" class="mb-6 rounded-2xl border border-bad/30 bg-bad/10 px-4 py-3 text-sm text-bad" role="alert">
        <p class="font-semibold">This workspace is suspended.</p>
        <p class="mt-0.5 text-bad/90">{{ auth.workspace.suspended_reason }} Your containers are stopped and changes are turned off. Contact support to restore it.</p>
      </div>
    </template>
    <slot />
  </AppShell>
</template>
