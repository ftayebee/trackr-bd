<script setup lang="ts">
import type { Component } from 'vue'

withDefaults(defineProps<{
  label: string
  value?: string | number | null
  hint?: string
  icon?: Component
  tone?: 'brand' | 'amber' | 'rose' | 'sky' | 'violet'
  to?: string
  loading?: boolean
}>(), { tone: 'brand' })

const tones = {
  brand: 'from-brand-500/15 to-brand-500/0 text-signal',
  amber: 'from-amber-500/15 to-amber-500/0 text-warn',
  rose: 'from-rose-500/15 to-rose-500/0 text-bad',
  sky: 'from-sky-500/15 to-sky-500/0 text-server',
  violet: 'from-violet-500/15 to-violet-500/0 text-violet-500',
}
</script>

<template>
  <component :is="to ? resolveComponent('NuxtLink') : 'div'" :to="to" class="card group block overflow-hidden p-5 transition-shadow duration-300 hover:shadow-[var(--shadow-lift)]">
    <div class="flex items-start justify-between gap-3">
      <p class="label">{{ label }}</p>
      <span v-if="icon" class="grid size-9 shrink-0 place-items-center rounded-xl bg-gradient-to-br transition-transform duration-500 group-hover:-rotate-6 group-hover:scale-110" :class="tones[tone]">
        <component :is="icon" class="size-[18px]" />
      </span>
    </div>
    <div v-if="loading" class="skeleton mt-3 h-8 w-32" />
    <p v-else class="mt-1 font-display text-[26px] font-extrabold leading-tight tracking-tight tabular-nums text-fg">{{ value ?? '—' }}</p>
    <div class="mt-2 text-xs text-muted"><slot>{{ hint }}</slot></div>
  </component>
</template>
