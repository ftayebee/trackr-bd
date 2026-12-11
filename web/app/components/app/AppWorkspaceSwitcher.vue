<script setup lang="ts">
const auth = useAuth()
const toast = useToast()
const open = ref(false)
const creating = ref(false)
const newName = ref('')
const busy = ref(false)
const root = ref<HTMLElement>()

onClickOutside(root, () => { open.value = false; creating.value = false })

async function pick(id: string) {
  open.value = false
  if (id === auth.workspace?.id) return
  await auth.switchWorkspace(id)
  await navigateTo('/app')
}

async function create() {
  if (!newName.value.trim()) return
  busy.value = true
  try {
    const res = await api<{ data: { id: string } }>('/api/v1/workspaces', { method: 'POST', body: { name: newName.value.trim() } })
    await auth.switchWorkspace(res.data.id)
    await auth.fetchMe()
    toast.ok('Workspace created')
    newName.value = ''
    creating.value = false
    open.value = false
    await navigateTo('/app')
  } catch (e) {
    toast.bad(toApiError(e).message)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div ref="root" class="relative">
    <button
      class="flex w-full items-center gap-2.5 rounded-lg border border-line bg-surface px-3 py-2 text-left transition hover:border-line-2"
      :aria-expanded="open" aria-haspopup="listbox" @click="open = !open"
    >
      <span class="grid h-6 w-6 shrink-0 place-items-center rounded-md bg-server/15 text-[11px] font-bold text-server">
        {{ auth.workspace?.name?.slice(0, 1).toUpperCase() }}
      </span>
      <span class="min-w-0 flex-1">
        <span class="block truncate text-sm">{{ auth.workspace?.name }}</span>
        <span class="block text-[11px] capitalize text-faint">{{ auth.role }}</span>
      </span>
      <svg viewBox="0 0 20 20" class="h-4 w-4 text-faint" fill="currentColor"><path d="M10 3 6 7h8l-4-4Zm0 14 4-4H6l4 4Z" /></svg>
    </button>
    <div v-if="open" class="absolute inset-x-0 top-full z-50 mt-1.5 overflow-hidden rounded-lg border border-line-2 bg-surface-2 shadow-2xl shadow-black/50">
      <ul role="listbox" class="max-h-64 overflow-auto py-1">
        <li v-for="w in auth.workspaces" :key="w.id">
          <button class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm hover:bg-line/60" :aria-selected="w.id === auth.workspace?.id" role="option" @click="pick(w.id)">
            <span class="min-w-0 flex-1 truncate">{{ w.name }}</span>
            <span v-if="w.id === auth.workspace?.id" class="h-1.5 w-1.5 rounded-full bg-signal" />
          </button>
        </li>
      </ul>
      <div class="border-t border-line p-2">
        <form v-if="creating" class="flex gap-1.5" @submit.prevent="create">
          <input v-model="newName" class="input py-1.5 text-xs" placeholder="Workspace name" maxlength="80" autofocus>
          <button class="btn-primary px-2.5 py-1.5 text-xs" :disabled="busy">Add</button>
        </form>
        <button v-else class="w-full rounded-md px-2 py-1.5 text-left text-xs text-muted hover:bg-line/60 hover:text-fg" @click="creating = true">
          + New workspace
        </button>
      </div>
    </div>
  </div>
</template>
