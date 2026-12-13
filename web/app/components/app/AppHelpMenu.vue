<script setup lang="ts">
import { BookOpen, CircleHelp, Mail, MessageCircle } from 'lucide-vue-next'
import { supportLinks } from '~/utils/support'

/** The top bar's Help button: the setup guide, email support and WhatsApp (when set in admin). */
const platform = usePlatform()
onMounted(() => platform.load())
const links = computed(() => supportLinks(platform.info.value?.company))

const open = ref(false)
const root = ref<HTMLElement>()
onClickOutside(root, () => { open.value = false })
</script>

<template>
  <div ref="root" class="relative">
    <button
      class="grid size-10 place-items-center rounded-xl text-muted transition-colors hover:bg-surface-2 hover:text-fg"
      aria-label="Help" title="Help" :aria-expanded="open" aria-haspopup="menu" @click="open = !open"
    >
      <CircleHelp class="size-[19px]" />
    </button>
    <div v-if="open" class="pop absolute right-0 top-full z-50 mt-2 w-64 p-1.5" role="menu" @click="open = false">
      <p class="px-3 pb-1.5 pt-1 text-xs font-semibold uppercase tracking-wide text-faint">Help</p>
      <a :href="links.docs" target="_blank" rel="noopener" class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm hover:bg-surface-2" role="menuitem">
        <BookOpen class="size-4 text-faint" />Setup guide
      </a>
      <a v-if="links.email" :href="links.email" class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm hover:bg-surface-2" role="menuitem">
        <Mail class="size-4 text-faint" />Email support
      </a>
      <a v-if="links.whatsapp" :href="links.whatsapp" target="_blank" rel="noopener" class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm hover:bg-surface-2" role="menuitem">
        <MessageCircle class="size-4 text-faint" />WhatsApp support
      </a>
    </div>
  </div>
</template>
