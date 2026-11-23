# Release contract

This is a proposed Stage 6.3B contract, not an implemented deployment workflow. It must be reviewed and tested locally before any production operation. The descriptor shape is defined by [release-descriptor.schema.json](release-descriptor.schema.json). The activation and first-cutover specifications are in [release-activation.md](release-activation.md) and [release-first-cutover.md](release-first-cutover.md).

## Identity and descriptor

The authoritative release identity is the exact local Docker image ID, not a mutable tag or Git revision. For an image ID `sha256:<64 lowercase hex>`, the release ID is `r-<the same 64 hex characters>`. Resolve tags before preparation, record the platform, retain the image, and verify the actual image ID of each running application container. A registry manifest digest is useful provenance when available, but it is distinct from the platform-specific local image ID. Retain or export the exact image for rollback; recovery after host loss also requires a separately stored image or registry reference and backup plan.

Every descriptor is a JSON object with exactly these required fields:

| Field                           | Contract                                                                                                                                                    |
| ------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `schema`                        | Integer `1`.                                                                                                                                                |
| `release_id`                    | `r-` followed by the image ID's 64 lowercase hex digits.                                                                                                    |
| `image`                         | Object containing exactly the three required fields below.                                                                                                  |
| `image.local_id`                | `sha256:` followed by 64 lowercase hex digits.                                                                                                              |
| `image.platform`                | Docker platform as `os/architecture` or `os/architecture/variant`, lowercase alphanumeric components, with underscores allowed in architecture and variant. |
| `image.registry_digest`         | Registry manifest digest in the same SHA-256 notation, or `null` if unavailable.                                                                            |
| `source_revision`               | Full lowercase 40- or 64-digit Git object ID, or `null` if not established. It is provenance, not image identity.                                           |
| `public_tree_inventory_sha256`  | Lowercase SHA-256 of the canonical public-tree inventory bytes below.                                                                                       |
| `manifest_sha256`               | Lowercase SHA-256 of the exact image-bundled `public/build/manifest.json` bytes.                                                                            |
| `build_output_inventory_sha256` | Lowercase SHA-256 of the canonical build-output inventory bytes below.                                                                                      |
| `prepared_at_utc`               | Valid UTC timestamp in `YYYY-MM-DDTHH:MM:SSZ` form.                                                                                                         |

All fields are required, including fields whose value is `null`; additional fields are rejected. Validate against the schema using a Draft 2020-12 validator with `date-time` format assertion enabled. Schema validation is only the first check: independently require the release ID to match `image.local_id`, verify the image/platform and any registry digest, validate the timestamp as an actual date, and recompute every digest from the artifacts. The schema cannot prove these cross-field or filesystem facts. Keep the descriptor and canonical inventories outside the public tree in a trusted directory; their hashes provide integrity checks, not authentication against a party able to replace both data and metadata.

One release ID identifies one image and its artifact inventories. Once finalized, the descriptor, its inventories, and associated artifacts cannot be replaced with different content under that release ID. A retry must verify and reuse the existing finalized content, including its original `prepared_at_utc`, or fail closed. Never silently modify finalized metadata, including provenance. Reject a descriptor that reuses the ID with a different image, platform, manifest, inventory, or other finalized content.

## Canonical inventories

The public-tree inventory covers every descendant of the image's `public` directory, including `build/manifest.json`, all directories including empty ones, and every regular file; the root itself is excluded. The build-output inventory covers every regular file below `public/build`, except exactly `manifest.json` at that root; directories are excluded. Paths in both inventories are relative to their respective root directories and use `/` separators. The descriptor and inventory files themselves are outside those trees and excluded.

Reject symlinks, special files, invalid UTF-8 paths, duplicate paths, absolute paths, backslashes, empty path components, `.` or `..` components, ASCII control characters, and paths starting with a drive prefix. Do not normalize Unicode: compare its original UTF-8 bytes. Apply Stage 6.3A's existing path and source-tree checks as well. Reject publication paths that the serving configuration cannot safely expose, including PHP-like and hidden path components; the precise allowlist must be tested against actual Vite outputs before implementation.

