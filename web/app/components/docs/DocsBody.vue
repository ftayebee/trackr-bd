<script setup lang="ts">
import { Info } from 'lucide-vue-next'
import { parseDocBody } from '~/utils/doc-body'
import { headingsOf } from '~/utils/docs-nav'

/** A docs step body (see utils/doc-body.ts), rendered as text: no v-html. */
const props = defineProps<{ body: string }>()
/** The blocks, each heading with the id "On this page" links to. */
const blocks = computed(() => {
  const ids = headingsOf(props.body).map(h => h.id)
  return parseDocBody(props.body).map(b => ({ ...b, id: b.type === 'h' ? ids.shift() : undefined }))
})
</script>

<template>
  <div class="doc-body space-y-4 break-words text-base leading-relaxed text-muted">
    <template v-for="(b, i) in blocks" :key="i">
      <h2 v-if="b.type === 'h'" :id="b.id" class="scroll-mt-20 pt-6 font-display text-xl font-semibold text-fg sm:text-2xl">
        <template v-for="(s, j) in b.text" :key="j"><strong v-if="s.bold">{{ s.text }}</strong><template v-else>{{ s.text }}</template></template>
      </h2>
      <p v-else-if="b.type === 'p'">
        <template v-for="(s, j) in b.text" :key="j"><strong v-if="s.bold" class="font-semibold text-fg">{{ s.text }}</strong><template v-else>{{ s.text }}</template></template>
      </p>
      <div v-else-if="b.type === 'note'" role="note" class="flex gap-3 rounded-xl border border-signal/25 bg-accent/10 px-4 py-3.5 text-[15px] text-fg">
        <Info :size="18" class="mt-[3px] shrink-0 text-signal" aria-hidden="true" />
        <p class="min-w-0">
          <template v-for="(s, j) in b.text" :key="j"><strong v-if="s.bold">{{ s.text }}</strong><template v-else>{{ s.text }}</template></template>
        </p>
      </div>
      <component :is="b.type" v-else class="space-y-2 pl-5" :class="b.type === 'ol' ? 'list-decimal marker:font-semibold marker:text-fg' : 'list-disc marker:text-signal'">
        <li v-for="(item, j) in b.items" :key="j" class="pl-1">
          <template v-for="(s, k) in item" :key="k"><strong v-if="s.bold" class="font-semibold text-fg">{{ s.text }}</strong><template v-else>{{ s.text }}</template></template>
        </li>
      </component>
    </template>
  </div>
</template>
