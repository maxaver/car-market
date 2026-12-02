# Accessibility issues

The early observations below are retained as historical context. See the Stage 9
dispositions for the accepted corrections and remaining verification gaps.

## Signed-in mobile header overflows with enlarged text

At a 320 CSS pixel viewport with the root text size set to 200%, the
signed-in shared header's menu control extends beyond the viewport. The
homepage content itself fits. Review the shared header separately and
verify the guest, unverified and verified states at enlarged text sizes.
Stage 5 detail-page review reproduced the overflow for signed-in and guest
users: at a 320px viewport with a 200% root font size, the document measured
approximately 425px wide.

## Guest header overflows with enlarged text

At a 320 CSS pixel viewport with the root font size set to 200%, the
catalogue main area measured 320px, while the overall document measured
approximately 425px. The guest shared-header Menu control extended beyond
the viewport. The signed-in header finding above remains deferred.

## Catalogue price wraps with enlarged text

In the final narrow-screen capture with simulated 200% root font size, the
first vehicle's $45,000 price wraps onto two lines, leaving its last zero on
the second line. The normal-size catalogue layouts received visual approval.

## Inertia destination focus requires investigation

In sampled keyboard navigation from vehicle detail, focus rested on the
document body after navigation to the catalogue, sign-in, account creation
and verification pages. Review application-wide destination focus management
separately; these observations do not by themselves establish a defect.

## Resolved: offer validation focus

Disabling the focused submit button while an offer was processing moved focus
to the document body. The offer form now restores focus to the invalid amount
input after the relevant validation response and Vue DOM update. Keyboard
checks passed at 1440 × 900, 390 × 844 and 320 × 568: the next Tab reached
Submit offer, and repeated invalid submissions restored focus again. Processing
feedback and disabled repeat-submission safeguards remained intact.

## Stage 7 seller form and photo-management observations

The Stage 7 isolated browser review sampled field labels, required and invalid
states, error associations, validation focus, and photo-control names. The
user reported passing the physical-keyboard checklist for the forms and the
photo-deletion dialog. Sampled error text on white measured 6.42:1 and primary
button text measured 6.70:1; sampled input and submit controls were 44px high.
These observations are limited to the sampled states and do not establish
WCAG 2.2 AA compliance. See [seller form visual review](seller-form-visual-review.md)
for the scope and remaining upload-state verification limitations.

## Stage 8 authentication and notification observations

Representative Playwright keyboard traversal sampled the four redesigned
pages, visible focus indicators, and validation focus recovery. These checks do
not establish physical-keyboard or comprehensive screen-reader verification.
See the [authentication and notification visual review](auth-notification-visual-review.md)
for the scope and remaining verification limitations. Comprehensive interactive
target spacing remains unverified.

## Validation limitations and deferral

Simulated root-font enlargement is not equivalent to actual browser zoom or
genuine text-only resizing. Earlier reviews deferred actual browser zoom,
text-only resizing and screen-reader testing. Subsequent owner-reported manual zoom checks cover selected flows only;
native text-only resizing and comprehensive screen-reader testing remain
unverified. These checks do not establish WCAG 2.2 AA compliance.

## Stage 9 finding dispositions

The original priorities are retained alongside the later accepted reassessments.
The corrections are accepted; their targeted verification is not exhaustive.
See the [application accessibility review](application-accessibility-review.md).

- **S9.1-01 — Header responsiveness (P1 originally; reassessed P2):** The
  header overflowed narrow viewports with enlarged root text. Responsive header
  wrapping was corrected. Automated viewport samples and an owner-reported
  manual review showed improvement; complete text-clipping, overlap and zoom
  coverage remains unverified.
- **S9.1-02 — Catalogue prices (P2 originally; reassessed P3):** Prices wrapped
  poorly at enlarged text sizes. Card price and estimate wrapping was corrected.
  Automated samples passed and the owner reported the extreme price and estimate
  readable without clipping. Long words and numbers can still wrap across lines
  at narrow widths with enlarged root text.
- **S9.1-03 — Navigation focus (P1 originally; reassessed P2):** Sampled
  Inertia visits and filters could leave focus on the body; that alone was not
  proof of an accessibility failure. Targeted navigation and filter focus
  handling was added. Sampled automated and owner-reported keyboard flows
  improved; full traversal and screen-reader orientation remain unverified.
- **S9.1-04 — Notification pagination (P1):** Controls overflowed narrow
  viewports and lacked a named landmark. Pagination now wraps within a named
  navigation landmark with descriptive links, current-page semantics and
  noninteractive unavailable controls. Automated and owner-reported keyboard
  samples passed; complete traversal and ellipsis behavior remain unverified.
- **S9.1-05 — Document titles (P2):** Sampled pages used a generic title.
  Page-specific and dynamic titles were added. Direct-page and sampled
  navigation/history checks passed; server-rendered titles were not verified.
- **S9.4B-01 — Single-page notification pagination (P3):** A single page
  showed redundant pagination. The notification page now suppresses it when
  there is only one page. Empty, single-page and multi-page browser samples
  passed after the correction.
