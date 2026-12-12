// The production server reads PORT; the child process LHCI starts inherits this.
process.env.PORT = '3100'
process.env.NITRO_PORT = '3100'

module.exports = {
  ci: {
    collect: {
      startServerCommand: 'node .output/server/index.mjs',
      startServerReadyPattern: 'Listening',
      // Both languages of the landing page; every assertion applies to each.
      url: ['http://localhost:3100/', 'http://localhost:3100/bn'],
      numberOfRuns: 3,
      settings: { chromeFlags: process.env.CI ? '--headless=new --no-sandbox' : '--headless=new' },
    },
    assert: {
      // Judge the median of the 3 runs, not the best one (LHCI's default is 'optimistic').
      aggregationMethod: 'median-run',
      assertions: {
        'categories:performance': ['error', { minScore: 0.9 }],
        'categories:accessibility': ['error', { minScore: 1 }],
        'categories:seo': ['error', { minScore: 1 }],
        'cumulative-layout-shift': ['error', { maxNumericValue: 0.05 }],
        'largest-contentful-paint': ['error', { maxNumericValue: 2500 }],
        'total-blocking-time': ['error', { maxNumericValue: 200 }],
      },
    },
    upload: { target: 'filesystem', outputDir: '.lighthouseci' },
  },
}
