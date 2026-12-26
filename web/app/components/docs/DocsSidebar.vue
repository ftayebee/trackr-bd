<script setup lang="ts">
import { ChevronDown, Search } from 'lucide-vue-next'
import { DOC_STEPS } from '~/data/docs/steps'
import { filterSteps, groupSteps } from '~/utils/docs-nav'

/** The docs menu: a search box and the steps by group. Below lg it folds behind a "Menu" button. */
const props = defineProps<{ current?: string }>()
const { t } = useI18n()
const localePath = useLocalePath()

const open = ref(false)
const query = ref('')
const texts = computed(() => Object.fromEntries(DOC_STEPS.map(s => [s.key, `${t(`docs.steps.${s.key}.title`)} ${t(`docs.steps.${s.key}.summary`)}`])))
const groups = computed(() => groupSteps(filterSteps(DOC_STEPS, texts.value, query.value)))
const here = computed(() => t(props.current ? `docs.steps.${props.current}.title` : 'docs.title'))
</script>

<template>
  <nav :aria-label="t('docs.menu')" data-testid="docs-menu">
    <button
      type="button"
      class="flex w-full items-center gap-3 rounded-xl border border-line bg-surface px-4 py-3 text-left text-sm transition-colors hover:border-line-2 motion-reduce:transition-none lg:hidden"
      :aria-expanded="open"
      aria-controls="docs-menu-panel"
      @click="open = !open"
    >
      <span class="shrink-0 font-semibold text-fg">{{ t('header.menuTitle') }}</span>
      <span class="min-w-0 flex-1 truncate text-muted">{{ here }}</span>
      <ChevronDown :size="18" class="shrink-0 text-muted transition-transform motion-reduce:transition-none" :class="open && 'rotate-180'" aria-hidden="true" />
    </button>

    <div id="docs-menu-panel" class="max-lg:mt-2 max-lg:rounded-xl max-lg:border max-lg:border-line max-lg:bg-surface max-lg:p-4 lg:block" :class="!open && 'hidden'">
      <div class="relative">
        <Search :size="16" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted" aria-hidden="true" />
        <input
          v-model="query"
          type="search"
          class="input pl-9 max-lg:text-base"
          :placeholder="t('docs.search')"
          :aria-label="t('docs.search')"
          autocomplete="off"
          @keydown.esc="query = ''"
        >
      </div>
      <p role="status" class="text-sm text-muted" :class="!groups.length && 'mt-4'">{{ groups.length ? '' : t('docs.noResults') }}</p>

      <NuxtLink
        :to="localePath('/docs')"
        class="mt-5 block rounded-lg px-2 py-1.5 font-display text-sm font-semibold transition-colors hover:text-signal motion-reduce:transition-none"
        :class="current ? 'text-fg' : 'bg-accent/15 text-signal'"
        :aria-current="current ? undefined : 'page'"
        @click="open = false"
      >{{ t('docs.title') }}</NuxtLink>

      <div v-for="g in groups" :key="g.group" class="mt-5">
        <p :id="`docs-menu-${g.group}`" class="px-2 text-[11px] font-semibold uppercase tracking-[0.08em] text-muted">{{ t(`docs.groups.${g.group}`) }}</p>
        <ul class="mt-1.5 space-y-0.5" :aria-labelledby="`docs-menu-${g.group}`">
          <li v-for="s in g.steps" :key="s.key">
            <NuxtLink
              :to="localePath(`/docs/${s.slug}`)"
              class="flex gap-2 rounded-lg px-2 py-1.5 text-sm transition-colors motion-reduce:transition-none"
              :class="s.key === current ? 'bg-accent/15 font-medium text-signal' : 'text-muted hover:bg-surface-2 hover:text-fg'"
              :aria-current="s.key === current ? 'page' : undefined"
              @click="open = false"
            >
              <span class="w-4 shrink-0 tabular-nums">{{ DOC_STEPS.indexOf(s) + 1 }}</span>
              <span class="min-w-0">{{ t(`docs.steps.${s.key}.title`) }}</span>
            </NuxtLink>
          </li>
        </ul>
      </div>
    </div>
  </nav>
</template>
