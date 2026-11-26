# Vehicle detail visual review

The approved Open Road vehicle detail direction uses light surfaces, navy
text and restrained blue accents. At desktop widths, the gallery and
specifications occupy the left column, while the asking price, offer panel
and payment estimator occupy an independent right column; the offer-to-
estimator gap measured 24px. The stacked layout presents the back link,
vehicle title and type, gallery, offer experience, specifications and
estimator in that order. Only one responsive specifications instance is
visible and exposed to accessibility APIs at a time.

Browser verification covered single- and multiple-image galleries,
deterministic thumbnail order, absent and missing images, selection and
recovery. Blocked image requests used to exercise failed-image recovery were
simulated network failures. A separate instrumented Inertia visit preserved
the same gallery component instance while its image collection changed; the
selection reset to the first new image. Secure image serving and authenticated
owner access to an isolated deleted listing and image were also checked.

The guest, unverified user, eligible verified buyer, existing-offer buyer and
owner states were reviewed. An unverified owner received the owner state,
confirming precedence for that overlap. Genuine isolated submissions checked
offer persistence and notification relationships, duplicate prevention,
validation including the CA$1 and CA$20,000,000 boundaries, and processing
feedback. Processing was also observed with an intercepted request held before
it reached the server. The estimator used the approved 2.5% and 48-month
defaults, supported 12- to 84-month terms, valid draft or asking-price basis,
and whole-dollar CAD formatting. Representative calculations were compared
with an independent oracle, including CA$986 per month for CA$45,000 at
2.5% over 48 months.

A backend correction normalizes validated offer amounts before notification
creation, restoring numeric JSON amounts for numeric-string browser input.
Focused tests asserted the persisted JSON type, invalid-value rejection,
duplicate protection and notification timing; a genuine isolated submission
confirmed the corrected payload. A later focus correction returns keyboard
focus to the invalid amount field after a validation response. Repeated
keyboard checks at 1440 × 900, 390 × 844 and 320 × 568 confirmed the next Tab
reaches Submit offer while processing safeguards remain intact.

Accessibility and responsive review sampled keyboard navigation, focus
outlines, headings and landmarks, accessible names, gallery pressed states,
validation associations and the Chromium accessibility tree. Representative
contrast measurements included 17.85:1 for primary text on white, 4.76:1 for
muted specification text, 5.90:1 for validation error text and 6.70:1 for
primary button text. At a 320px viewport, sampled gallery thumbnails measured
approximately 83 × 53px and offer and estimator controls were at least 44px
high. Normal-size layouts were reviewed down to 320px; a CA$20,000,000 draft
and its estimator values remained readable. See [accessibility issues](accessibility-issues.md)
for unresolved findings and verification gaps.

The browser environment used isolated SQLite, storage, sessions, cache and
array mail; network-level outbound denial was not enforced. SQLite browser
checks do not establish MariaDB concurrency guarantees. No Vue component test
harness was configured, and no actual screen-reader testing, actual browser
zoom or genuine text-only resizing was performed. Sampled accessibility
checks do not establish formal WCAG 2.2 AA compliance. Successful submission
was not repeated after the final focus-only correction. Comprehensive Stage
5.7 validation remains outstanding.
