<script setup lang="ts">
const tabs = [
  { id: 'containers', label: 'Containers' },
  { id: 'domains', label: 'Domains and DNS' },
  { id: 'team', label: 'Team and roles' },
  { id: 'activity', label: 'Activity log' },
  { id: 'logs', label: 'Request logs' },
]

const shots = [
  { id: 'containers', url: 'app.trackr.bd/app', alt: 'Trackr dashboard listing two containers, Example Store (web) and Example Store (landing), with their regions and status.', caption: 'Every container, its region and its state in one list.' },
  { id: 'domains', url: 'app.trackr.bd/app/containers/…', alt: 'Container page for Example Store (landing). The domain track.example.org is flagged Cloudflare proxy on, with the message to switch the record to DNS only, the CNAME record to add, and a Check now button.', caption: 'When a domain is not ready, it says what is wrong and which record to add.' },
  { id: 'team', url: 'app.trackr.bd/app/team', alt: 'Team page listing five members with the roles owner, admin, developer, billing and viewer.', caption: 'Five roles, from owner to read-only viewer.' },
  { id: 'activity', url: 'app.trackr.bd/app/activity', alt: 'Activity log listing who created the workspace, containers and domains, and when.', caption: 'Who changed what, and when.' },
]

const active = ref('containers')
</script>

<template>
  <section id="tour" aria-labelledby="tour-title" class="scroll-mt-20 border-t border-line py-20 sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <LandingSectionHeading id="tour-title" index="06" eyebrow="Product tour" title="Look inside" />

      <div class="mt-12">
        <LandingTabs v-model="active" :tabs="tabs" label="Dashboard screens">
          <template v-for="s in shots" :key="s.id" #[s.id]>
            <LandingBrowserFrame :url="s.url">
              <NuxtPicture
                :src="`/screens/${s.id}.png`"
                format="avif,webp"
                width="1440"
                height="900"
                sizes="sm:100vw lg:1100px"
                loading="lazy"
                :alt="s.alt"
                class="block"
                :img-attrs="{ class: 'block h-auto w-full' }"
              />
            </LandingBrowserFrame>
            <p class="mono mt-3 text-xs text-muted">{{ s.caption }} <span class="text-faint">· example data</span></p>
          </template>
          <template #logs>
            <article class="card max-w-2xl p-6 sm:p-8">
              <p class="mono inline-block rounded-full border border-server/40 bg-server/10 px-2 py-0.5 text-[11px] tracking-wide text-server">coming soon</p>
              <h3 class="mt-4 font-display text-xl font-semibold text-fg">Request logs</h3>
              <p class="mt-2 text-sm leading-relaxed text-muted">A searchable log of the requests your tagging server receives, so you can see what reached it. We will show it here when it ships.</p>
            </article>
          </template>
        </LandingTabs>
      </div>
    </div>
  </section>
</template>
