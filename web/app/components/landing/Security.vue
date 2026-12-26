<script setup lang="ts">
const { t } = useI18n()
// Role names are the dashboard's own identifiers and stay as they are; what each one covers is per language.
const roles = (['owner', 'admin', 'developer', 'billing', 'viewer'] as const).map(name => ({ name, note: t(`security.roles.notes.${name}`) }))
const items = (['twoFactor', 'audit', 'encrypted', 'isolated', 'tls'] as const).map(id => ({
  id,
  title: t(`security.items.${id}.title`),
  body: t(`security.items.${id}.body`),
}))
</script>

<template>
  <section id="security" aria-labelledby="security-title" class="scroll-mt-20 border-t border-line py-20 sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <LandingSectionHeading id="security-title" index="13" :eyebrow="t('security.eyebrow')" :title="t('security.title')" />

      <div class="mt-14 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <article v-for="i in items" :key="i.id" class="card p-6 sm:p-8">
          <h3 class="font-display text-xl font-semibold text-fg">{{ i.title }}</h3>
          <p class="mt-2 text-sm leading-relaxed text-muted">{{ i.body }}</p>
        </article>

        <article class="card p-6 sm:p-8">
          <h3 class="font-display text-xl font-semibold text-fg">{{ t('security.roles.title') }}</h3>
          <p class="mt-2 text-sm leading-relaxed text-muted">{{ t('security.roles.body') }}</p>
          <ul class="mt-5 space-y-1.5">
            <li v-for="r in roles" :key="r.name" class="mono flex items-baseline justify-between gap-3 text-[12px]">
              <span class="rounded border border-line-2 px-1.5 py-0.5 text-fg">{{ r.name }}</span>
              <span class="truncate text-right text-muted">{{ r.note }}</span>
            </li>
          </ul>
        </article>

        <article class="card p-6 sm:col-span-2 sm:p-8 lg:col-span-3">
          <h3 class="font-display text-xl font-semibold text-fg">{{ t('security.regionTitle') }}</h3>
          <p class="mt-2 text-sm leading-relaxed text-muted">{{ t('security.regionNote') }}</p>
        </article>
      </div>
    </div>
  </section>
</template>
