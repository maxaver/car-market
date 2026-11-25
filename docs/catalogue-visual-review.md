# Catalogue visual review

The user approved the combined Open Road Catalogue direction and granted
final manual visual approval of the implemented catalogue at 1440 × 900,
768 × 1024, 390 × 844, and 320 × 844 pixels. The approved design uses
photography-first cards with 16:10 image areas; three desktop columns, two
tablet columns, and one mobile column; persistent price-filter labels;
result ranges and named pagination; distinct empty catalogue, no-matching,
and out-of-range presentations; and a fallback for missing or failed images.
The representative image is the lowest remaining image-record ID. Desktop
vehicle titles are 20px and monthly estimates use muted text.

Stage 4.6 browser review observed guest access, catalogue and detail
navigation, price filtering and normalization, browser history, pagination,
empty-result and out-of-range recovery, and scroll preservation on existing
local data. Measured photo and fallback boxes retained a 16:10 ratio. A
blocked image request was a simulated network failure, not a missing-file
integration test. Keyboard tab traversal, focus outlines, a card's Enter
activation, headings, labels, pagination semantics, and the live status were
inspected; this was not screen-reader testing. Existing automated SQLite
regression tests cover representative-image selection, a single image query
for ten cars, visibility, filtering, pagination, and empty-state data.

Measured contrast ratios were 17.06:1 for heading and supporting text on the
canvas; 17.85:1 for vehicle titles and prices on white; 4.76:1 for vehicle
types and estimates on white; 4.55:1 for fallback text on the canvas; 6.70:1
for white text on the primary blue and for blue focus color against white; and
4.76:1 for muted input boundaries against white. These measurements do not
establish WCAG 2.2 AA compliance.

A temporary isolated application was configured with separate SQLite, image
storage, sessions, cache, mail, and queue settings. Its container-only port
was unreachable from the browser host; no fixture records were created and
temporary resources were removed. Existing development business data and
vehicle-image files were preserved. Normal framework-managed session
persistence was authorized during Stage 4.6.

Remaining browser verification includes a genuinely empty catalogue, extreme
vehicle names, the maximum supported price and large payment estimates, wide
and tall source images, and image-failure state reset on component reuse. The
actual MariaDB representative-image query count, image transfer sizes,
complete keyboard activation, actual browser zoom, text-only enlargement, and
screen-reader testing also remain unverified. Simulated 200% root-font
scaling exposed shared-header overflow and price wrapping, documented in
`docs/accessibility-issues.md`; the user approved deferring these findings to
a final accessibility review before production deployment.

Review captures are stored locally under the Git-ignored
`.impeccable/review/catalogue-stage-4-6/` directory. Impeccable's installed
first-viewport review requires an HTML entry and cannot capture the pinned
Vue entry; the known incompatibility was not retried. Manual visual approval
is not an automated Impeccable approval receipt.
