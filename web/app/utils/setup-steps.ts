import { DOC_STEPS, type DocStepKey, docsPath } from '~/data/docs/steps'
import type { Container } from '~/utils/types'

/** Steps the customer ticks; must match ContainerController::SETUP_MANUAL_STEPS. */
export const SETUP_MANUAL_STEPS = ['server_url', 'meta', 'test'] as const
export type ManualStep = typeof SETUP_MANUAL_STEPS[number]

export interface SetupStep {
  key: DocStepKey
  title: string
  done: boolean
  /** Ticks itself from the container's state; false = the customer ticks it. */
  auto: boolean
  docs: string
}

const TITLES: Record<DocStepKey, string> = {
  gtm_server: 'Create a GTM server container',
  container: 'Create your Trackr container',
  domain: 'Connect your own subdomain',
  server_url: 'Point GTM at your subdomain',
  meta: 'Add Meta (Facebook) Conversions API',
  install: 'Install on your website',
  test: 'Test and go live',
}

/** The container page's setup checklist, in the same order as the docs. */
export function setupSteps(c: Container): SetupStep[] {
  const progress = c.setup_progress ?? {}
  const auto: Partial<Record<DocStepKey, boolean>> = {
    gtm_server: c.has_config,
    container: true,
    domain: (c.domains ?? []).some(d => d.kind === 'custom' && d.status === 'active'),
    install: !!c.first_request_at,
  }
  return DOC_STEPS.map(({ key }) => {
    const isAuto = key in auto
    return {
      key,
      title: TITLES[key],
      done: isAuto ? !!auto[key] : !!progress[key as ManualStep],
      auto: isAuto,
      docs: docsPath(key),
    }
  })
}