The canonical encoding is a UTF-8 JSON array with no byte-order mark, whitespace, or trailing newline. Sort records by the unsigned bytes of the UTF-8 path. A directory record is `["relative/path","directory",null]`; a file record is `["relative/path","file","<lowercase SHA-256 of file bytes>"]`. Serialize strings with literal UTF-8 characters, escaping only `"` as `\"` and `\` as `\\`; controls are rejected as above. Use literal JSON `null`. Hash these exact bytes with SHA-256 and encode the result in lowercase hexadecimal. For example, an empty inventory is exactly `[]`, whose SHA-256 is `4f53cda18c2baa0c0354bb5f9a3ecbe5ed12ab4d8e11ba873c2f11161202b945`.

This is a new contract; Stage 6.3A currently compares its own in-memory inventories and does not produce these canonical files. Before deployment automation relies on canonical inventory digests, test independent implementations with shared vectors covering:

- Non-ASCII UTF-8 filenames and bytewise sorting.
- Quotation-mark escaping in JSON strings.
- Rejection of backslashes in paths.
- Empty directories.
- Empty inventory encoding and its SHA-256 digest.

## Preparation, binding, and publication

Keep [Stage 6.3A](asset-preparation.md) unchanged and wrap it in a future Stage 6.3B process. Prepare from the exact resolved image with its image-bundled application and public tree visible, never with the legacy public volume mounted over the source. Preserve Stage 6.3A's source and staged validation, path and symlink checks, source/stage inventory comparison, preparation lock, same-filesystem final rename, and conflict rejection. Use a dedicated trusted staging directory outside the application tree and outside any live public directory or production volume, consistent with the existing preparation instructions. How the completed tree is safely transferred into the future release store without weakening those guarantees must be designed and tested; do not reinterpret the existing warning as approval to write to a production volume.

Independently compare the completed public tree and manifest to the exact source image, verify required Vite entries and references, generate both canonical inventories, and validate the descriptor. A release becomes eligible for activation only after its immutable image, completed prepared tree, descriptor, and all publishable build outputs are verified together. A tag, matching revision, or filesystem rename alone cannot establish application-level consistency.

PHP reads `public/build/manifest.json` from its own image, without the legacy `public_assets` mount. The manifest belongs to the release-specific public-tree inventory for integrity verification, but Nginx must not make it publicly accessible, and the shared append-only build-output store must exclude it. A paired Nginx serves that release's other public files from its matching read-only tree. Nginx serves `/build/` outputs from the shared store and must return a static 404 for absent files, not fall back to PHP. Preserve existing `/storage` restrictions, deny unsafe paths and directory listings, and test the actual FastCGI path and each Nginx location's precedence.

Publish every regular build output except the manifest, including lazy chunks and other files that may be requested by a browser. Never overwrite an existing URL: accept an existing file only if its bytes match, and fail closed on different bytes or a file/directory conflict. Stage a new file on the destination filesystem, verify and flush it, install it atomically without replacement, then flush the parent directory. Validate safe path traversal, file types, URL mapping and permissions. Atomic file publication does not synchronize PHP workers or traffic.

Keep outputs from both current and previous releases through activation and rollback. No automatic deletion is part of this phase. A later, separately reviewed cleanup must hold the deployment lock and define retention, protected releases, disk monitoring, and interruption recovery. A finite retention window cannot protect indefinitely open browser tabs; files already removed by legacy publication cannot be recovered by this contract.

## Compatibility prerequisites

The image and manifest must match the paired Nginx tree; older browser pages must still be able to fetch retained outputs. That does not guarantee old JavaScript can safely call a changed server. Review Laravel routes, generated URLs, request/response contracts, and Inertia navigation and versioning across releases. The installed Inertia middleware normally hashes the manifest but may instead hash a configured asset URL; its version check applies to Inertia GET requests. Test the actual production settings and decide whether an explicit release version is needed.

Both releases must be compatible with the database schema, session and cache stores, application key and cookies, uploaded files, queued jobs, and persisted data for the rollback window. Confirm production settings rather than relying on repository defaults. No deployment or rollback may implicitly migrate, reverse migrations, restore a database, or erase data. A code rollback does not undo writes made by the new release; incompatible changes need a separate approved plan.
