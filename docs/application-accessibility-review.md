# Application accessibility review

## Purpose and scope

Stage 9 addressed application-wide accessibility and responsive findings across
public, authentication, seller and notification flows. WCAG 2.2 AA is the
project's accessibility target; this targeted review is not a conformance
certification.

## Initial findings and corrective implementation

The [issue register](accessibility-issues.md#stage-9-finding-dispositions)
records the original priorities and accepted dispositions. The shared header
was adjusted to wrap on narrow screens, and catalogue cards now allow prices
and monthly estimates to wrap within their containers. Page-specific titles
include vehicle details where applicable.

Notification pagination now wraps within a named navigation landmark. Page
links have descriptive names and identify the current page; unavailable
controls and ellipses are noninteractive. Pagination is suppressed for empty
and single-page notification results. This last condition corrected a redundant
single-page control discovered during regression.

Navigation focus handling targets ordinary full-page Inertia GET visits while
preserving an appropriate visible focus target. Filters preserve state and scroll
and restore focus when needed. Query-only updates, pagination, history,
validation, dialogs and preserved-state interactions are not subject to an
unconditional main-landmark focus override.

## Automated browser verification

Targeted Chromium and Playwright checks sampled guest, verified buyer, seller
and unverified states at viewport widths of 320, 390, 768, 1024 and 1440 CSS
pixels. Samples included notifications, catalogue prices, authenticated pages,
validation, dialogs, filtering and navigation. A 200% root-font override was
sampled at narrow widths; it is an approximation, not actual browser zoom or
native text-only resizing.

Direct-load checks covered 12 page titles and two dynamic vehicle titles, with
sampled authentication and history transitions. After the single-page
pagination correction, empty, single-page and multi-page notification rendering
passed sampled checks. Earlier test-selector failures were followed by
corrected checks; they are not treated as unresolved application defects.
Header, navigation-focus and notification-pagination coverage remained partial,
including complete text clipping, keyboard traversal and ellipsis behavior.

## Manual browser verification

The project owner reported manual review of the header and catalogue at enlarged
browser settings. Ordinary prices and estimates remained readable; the extreme
CA$4,294,967,295 price and CA$94,120,059 monthly estimate were reported visible
without clipping, with the long vehicle title wrapping in its card. Notification
pagination wrapped with visible controls and keyboard focus; Next navigated from
page 7 to page 8, and the unavailable boundary controls behaved correctly.

The owner also reported keyboard navigation between catalogue and detail,
filter application and clearing, and browser-history restoration. Seller
dashboard and offer-history navigation remained usable. In a deletion dialog,
Cancel received initial focus, Escape dismissed the dialog and focus returned
to Delete; deletion was not confirmed. An invalid zero-amount offer was rejected
and focus returned to the amount input without creating a valid offer.

These are owner-reported observations, not independently reproduced automated
results. The original manual screenshots were unavailable to Codex, and exact
zoom and viewport values for these observations were not established.

## Verification environment and integrity

Regression used an isolated disposable application with synthetic accounts,
vehicles and offers, and a disposable SQLite database. Record comparisons
found no unauthorized business mutations. One synthetic notification was
intentionally marked read under authorization; synthetic authentication also
changed permitted remember-token fields. The disposable environment was removed
after verification. Development container metadata and asset hashes were
preserved; development database contents were not independently inspected.

## Accepted evidence limitations

Original content hashes were unavailable for three synthetic image files, and
historical content-hash inventories did not cover every generated asset or the
entire disposable source tree. Attribution of earlier synthetic authentication
timestamp changes remains unresolved. Manual screenshots were unavailable to
Codex, manual zoom and viewport records were incomplete, and cleanup process
inspection had limited visibility into privileged processes. These are evidence
limitations, not additional application defects.

## Remaining accessibility verification

Comprehensive screen-reader testing, native text-only resizing, complete header
text-clipping and overlap coverage, full keyboard traversal and pagination
ellipsis behavior remain unverified. Screen-reader orientation after navigation
and server-rendered document titles also need separate verification. Existing
deferred checks include comprehensive interactive target spacing, contrast,
reduced motion and focus obscuration. Actual zoom and physical-keyboard samples
cover selected flows rather than every page, state or browser.

## Conclusion

The Stage 9 corrective implementation and targeted browser regression are
complete, with the limitations above. Final automated quality gates and the
Stage 9 commit remain pending.
