# Seller vehicle forms and photo-management visual review

Stage 7 implements vehicle creation, vehicle editing, and photo management in
`resources/js/pages/Seller/Create.vue`, `resources/js/pages/Seller/Edit.vue`,
`resources/js/pages/Seller/CarImage/Create.vue`, and the shared seller-specific
`resources/js/pages/Seller/Components/VehicleForm.vue`. The existing backend
routes, validation, authorization, image storage, secure image-serving
endpoint, redirects, and vehicle lifecycle rules remain unchanged. Images are
added after vehicle creation.

The approved Open Road direction uses light surfaces, restrained navy and blue,
and a narrower desktop form container. Vehicle details use two columns where
space permits and one on narrow screens. Editing shows a stable text-only
vehicle identity. Both forms place the primary action before Cancel at every
width so visual and keyboard order match. Photo management uses native file
selection, a responsive gallery, the existing seller confirmation dialog, and
guidance that the earliest remaining uploaded photo is used on listing cards.
Server validation remains authoritative; no photo reordering or cover selection
was added.

## Visual and functional verification

Stage 7.4 reviewed creation, editing, and photo management at 1440 × 900,
768 × 1024, 390 × 844, and 320 × 800 in isolated Chromium. The three pages
were captured at each width; normal-size page content showed no measured
horizontal overflow. The user reports that ChatGPT independently reviewed and
approved seven supplied Stage 7.4 screenshots, with the misleading file-size
presentation requiring correction. The user subsequently reports that ChatGPT
independently reviewed and approved all five supplied Stage 7.5B regression
screenshots. Screenshots establish the reviewed appearance, not functional or
accessibility compliance.

Real isolated application requests exercised creation and editing, including
zero prices and validation focus; JPEG and PNG uploads, batches of five and
additional batches; indexed upload errors and retry; secure image URLs;
representative-image changes; deletion; and representative seller lifecycle and
ownership restrictions. The user reported passing the physical-keyboard
checklist for the forms, file controls, and photo-deletion dialog. Controlled
request timing showed edit-form processing and indeterminate upload processing.
HTTP 413, network failure, deletion failure, and missing-image recovery were
sampled using simulated browser failures, not actual server fault injection.
The error-flash redirect simulation did not reach a verifiable state. Source
inspection and existing backend tests provide additional evidence but do not
replace browser interaction tests.

## Resolved: S7.4-01 selected-file size

A 5,128,611-byte file was displayed as `4.9 MB` although it exceeded the
server's 5,000 KB limit. Laravel calculates uploaded-file size as bytes divided
by 1,024, so 5,120,000 bytes is the exact permitted boundary. The corrected
formatter displays KB consistently and uses `>5,000 KB` when rounding would
otherwise conceal a value immediately above the limit. Fourteen formatter-level
boundary cases passed. In the rendered isolated application, 5,120,000 bytes
displayed as `5,000 KB` and was accepted; 5,120,001 bytes displayed as
`>5,000 KB` and was rejected. A 5,128,611-byte JPEG displayed as `5,008.4 KB`;
a mixed batch was retained after rejection, the oversized file was removed,
and retry succeeded with an updated gallery count and secure image rendering.
The corrected regression screenshots received independent visual approval. The
finding is resolved and verified.

## Quality checks and limitations

Stage 7.3 focused backend regression passed 151 tests and 893 assertions. In
Stage 7.5C, the literal `composer ci:check` passed in an isolated copy: the
configured frontend check, four payment tests, check-only Pint, PHPStan level 7,
and the full configured PHP suite of 327 tests and 2,080 assertions passed.
The separate Vue type check passed. A production Vite Plus build and the
repository's asset-manifest validator passed; the build reported the existing
optional `fontaine` fallback warning. The PHP suite does not directly test the
new Vue interactions.

Determinate upload percentage, the post-transfer `Finishing upload…` state, and
the error-flash redirect simulation remain unverified. Actual Nginx HTTP 413
reproduction and actual storage-failure injection remain deferred. The user
accepted the Stage 7 scope and documenting these limitations rather than adding
fault-injection infrastructure. Comprehensive screen-reader testing, actual
200% and 400% browser zoom, genuine text-only resizing, and comprehensive
target-spacing verification remain deferred. GitHub Actions and MariaDB
concurrency verification remain pending final integration. WCAG 2.2 AA is a
target; these checks do not establish compliance.

## Environment and evidence

Browser verification used disposable application copies, isolated SQLite
databases, image storage, sessions, cache, and synthetic fixtures. Browser
requests were restricted to the review origin. Disposable builds ran without
container networking; the browser application server's outbound network access
was not independently denied. Disposable application resources were removed,
and development business data and frontend assets were preserved.

Stage 7.4 evidence is under `/tmp/car-market-stage74-evidence-BXwEZfFK/`,
including `create-desktop.png`, `edit-mobile.png`, and `photos-narrow.png`.
Stage 7.5B evidence is under `/tmp/car-market-stage75b-evidence-3HdjIFK5/`,
including `photos-corrected-oversized-validation.png`,
`photos-size-boundary.png`, `photos-selected-files-desktop.png`,
`photos-selected-files-mobile.png`, and `photos-successful-retry.png`. These
are local temporary evidence locations, not permanent repository assets.
