# Accessibility issues

## Signed-in mobile header overflows with enlarged text

At a 320 CSS pixel viewport with the root text size set to 200%, the
signed-in shared header's menu control extends beyond the viewport. The
homepage content itself fits. Review the shared header separately and
verify the guest, unverified and verified states at enlarged text sizes.

## Guest header overflows with enlarged text

At a 320 CSS pixel viewport with the root font size set to 200%, the
catalogue main area measured 320px, while the overall document measured
approximately 425px. The guest shared-header Menu control extended beyond
the viewport. The signed-in header finding above remains deferred.

## Catalogue price wraps with enlarged text

In the final narrow-screen capture with simulated 200% root font size, the
first vehicle's $45,000 price wraps onto two lines, leaving its last zero on
the second line. The normal-size catalogue layouts received visual approval.

## Validation limitations and deferral

Simulated root-font enlargement is not equivalent to actual browser zoom or
text-only enlargement. Actual browser zoom, text-only enlargement, and
screen-reader testing remain unverified; these checks do not establish WCAG
2.2 AA compliance. The user approved deferring these findings to a dedicated
final accessibility review before production deployment.
