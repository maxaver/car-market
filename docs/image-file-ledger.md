# Image storage operations

Uploads validate the complete batch and hold a shared filesystem lock while
creating unique local files exclusively and attaching all image records in a
transaction. The transaction rechecks the seller, vehicle and photograph count
and returns the vehicle to pending once. Failed uploads clean up only files
created by that request when database state and file identity make deletion
safe. An uncertain commit outcome retains the files.

Image deletion removes the database reference and updates moderation in one
transaction. After commit, cleanup acquires the exclusive filesystem lock and
checks all image references on the primary database before removing a trusted
local file. Shared references, including those of deleted vehicles, are kept.
Cleanup is best effort; a lock, filesystem or database failure leaves the file.
Unexpected termination can leave orphan files. There is no reconciliation
command or automated cleanup schedule. Investigate exceptional storage
inconsistencies manually, with current database and storage backups, before
considering any file removal.

All writers and cleanup processes must use the same trusted local public disk
and shared lock inode. The lock is advisory; other writers or database imports
that bypass this protocol invalidate its protection. Before enabling image
changes, provision `.car-image-maintenance.lock` once in the public disk root
using exclusive creation on the final shared volume. Write its `device:inode`
identity followed by a newline, restrict ownership and permissions, and verify
cross-process locking. Stop writers before provisioning. Never recreate or
replace a live lock; missing, unsafe or replaced locks require investigation.
Ensure storage directories are trusted, prevent raw public storage access, and
coordinate database and volume backups.

Stage 6 can use the same file handling while creating a pending vehicle and all
its one to five image records in one transaction. An uncertain outcome retains
files rather than risking an attached image.
