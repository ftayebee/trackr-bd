<template>
  <div class="relative grid min-h-dvh place-items-center overflow-hidden bg-ink px-4 py-12">
    <div aria-hidden="true" class="pointer-events-none absolute inset-0">
      <div class="absolute -top-40 left-1/2 h-[520px] w-[820px] -translate-x-1/2 rounded-full bg-signal/[0.07] blur-3xl" />
      <div class="absolute inset-0 bg-[linear-gradient(to_right,#1f273322_1px,transparent_1px),linear-gradient(to_bottom,#1f273322_1px,transparent_1px)] bg-[size:48px_48px] [mask-image:radial-gradient(ellipse_at_center,black_30%,transparent_75%)]" />
    </div>
    <div class="relative w-full max-w-[420px]">
      <NuxtLink to="/" class="mb-8 flex items-center justify-center gap-2.5">
        <AppLogo class="h-8 w-8" />
        <span class="font-display text-xl font-semibold tracking-tight">Trackr</span>
      </NuxtLink>
      <slot />
    </div>
  </div>
</template>
