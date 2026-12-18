<script setup lang="ts">
import type { AdminCustomer } from '~/utils/admin-types'

/** Search workspaces by name, owner email or container ID and pick one. */
const picked = defineModel<{ id: string, name: string, email: string | null } | null>({ default: null })
const props = defineProps<{ initial?: string }>()
const q = ref(props.initial ?? '')
const results = ref<AdminCustomer[]>([])
const loading = ref(false)
let timer: ReturnType<typeof setTimeout> | undefined

async function search() {
  const term = q.value.trim()
  if (term.length < 2) { results.value = []; return }
  loading.value = true
  try {
    results.value = (await api<{ data: AdminCustomer[] }>('/api/v1/admin/customers', { query: { q: term } })).data.slice(0, 8)
  } catch { results.value = [] } finally { loading.value = false }
}
watch(q, () => { clearTimeout(timer); timer = setTimeout(search, 250) })
onMounted(search)
</script>

<template>
  <div>
    <div v-if="picked" class="flex items-center justify-between gap-3 rounded-xl border border-signal/40 bg-signal/5 px-4 py-3 text-sm">
      <div>
        <p class="font-medium text-fg">{{ picked.name }}</p>
        <p v-if="picked.email" class="text-xs text-muted">{{ picked.email }}</p>
      </div>
      <button type="button" class="btn-ghost px-2.5 py-1 text-xs" @click="picked = null">Change</button>
    </div>
    <template v-else>
      <input v-model="q" type="search" class="input w-full" placeholder="Workspace name, owner email or container ID" aria-label="Find a customer">
      <ul v-if="results.length" class="mt-2 max-h-64 divide-y divide-line overflow-auto rounded-xl border border-line">
        <li v-for="c in results" :key="c.id">
          <button type="button" class="w-full px-4 py-2.5 text-left text-sm hover:bg-surface-2" @click="picked = { id: c.id, name: c.name, email: c.owner?.email ?? null }">
            <span class="block text-fg">{{ c.name }}</span>
            <span class="block text-xs text-muted">{{ c.owner?.email }}</span>
          </button>
        </li>
      </ul>
      <p v-else-if="loading" class="mt-2 text-xs text-muted">Searching…</p>
      <p v-else-if="q.trim().length >= 2" class="mt-2 text-xs text-muted">No customer matches. They need a Trackr account first: ask them to sign up.</p>
    </template>
  </div>
</template>
