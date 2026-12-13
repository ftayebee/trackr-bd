import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { compileStyle, parse } from '@vue/compiler-sfc'
import { describe, expect, it } from 'vitest'

// The dark-theme sidebar gradient once compiled to `html.theme-dark { … }`: Vue keeps only
// what is inside :global(), so the rule painted the whole page instead of the sidebar.
describe('AppShell scoped styles', () => {
  const file = resolve(__dirname, '../../app/components/app/AppShell.vue')
  const { descriptor } = parse(readFileSync(file, 'utf8'), { filename: file })
  const css = descriptor.styles
    .map(s => compileStyle({ source: s.content, filename: file, id: 'data-v-test', scoped: s.scoped }).code)
    .join('\n')

  it('applies the dark sidebar gradient to the sidebar only', () => {
    expect(css).toMatch(/html\.theme-dark \.sidebar\[data-v-test\]\s*\{\s*background:/)
  })

  it('never styles the html element itself', () => {
    expect(css).not.toMatch(/(^|\})\s*html(\.[\w-]+)*\s*\{/)
  })
})
