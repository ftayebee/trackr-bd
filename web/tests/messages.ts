// Locale messages for tests, read as plain JSON, and a `t` that interpolates them like vue-i18n does for the
// `{name}` placeholders the landing messages use (they use no other message syntax).
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import type { Translate } from '../app/data/landing/translate'

type Tree = { [key: string]: string | Tree }

const dir = join(dirname(fileURLToPath(import.meta.url)), '..', 'i18n', 'locales')
const load = (code: string): Tree => JSON.parse(readFileSync(join(dir, `${code}.json`), 'utf-8'))

export const LOCALES = ['en', 'bn'] as const
export type Locale = (typeof LOCALES)[number]
export const MESSAGES: Record<Locale, Tree> = { en: load('en'), bn: load('bn') }

/** Every leaf as [dotted key, value]. */
export function flatten(tree: Tree, prefix = ''): [string, string][] {
  return Object.entries(tree).flatMap(([k, v]) =>
    typeof v === 'string' ? [[`${prefix}${k}`, v] as [string, string]] : flatten(v, `${prefix}${k}.`))
}

export function makeT(locale: Locale): Translate {
  const flat = new Map(flatten(MESSAGES[locale]))
  return (key, params = {}) => {
    const message = flat.get(key)
    if (message === undefined) throw new Error(`Missing message ${locale}:${key}`)
    return message.replace(/\{(\w+)\}/g, (_, name: string) => {
      if (!(name in params)) throw new Error(`Missing param ${name} for ${locale}:${key}`)
      return String(params[name])
    })
  }
}

/** The landing page's path in each language. */
export const PATHS: Record<Locale, string> = { en: '/', bn: '/bn' }
