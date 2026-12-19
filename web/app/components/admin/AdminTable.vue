<script setup lang="ts" generic="T extends Record<string, any>">
import type { PageMeta } from '~/composables/useAdminList'

defineProps<{
  columns: { key: string, label: string, class?: string }[]
  rows: T[]
  meta?: PageMeta | null
  loading?: boolean
  empty?: string
  rowTo?: (row: T) => string
}>()
const emit = defineEmits<{ page: [page: number] }>()
</script>

<template>
  <div class="card overflow-hidden">
    <div class="relative overflow-x-auto">
      <table class="w-full text-left text-sm">
        <thead class="border-b border-line bg-surface-2/70">
          <tr>
            <th v-for="c in columns" :key="c.key" class="th-label h-10 whitespace-nowrap px-4 text-left" :class="c.class">{{ c.label }}</th>
          </tr>
        </thead>
        <tbody :class="{ 'opacity-50': loading }">
          <tr v-if="!rows.length">
            <td :colspan="columns.length" class="px-4 py-10 text-center text-muted">
              {{ loading ? 'Loading…' : (empty ?? 'Nothing here.') }}
            </td>
          </tr>
          <tr
            v-for="(row, i) in rows" :key="row.id ?? i"
            class="row-hover border-b border-line/60 transition-colors last:border-0"
            :class="rowTo ? 'cursor-pointer' : ''"
            @click="rowTo && navigateTo(rowTo(row))"
          >
            <td v-for="c in columns" :key="c.key" class="px-4 py-3 align-middle" :class="c.class">
              <slot :name="`cell-${c.key}`" :row="row">{{ row[c.key] ?? '—' }}</slot>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <div v-if="meta && meta.last_page > 1" class="flex items-center justify-between border-t border-line px-4 py-3 text-[13px] text-muted">
      <span>{{ meta.from }}–{{ meta.to }} of {{ meta.total }}</span>
      <div class="flex gap-2">
        <button class="btn-ghost h-8 px-3 text-[13px]" :disabled="meta.current_page <= 1" @click="emit('page', meta.current_page - 1)">Previous</button>
        <button class="btn-ghost h-8 px-3 text-[13px]" :disabled="meta.current_page >= meta.last_page" @click="emit('page', meta.current_page + 1)">Next</button>
      </div>
    </div>
  </div>
</template>
