# First production cutover specification

This is a proposed runbook for review, not authorization or an executable deployment procedure. Do not access the VPS or change production as part of Stage 6.3B.1. Explicit approval is required before inspecting production, modifying production configuration or services, deploying, or performing database operations; destructive database operations need their own explicit approval. Rehearse all steps with disposable local resources first.

## Reported baseline and unresolved comparison

The user supplied the following production baseline; it has not been independently verified in this repository:

| Item                         | Reported value                                                                                 |
| ---------------------------- | ---------------------------------------------------------------------------------------------- |
| MariaDB volume               | `car-market-production_mysql_data`                                                             |
| Car image volume             | `car-market-production_car_storage`                                                            |
| Legacy public volume         | `car-market-production_public_assets`                                                          |
| Running application image ID | `sha256:8c9fa520b75fd633474e88419a2e6745821542b5d6127cfe073dfdccc6f69f7d`                      |
| Live Vite manifest SHA-256   | `36fd96a9b0b8855003cb16402019150888356f4da9a3ba6aa8f876db41f03310`                             |
| Public routes                | `car-market.maver.ca` and `http://155.138.159.233`, both reported to proxy to `127.0.0.1:8081` |
| Available resources          | Approximately 1.3 GiB RAM and 36 GB disk; availability changes with workload.                  |

**The image-bundled manifest has not been inspected. Its comparison with the live manifest is not yet completed.** The current Compose app mounts the legacy public volume over `/var/www/public`, hiding the image-bundled public tree. A matching manifest alone would not prove every public file or the application state matches; compare full inventories as well.

## Preconditions and inventory

After explicit authorization, identify the running container's actual immutable image ID and platform, existing Compose project and exact named volume identities, mounts, Nginx/PHP pairing, Caddy configuration and both public routes. Compute the live manifest digest from the mounted tree and independently obtain the image-bundled manifest and public-tree inventory from the exact image without mounting the live public volume over it. Compare both manifests and complete public inventories; record discrepancies and avoid exposing secrets.

Preserve all three named volumes and verify that revised Compose definitions refer to those exact existing database and car-storage volumes. Do not create replacement empty volumes, remove or clear any volume, run migrations, or run the existing destructive `assets` service. Retain/export the current exact image and record the legacy container configuration and a known-good Caddy configuration. Ensure a separately approved backup and recovery plan exists for persistent data; keeping a running container is not a backup.

Verify available memory, disk, loopback ports, platform, filesystem behavior, health probes, session/cache/queue settings, application key continuity, workers and any additional ingress. Establish data and schema compatibility with both candidate and fallback. Confirm that a timed drain and both-route maintenance checks work in rehearsal.

## Import and candidate preparation

Under the future host deployment lock, inventory surviving regular files in the legacy volume's `build` tree, excluding its root manifest. Import them into the new append-only store using the path, collision, verification and atomic no-overwrite rules in the [release contract](release-contract.md). Reject and investigate unsafe paths, symlinks, special files, or conflicting contents. Preserve the legacy volume untouched. Outputs already deleted from it cannot be recovered by this import.

Prepare the first new release from its exact immutable image in isolated staging using unchanged Stage 6.3A, then independently verify its public tree, manifest, descriptor, and published outputs. Start its separate PHP/Nginx pair with the real persistent data identities, but with no public route. Verify image ID, manifest binding, mounts, paired FastCGI path, safe readiness checks, rendered pages, assets, and private-only access before entering maintenance. Checks against real production data require explicit approval and must be designed to avoid unintended writes.

## Activation and emergency fallback

Follow the gated, journaled sequence in [release-activation.md](release-activation.md): validate and persist maintenance for both public endpoints, reload and independently verify it, drain in-flight requests and relevant workers, recheck the candidate, then validate and activate its normal route. Verify both public endpoints and surviving legacy asset URLs. Preserve the legacy containers, exact image, public volume and known-good Caddy configuration for the agreed emergency fallback period.

If the legacy image and mounted public tree differ, or their comparison remains unverified, restoring the legacy stack restores only its previously observed arrangement. It is not a proven image/asset match. Record the discrepancy and require explicit acceptance of this limitation before the first cutover; a fallback must also remain compatible with data written by the new release. Re-enter maintenance and drain before returning to it. Do not assume a rollback reverses database writes.

Do not delete legacy assets, stop the fallback permanently, or perform cleanup as an implicit part of cutover. Define and separately approve retention and cleanup after the new process has been exercised and reviewed.
