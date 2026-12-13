<script setup lang="ts">
import { parseDocBody } from '~/utils/doc-body'

/** A docs step body (see utils/doc-body.ts), rendered as text: no v-html. */
const props = defineProps<{ body: string }>()
const blocks = computed(() => parseDocBody(props.body))
</script>

<template>
  <div class="doc-body space-y-4 text-[15px] leading-relaxed text-muted">
    <template v-for="(b, i) in blocks" :key="i">
      <h2 v-if="b.type === 'h'" class="pt-4 font-display text-xl font-semibold text-fg">
        <template v-for="(s, j) in b.text" :key="j"><strong v-if="s.bold">{{ s.text }}</strong><template v-else>{{ s.text }}</template></template>
      </h2>
      <p v-else-if="b.type === 'p'">
        <template v-for="(s, j) in b.text" :key="j"><strong v-if="s.bold" class="font-semibold text-fg">{{ s.text }}</strong><template v-else>{{ s.text }}</template></template>
      </p>
      <p v-else-if="b.type === 'note'" class="rounded-xl border border-signal/25 bg-accent/10 px-4 py-3 text-sm text-fg">
        <template v-for="(s, j) in b.text" :key="j"><strong v-if="s.bold">{{ s.text }}</strong><template v-else>{{ s.text }}</template></template>
      </p>
      <component :is="b.type" v-else class="space-y-2 pl-5" :class="b.type === 'ol' ? 'list-decimal marker:font-semibold marker:text-fg' : 'list-disc marker:text-signal'">
        <li v-for="(item, j) in b.items" :key="j" class="pl-1">
          <template v-for="(s, k) in item" :key="k"><strong v-if="s.bold" class="font-semibold text-fg">{{ s.text }}</strong><template v-else>{{ s.text }}</template></template>
        </li>
      </component>
    </template>
  </div>
</template>
