<script setup lang="ts">
import { Building2, Check, ChevronDown } from 'lucide-vue-next'

/**
 * The workspace in use, and a way to switch for someone who is also a member of other people's workspaces.
 * An account has one workspace of its own (its plan belongs to it), so there is nothing to create here.
 */
const auth = useAuth()
const open = ref(false)
const root = ref<HTMLElement>()
const several = computed(() => auth.workspaces.length > 1)

onClickOutside(root, () => { open.value = false })

async function pick(id: string) {
  open.value = false
  if (id === auth.workspace?.id) return
  await auth.switchWorkspace(id)
  await navigateTo('/app')
}
</script>

<template>
  <div ref="root" class="relative">
    <button
      v-if="several"
      class="flex h-10 items-center gap-2 rounded-xl px-3 text-sm font-medium text-muted transition-colors hover:bg-surface-2 hover:text-fg"
      :title="auth.workspace?.name" :aria-expanded="open" aria-haspopup="listbox" @click="open = !open"
    >
      <Building2 class="size-4 shrink-0 text-signal" />
      <span class="hidden max-w-40 truncate lg:inline">{{ auth.workspace?.name }}</span>
      <ChevronDown class="size-4 shrink-0 text-faint" />
    </button>
    <p v-else class="flex h-10 items-center gap-2 px-3 text-sm font-medium text-muted" :title="auth.workspace?.name" data-testid="workspace-name">
      <Building2 class="size-4 shrink-0 text-signal" />
      <span class="hidden max-w-40 truncate lg:inline">{{ auth.workspace?.name }}</span>
    </p>
    <div v-if="open && several" class="pop absolute right-0 top-full z-50 mt-2 w-64 p-1.5">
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
    </div>
  </div>
</template>
