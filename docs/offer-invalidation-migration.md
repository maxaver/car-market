# Offer invalidation migration

The offer invalidation migration adds a nullable invalidation timestamp and a
virtual uniqueness slot. A non-invalidated offer occupies slot `1`; an
invalidated historical offer has a null slot. The replacement unique index is
created and inspected before the old unique pair index is removed. Both
foreign keys are checked before that removal. The generated slot is not an
application-controlled value.

The down migration refuses to proceed if any car/bidder pair has multiple
records or any offer has been invalidated. When both checks pass, it creates
and verifies the original unique pair index before removing the replacement
index and columns. A schema rollback does not by itself make an older
application safe to run: older code does not enforce moderation eligibility or
permanent invalidation.

MariaDB DDL can commit independently, so an error partway through the migration
may leave a partial schema even if the migration is reported as failed. Stop
writers and inspect the actual columns, generated expression, both indexes,
foreign keys, and migration record before choosing a reviewed recovery. Do not
blindly rerun or roll back, remove uniqueness protection, or delete offer
history. If the old pair index has not been removed, it continues to protect
against duplicates; if it has been removed, verify the replacement protection
before resuming writes. Recovery and application activation require their own
authorization.

SQLite migration and rollback tests do not establish MariaDB behavior. Verify
the migration, partial-DDL recovery, generated expression, foreign keys, and
concurrency separately in the approved disposable MariaDB environment before
any release decision.
