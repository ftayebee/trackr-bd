<template>
  <div class="relative grid min-h-dvh place-items-center overflow-hidden bg-ink px-4 py-12">
    <div aria-hidden="true" class="pointer-events-none absolute inset-0 auth-grid" />
    <div class="absolute right-4 top-4">
      <UiThemeSwitch />
    </div>
    <div class="relative w-full max-w-[400px]">
      <NuxtLink to="/" class="mb-8 flex items-center justify-center gap-2">
        <AppLogo class="h-7 w-7" />
        <span class="text-lg font-semibold tracking-tight">Trackr</span>
      </NuxtLink>
      <slot />
    </div>
  </div>
</template>

<style scoped>
.auth-grid {
  background-image:
    linear-gradient(to right, color-mix(in oklab, var(--color-line) 70%, transparent) 1px, transparent 1px),
    linear-gradient(to bottom, color-mix(in oklab, var(--color-line) 70%, transparent) 1px, transparent 1px);
  background-size: 44px 44px;
  mask-image: radial-gradient(ellipse at 50% 35%, black 10%, transparent 65%);
}
</style>
