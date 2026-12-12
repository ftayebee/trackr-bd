<!-- Mark: browser hits converge on one first-party server node and leave as one clean server-side stream. Follows the theme. -->
<template>
  <svg viewBox="0 0 32 32" fill="none" aria-hidden="true" focusable="false" class="logo">
    <rect width="32" height="32" rx="8" class="logo-tile" />
    <path d="M6 9.5c5 0 5 6.5 9 6.5M6 22.5c5 0 5-6.5 9-6.5" class="logo-in" stroke-width="1.8" stroke-linecap="round" />
    <path d="M16 16h9" class="logo-out" stroke-width="1.8" stroke-linecap="round" />
    <circle cx="15.5" cy="16" r="2.8" class="logo-node" stroke-width="1.8" />
    <circle cx="25.5" cy="16" r="1.7" class="logo-dot" />
  </svg>
</template>

<style scoped>
/* Brand (landing) colours by default; the console theme recolours the tile. */
.logo-tile { fill: #0f131b; stroke: #2b3543; }
.logo-in { stroke: #c8f560; }
.logo-out, .logo-node { stroke: #4fd8ff; }
.logo-node { fill: #0f131b; }
.logo-dot { fill: #4fd8ff; }
:global(html.console.theme-light) .logo-tile, :global(html.console.theme-light) .logo-node { fill: #101828; stroke: #101828; }
:global(html.console.theme-light) .logo-node { stroke: #4fd8ff; }
</style>
