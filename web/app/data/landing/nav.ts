/**
 * The site header's dropdown groups (SiteHeader.vue, NavMenu.vue). Labels and hints are messages:
 * `header.menu.<group>.title` and `header.menu.<group>.items.<id>.{label,hint}`.
 */
export type NavTarget =
  /** A section of the landing page, by its element id. */
  | { section: string }
  /** A localised page, optionally with a #hash. */
  | { path: string }
  /** A file to download, the same in every language. */
  | { href: string }

export type NavIcon = 'route' | 'dashboard' | 'dns' | 'plug' | 'scale' | 'columns' | 'table' | 'book' | 'download' | 'help'

export interface NavItem { id: string, to: NavTarget, icon: NavIcon }
export interface NavGroup { id: 'product' | 'compare' | 'resources', items: NavItem[] }

export const NAV: NavGroup[] = [
  {
    id: 'product',
    items: [
      { id: 'journey', to: { section: 'journey' }, icon: 'route' },
      { id: 'tour', to: { section: 'tour' }, icon: 'dashboard' },
      { id: 'dns', to: { section: 'dns' }, icon: 'dns' },
      { id: 'wordpress', to: { section: 'wordpress' }, icon: 'plug' },
    ],
  },
  {
    id: 'compare',
    items: [
      { id: 'vs-stape', to: { path: '/pricing#vs-stape' }, icon: 'scale' },
      { id: 'matrix', to: { path: '/pricing#matrix' }, icon: 'columns' },
      { id: 'compare', to: { section: 'compare' }, icon: 'table' },
    ],
  },
  {
    id: 'resources',
    items: [
      { id: 'docs', to: { path: '/docs' }, icon: 'book' },
      { id: 'plugin', to: { href: '/downloads/trackr-bd.zip' }, icon: 'download' },
      { id: 'faq', to: { section: 'faq' }, icon: 'help' },
    ],
  },
]
