# Release activation and rollback specification

This document specifies a proposed workflow. No controller, Caddy configuration, slot layout, or recovery mechanism described here is implemented by this phase. Follow the [release contract](release-contract.md); first production migration has additional requirements in [release-first-cutover.md](release-first-cutover.md). Production changes require explicit approval.

## Slots and assumptions

Use two paired application/Nginx slots, blue and green. Each PHP container runs an exact immutable image and reads its bundled manifest; its paired Nginx serves the matching read-only public tree and the shared append-only build outputs. Both slots use the existing database and car-image storage, with independently verified identities. Only the selected Nginx is publicly routed. Candidate Nginx is reachable only through a verified loopback endpoint. Proposed distinct loopback ports and service/network names are implementation choices to test, not current infrastructure.

The current production Compose instead mounts `public_assets` over the app's `/var/www/public`, masking its image-bundled files, and its `assets` service clears that live volume. Neither behavior is a safe release activation mechanism. Do not run that publisher. Preserve existing named volumes, the `/storage` denial, image-serving authorization, and existing application behavior. A switchable filesystem entry alone cannot synchronize image selection, PHP workers, Nginx and Caddy.

The user supplied that Caddy is systemd-managed, reads `/etc/caddy/Caddyfile`, and serves both `car-market.maver.ca` and `http://155.138.159.233` through `127.0.0.1:8081`. Its production file has not been inspected in this repository. The proposed design assumes both endpoints can be gated and independently checked; this and any other ingress must be verified before cutover.

## Lock and durable state

Use a stable root-controlled host lock file with an exclusive OS advisory lock. Every preparation, publication, activation, rollback, recovery, and eventual cleanup operation must honor the same lock. Hold it from the initial state inspection until completion or a safe stop. Do not unlink or replace the lock file to break a lock. Manage child-process lifetime and lock inheritance explicitly: after a controller crash, a new lock holder must identify any surviving child or side effect before proceeding. Stage 6.3A's destination lock remains in force but covers only preparation.

Use a root-controlled durable journal containing a schema version, unique operation ID, phase, previous and candidate slot/release/image identities, desired gate and upstream, configuration digest, and update time. Record intent before each external side effect and observed completion after independent verification. Write a temporary journal on the same filesystem, flush it, atomically rename it, and flush its directory. Keep a previous valid record or durable history. A journal records intent and observations; it cannot prove the current Docker or Caddy state. The exact filesystem and durability behavior need integration testing.

## Caddy maintenance and reboot design

Prefer a stable main Caddyfile with a deployment-specific imported file containing complete site definitions for both endpoints. Replace only the root-controlled imported file when switching between maintenance and normal routing, while validating a complete staged configuration that uses the exact proposed import. Preserve TLS and existing site behavior. This is a **provisional design**: test Caddy import resolution, candidate validation without changing live imports, file ownership, atomic replacement, reload failure, and both site addresses against the actual host configuration before selecting it. If it cannot be validated reliably, use reviewed complete Caddyfile candidates instead. Initial addition of an import itself needs an approved, validated configuration change.

Maintenance must respond directly with HTTP 503 and an appropriate `Retry-After` for both endpoints and all methods; it must not proxy requests to either slot. No public bypass is allowed. Generate and validate the complete effective candidate with the same Caddy binary and adapter; save the prior known-good configuration; durably install the candidate; reload; then independently probe both endpoints and inspect effective state. Never assume a successful file write or reload command proves both routes are gated. If reload fails or results are unclear, the persisted and running configurations may differ: do not mutate slots until reconciled.

Persist maintenance **before** altering an active slot. Caddy is reported not to use `--resume`, so its configured startup file and imports determine restart behavior; verify this and systemd ordering in an isolated rehearsal. If Caddy starts before the selected Docker slot is ready, a normal configuration may return 502/503 until the slot is ready. It must not route to a different or unverified release. Do not claim automatic maintenance-on-boot or readiness ordering until implemented and tested. For an interrupted gated deployment, persisted maintenance must load on reboot; after the candidate has passed all checks, persisting a normal candidate route is allowed only when that route remains safe if reboot occurs immediately. A failure to restore a healthy service needs operator intervention.

## Activation states

