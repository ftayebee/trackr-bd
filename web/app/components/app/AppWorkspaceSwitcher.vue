<script setup lang="ts">
import { Building2, Check, ChevronDown, Plus } from 'lucide-vue-next'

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
      class="flex h-10 items-center gap-2 rounded-xl px-3 text-sm font-medium text-muted transition-colors hover:bg-surface-2 hover:text-fg"
      :title="auth.workspace?.name" :aria-expanded="open" aria-haspopup="listbox" @click="open = !open"
    >
      <Building2 class="size-4 shrink-0 text-signal" />
      <span class="hidden max-w-40 truncate lg:inline">{{ auth.workspace?.name }}</span>
      <ChevronDown class="size-4 shrink-0 text-faint" />
    </button>
    <div v-if="open" class="pop absolute right-0 top-full z-50 mt-2 w-64 p-1.5">
      <p class="label px-3 pb-1 pt-2">Workspace</p>
      <ul role="listbox" class="max-h-64 overflow-auto">
        <li v-for="w in auth.workspaces" :key="w.id">
          <button
            class="flex w-full items-center justify-between gap-2 rounded-lg px-3 py-2 text-left text-sm transition-colors hover:bg-surface-2"
            :class="w.id === auth.workspace?.id && 'font-semibold text-signal'"
            :aria-selected="w.id === auth.workspace?.id" role="option" @click="pick(w.id)"
          >
            <span class="min-w-0 flex-1 truncate">{{ w.name }}</span>
            <Check v-if="w.id === auth.workspace?.id" class="size-4 shrink-0" />
          </button>
        </li>
      </ul>
      <div class="mt-1 border-t border-line p-1.5">
        <form v-if="creating" class="flex gap-1.5" @submit.prevent="create">
          <input v-model="newName" class="input h-9 text-sm" placeholder="Workspace name" maxlength="80" autofocus>
          <button class="btn-primary h-9 px-3 text-xs" :disabled="busy">Add</button>
        </form>
        <button v-else class="flex w-full items-center gap-2 rounded-lg px-2 py-1.5 text-left text-sm text-muted transition-colors hover:bg-surface-2 hover:text-fg" @click="creating = true">
          <Plus class="size-4" /> New workspace
        </button>
      </div>
    </div>
  </div>
</template>
