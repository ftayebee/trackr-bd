/** The subset of vue-i18n's `t` the landing data modules need. Components pass `useI18n().t`; tests pass a stub. */
export type Translate = (key: string, params?: Record<string, unknown>) => string
