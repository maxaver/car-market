# Authentication and notification visual review

Stage 8 redesigned sign-in, registration, email verification, and
notifications using the approved Open Road light theme and semantic design
tokens. The responsive layouts retain the shared header. Sign-in and
registration use centered forms with integrated password visibility controls;
verification uses a desktop card and a borderless mobile layout. Notifications
present read and unread states explicitly.

## Interaction verification

Isolated browser review sampled desktop and mobile layouts, sign-in and
registration validation and focus recovery, independent password visibility
controls, and duplicate-submission prevention. Verification checks covered
resend success, an actual HTTP 429 throttle response and a successful retry,
signed-link verification, and rejection of a signed-link identity mismatch.
Network failures and request latency were simulated at the browser level;
the throttle and successful resend responses came from the application.

Notification checks covered read and unread states, manual mark-as-read,
queued actions and the shared unread badge, pagination and marking an unread
notification on page two. Navigation to a notification destination was checked
without implicitly marking the notification read.

## Resolved findings

- S8.5B-01: stale verification-email success feedback was corrected locally
  without modifying the shared layout.
- S8.5C-01: notification presentation contract tests depended on whether an
  asset manifest existed. The tests now supply the dynamically resolved
  Inertia asset version.

## Automated verification

In Stage 8.6A, the literal `composer ci:check` passed with exit status 0.
The configured PHP suite passed 341 tests and 2,155 assertions, with no failures
or skips; Pint passed 88 files, PHPStan passed at level 7, frontend format and
lint checks passed, and all four JavaScript payment tests passed with no
failures or skips. Whitespace verification also passed.

Separately, the Vue/TypeScript check, production build, Wayfinder generation,
and asset validation passed; the manifest contained 44 entries. The build
reported the existing optional `fontaine` fallback warning. These results are
from Stage 8.6A and were not rerun for this documentation update.

## Accessibility and verification limitations

Representative Playwright keyboard traversal sampled all four pages, visible
focus indicators, and scoped validation focus recovery. This automated sampling
does not establish physical-keyboard verification. Comprehensive screen-reader
verification remains deferred. Optional invalid or missing notification
timestamp payload verification was not run, and cancellation after server-side
persistence remains unverified because of harness timing limitations.

Application-wide accessibility and responsive-polish findings remain open; see
[accessibility issues](accessibility-issues.md). These scoped checks do not
establish formal WCAG 2.2 AA compliance.
