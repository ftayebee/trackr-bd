import type { Ref } from 'vue'

/** Moves the keyboard into a dialog's content when it opens, and back to where it was when it closes. */
export function useDialogFocus(open: Ref<boolean>, content: Ref<HTMLElement | undefined>) {
  let before: HTMLElement | null = null
  watch(open, async (on) => {
    if (on) {
      before = document.activeElement as HTMLElement | null
      await nextTick()
      content.value?.focus({ preventScroll: true })
    } else if (before?.isConnected) {
      before.focus({ preventScroll: true })
    }
  })
}
