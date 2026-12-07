/**
 * pa11y-ci config - WCAG 2.1 AA guardrail for SAHO (axe engine).
 *
 * Runs against A11Y_BASE_URL (defaults to local DDEV). CI points it at the live
 * site on a schedule, because the build pipeline never boots Drupal - there is
 * no live URL to test inside a PR.
 *
 *   Local: npx pa11y-ci -c tests/a11y/pa11yci.config.cjs
 *   Prod:  A11Y_BASE_URL=https://sahistory.org.za npx pa11y-ci -c tests/a11y/pa11yci.config.cjs
 *
 * The per-URL thresholds are the current axe baseline (+ a small buffer for
 * dynamic blocks). They are a RATCHET: they freeze the legacy a11y backlog so it
 * cannot grow, and any NEW regression above the baseline fails the run. Lower
 * them as legacy issues are fixed. They are not an endorsement of the backlog.
 *
 * levelCapWhenNeedsReview: axe marks a node "needs review" when it cannot
 * compute contrast at all (glyphs such as the nav caret and table tick, text
 * over the header's pseudo-element rule). pa11y counts those as errors by
 * default, which buried the real violations under ~30 unmeasurable nodes per
 * page. Capped to warnings, the thresholds count confirmed violations only
 * (measured 2026-12-07 on prod: 4 / 0 / 0 / 0 / 2 / 0).
 */
const base = process.env.A11Y_BASE_URL || 'https://sahistory-web.ddev.site';

const targets = [
  { path: '/', threshold: 8 },
  { path: '/politics-society', threshold: 2 },
  { path: '/biographies', threshold: 2 },
  { path: '/people/dr-abdullah-abdurahman', threshold: 2 },
  { path: '/article/cradle-humankind', threshold: 4 },
  { path: '/node/37872', threshold: 2 },
];

module.exports = {
  defaults: {
    standard: 'WCAG2AA',
    runners: ['axe'],
    levelCapWhenNeedsReview: 'warning',
    timeout: 60000,
    chromeLaunchConfig: {
      ignoreHTTPSErrors: true,
      args: ['--no-sandbox', '--disable-setuid-sandbox'],
    },
  },
  urls: targets.map((t) => ({ url: `${base}${t.path}`, threshold: t.threshold })),
};
