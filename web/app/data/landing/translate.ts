/** The subset of vue-i18n's `t` the landing data modules need. Components pass `useI18n().t`; tests pass a stub. */
export type Translate = (key: string, params?: Record<string, unknown>) => string

/** "a, b or c" in the current language. */
export function listOr(t: Translate, items: readonly string[]): string {
  if (items.length < 2) return items[0] ?? ''
  return t('common.listOr', { head: items.slice(0, -1).join(', '), last: items[items.length - 1] })
}