Every state transition holds the host lock, records intent, performs the action, verifies it, and records the observation. A failure does not advance the state. Readiness checks use a protected or loopback path and must not assume an ordinary GET is free of writes; session creation and application behavior may change state.

| State                | Preconditions and completion                                                                                                                                                                                                                         |
| -------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `STABLE`             | Independently establish the running slot, exact image ID, matching release metadata, Caddy routes, and known-good fallback.                                                                                                                          |
| `PREPARING`          | Resolve the immutable image; run unchanged Stage 6.3A through a wrapper; verify source, staged public tree, manifest, descriptor and image binding. Existing traffic is unchanged.                                                                   |
| `PUBLISHED`          | Verify collision-free publication of all build outputs, with both current and candidate assets retained.                                                                                                                                             |
| `CANDIDATE_READY`    | Start the inactive pair and verify its actual image ID, mounts, PHP/Nginx pairing, manifest digest, capacity, `/up`, a rendered Inertia page, representative referenced and lazy assets, and safe dependency readiness. `/up` alone is insufficient. |
| `GATE_INTENT`        | Validate and durably install maintenance configuration; reload Caddy; independently verify both public endpoints return maintenance.                                                                                                                 |
| `GATED`              | Stop admitting public work. Observe and drain existing Caddy/Nginx/PHP requests and any applicable workers. Maintenance alone does not drain in-flight requests.                                                                                     |
| `DRAINED`            | Record that a tested drain criterion passed. If it cannot be demonstrated, remain gated or follow an explicitly approved timeout/interruption policy; a timed-out write may have committed.                                                          |
| `SWITCH_INTENT`      | Record intended candidate slot, retain the previous slot, recheck candidate readiness and configuration, and run protected proxy-path checks if a safe local-only mechanism exists.                                                                  |
| `CANDIDATE_VERIFIED` | Candidate and retained outputs are ready for a reboot or public reopening. No public route may select it earlier.                                                                                                                                    |
| `OPEN_INTENT`        | Validate and durably install the normal candidate route; reload; verify both public endpoints, release identity, rendered page and representative static outputs. A reload failure or ambiguous result triggers reconciliation, not a blind retry.   |
| `STABLE`             | Record the candidate as current only after public checks. Keep the previous slot, exact image, release tree and outputs for the agreed rollback period.                                                                                              |

The design uses a short maintenance window for reliability. It does not promise that all clients see uninterrupted responses, that old JavaScript is compatible with changed application behavior, or that a failed request did not mutate data.

## Rollback

Acquire the same lock and reconcile the journal with actual running containers, image IDs, mounts, effective Caddy routing and both public responses. Validate, persist and reload maintenance, independently verify it on both endpoints, then drain candidate work. Verify the prior exact image, descriptor, tree, retained outputs, health and compatibility with current database and persisted data. Start or check the previous pair, validate and install its normal routing, reload, verify both endpoints, and journal the result. Retain candidate outputs because browsers may have received its pages.

If the prior code is incompatible with writes already made by the candidate, do not reopen it automatically. Rollback changes code and routing only; it never reverses writes or runs migrations, database restores, destructive cleanup, or other database operations. Remain in maintenance pending an approved recovery plan.

## Crash recovery and manual intervention

On restart, obtain the deployment lock, check surviving child processes, validate the journal, and compare it with actual image IDs, slot mounts, descriptors, Caddy's on-disk and effective configuration, and public responses. Never infer live state solely from the last journal entry.

- Before verified maintenance, leave the known-good public slot in place; discard or resume only verified candidate work.
- When maintenance is verified or persisted during an interrupted transition, keep or re-establish it. Prefer restoration of the verified previous slot unless an operator chooses a reviewed continuation.
- After normal candidate configuration is installed, determine what actually serves traffic; verify it or gate and roll back. A reboot may already have loaded the on-disk configuration.
- A failed validation or reload, unknown gate state, mismatched journal and containers, unverified drain, conflicting asset path, insufficient disk or memory, unhealthy slots, missing fallback, or incompatible data requires a safe stop and operator diagnosis. If maintenance cannot be established, do not make further slot changes.

Test failures and process death at every journal boundary, as well as host reboot, Caddy-first startup, and partial publication, in disposable local infrastructure before use. Exact recovery and timeout policy remain implementation decisions requiring review.
