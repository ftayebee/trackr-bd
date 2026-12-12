<!-- Mark: browser hits converge on one first-party server node and leave as one clean server-side stream.
     `bare` draws only the strokes, in white, for use on a coloured tile. -->
<script setup lang="ts">
defineProps<{ bare?: boolean }>()
</script>

<template>
  <svg viewBox="0 0 32 32" fill="none" aria-hidden="true" focusable="false" :class="bare ? 'logo-bare' : 'logo'">
    <rect v-if="!bare" width="32" height="32" rx="8" class="logo-tile" />
    <path d="M6 9.5c5 0 5 6.5 9 6.5M6 22.5c5 0 5-6.5 9-6.5" class="logo-in" stroke-width="2" stroke-linecap="round" />
    <path d="M16 16h9" class="logo-out" stroke-width="2" stroke-linecap="round" />
    <circle cx="15.5" cy="16" r="2.8" class="logo-node" stroke-width="2" />
    <circle cx="25.5" cy="16" r="1.8" class="logo-dot" />
  </svg>
</template>

<style scoped>
/* Brand (landing) colours. */
.logo .logo-tile { fill: #0f131b; stroke: #2b3543; }
.logo .logo-in { stroke: #c8f560; }
.logo .logo-out, .logo .logo-node { stroke: #4fd8ff; }
.logo .logo-node { fill: #0f131b; }
.logo .logo-dot { fill: #4fd8ff; }
/* Console: teal tile with white strokes. */
:global(html.console) .logo .logo-tile { fill: var(--color-brand-600); stroke: none; }
:global(html.console) .logo .logo-in, :global(html.console) .logo .logo-out, :global(html.console) .logo .logo-node { stroke: #fff; }
:global(html.console) .logo .logo-node { fill: var(--color-brand-600); }
:global(html.console) .logo .logo-dot { fill: #fff; }
.logo-bare .logo-in, .logo-bare .logo-out, .logo-bare .logo-node { stroke: #fff; }
.logo-bare .logo-node { fill: transparent; }
.logo-bare .logo-dot { fill: #fff; }
</style>
