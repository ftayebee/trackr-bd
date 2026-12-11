import type { Ref } from 'vue'

export function onClickOutside(target: Ref<HTMLElement | undefined>, handler: () => void) {
  const listener = (e: MouseEvent) => {
    if (target.value && !target.value.contains(e.target as Node)) handler()
  }
  onMounted(() => document.addEventListener('mousedown', listener))
  onBeforeUnmount(() => document.removeEventListener('mousedown', listener))
}
