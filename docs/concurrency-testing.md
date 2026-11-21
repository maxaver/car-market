# Disposable MariaDB concurrency infrastructure

This environment is separate from development and production. It uses project
`car-market-concurrency`, the standalone `docker-compose.concurrency.yml`, and
MariaDB **10.8.3**. The fixed Stage 5.2 suite checks InnoDB row-lock contention
and rollback after forced worker termination.

## Prerequisites

- WSL Linux, Python 3 (standard library only), and the Docker Compose plugin supporting
  `config --format json`, `up --wait`, and `bind.create_host_path`.
- A local, rootful Docker daemon at `/var/run/docker.sock`. Remote contexts,
  Docker socket overrides, and running the wrapper as root are deliberately
  unsupported. Run as the repository owner from one WSL distribution per daemon
  and project. Separate distributions or mount namespaces can have separate
  `/tmp` directories even when they share a Docker daemon.
- Existing compatible PHP 8.5 vendor dependencies, including development
  packages. The wrapper never installs or upgrades dependencies. The PHP image
  is built from the existing PHP Dockerfile, copied into a private build context.
- Network access for image pulls/builds and enough Docker memory for MariaDB
  (up to 1 GiB tmpfs) plus PHP/runtime storage. Running services have only an
  internal Docker network.

Use `scripts/concurrency` exclusively. Do not combine this Compose file with the
development/production files, run ordinary `artisan`/Composer setup commands
against it, or use `docker compose exec` to bypass the runner.

## Review before first use

Use these commands to inventory the working tree before refreshing the snapshot.

```bash
git status --short --untracked-files=all
git diff --check HEAD
git diff HEAD -- .gitignore tests/Pest.php
```

Review each non-ignored untracked file listed by `git status`. A comparison such
as `git diff --no-index -- /dev/null scripts/concurrency` returns status 1 when
showing a new file. Keep generated secrets and Docker environment dumps out of
the review and validation records.

## Wrapper lifecycle

`prepare` reads local Docker project metadata, refuses existing project
containers/state, generates credentials, and stages source. The `owner` marker
identifies the checkout. The separate `prepared` marker is published only
after staging and credential generation finish. `up`, `verify`, `migrate`, and
`test` require completed preparation. Fix a failed preparation by reviewing
the state, then using `destroy` if its ownership marker and permissions are
valid. Do not rotate credentials under an existing database.

`up --build` builds only the runner image and starts only the database, waiting up
to 120 seconds for its health check. The health check is a server-liveness check;
the authenticated PHP identity check is the authority for database access.
`verify`, `migrate`, and `test` run a disposable CLI container.
They never start missing dependencies implicitly.

`stop` retains the database container but its tmpfs data is disposable. Do not
expect data to survive stop/restart. `down` removes this project's containers and
network but retains generated files. These commands use inspected resource IDs
and work with missing staged files or secrets. `destroy` additionally removes
only the validated repository-local `.concurrency/` directory. If local
ownership or tree checks fail, the directory is left for review even after
Docker cleanup has completed. Images/build caches and development resources
are retained. No global pruning, forced container removal, database wipe
command, or volume deletion is used.

See [Final validation after approval](#final-validation-after-approval) for the
order to refresh and validate a prepared environment. The wrapper has no
`migrate:fresh`, `db:wipe`, or reset command that can race active workers.

## Isolation and credentials

- Docker scope is fixed with an explicit project, Compose file, empty Compose
  environment file, and local Docker socket. Inherited Compose/Docker/database
  variables are rejected. Subprocesses receive a small environment allowlist.
- Resolved Compose configuration is checked before startup and runner commands.
  Only the two expected services, fixed database identity, internal project
  network, no published ports, no persistent volumes, expected secret mounts,
  read-only source, and expected runtime tmpfs mounts are accepted.
- Existing project containers must have the expected service, working-directory,
  and Compose-file labels. The network must have the expected name and Compose
  project/network labels, use an internal bridge, and have only verified
  attachments. Keep this project name reserved for this repository/environment.
- Before `verify`, `migrate`, or `test` launches a runner, the wrapper checks
  that there is a running database container and that each verified database
  container reports exactly one attachment with the expected network name and
  matching Docker network ID. This is a point-in-time inspection. The lifecycle
  lock serializes wrapper calls, but it cannot prevent another Docker client
  from changing attachments between inspection and runner launch or during a run.
- The runner reaches `concurrency-db:3306` through Docker DNS. It never uses the
  development database's host port. No root password reaches the runner.
- Cryptographically random, independent root/test passwords and an application
  key live under ignored `.concurrency/secrets/` (directories `0700`, files
  `0600`). MariaDB receives passwords through `_FILE` variables and Compose
  secrets. Local Compose secrets are bind-mounted files, not encrypted storage.
- Source and secret mounts use the normal user's UID/GID. Only generated paths
  receive permission changes. Runtime directories are writable tmpfs; source and
  the rest of the runner filesystem are read-only. No development files are
  modified by Laravel or by lifecycle commands.
- Staging explicitly selects application/configuration/resources/routes/tests,
  installed vendor dependencies, migration/factory/seeder directories, the two
  bootstrap PHP files, public index, manifests, Artisan, and runner files. It
  excludes hidden files (including environment files), host storage, Git data,
  bootstrap caches, database files, `auth.json`, and node_modules. Ordinary files
  are staged with mode `0600` and executables with mode `0700`. Staging refuses
  symlinks and special files within the paths selected for copying.
- Preparation snapshots source. To include subsequent edits, stop all workloads,
  destroy, and prepare again. There is no live repository mount.

## Laravel and database guards

The runner accepts exactly `verify`, `migrate`, or `test`, with no arbitrary CLI
arguments. It builds testing settings from fixed values and mounted secrets;
PHP workers may inherit only identical values. Unexpected database URLs,
sockets, SSL variables, application/cache-path overrides, external-service
settings, and PHP ini overrides are refused. The wrapper captures both Docker
output streams and accepts only fixed test results and strictly formatted fixture
identifiers. SQL errors, process output, and grant output are kept from the
operator because they can contain passwords or hashes.

Laravel loads only a generated test environment file under `/tmp`. Existing
configuration cache causes refusal, never `config:clear`. After configuration
loads, but before application providers register or boot, the guard checks the
effective MariaDB connection, application key/environment, and safe cache,
session, mail, queue, logging, filesystem, and storage settings. It removes unused
database/Redis fallback connections and verifies the server through a separate
fixed-DSN PDO connection. All application tables explicitly default to InnoDB.

The verification requires:

- MariaDB `10.8.3-MariaDB...`, database `car_market_concurrency`, account
  `cm_concurrency@%`, and hostname `cm-concurrency-db`.
- Global `USAGE` and `ALL PRIVILEGES` on the literal database pattern
  `car\_market\_concurrency` only. Unescaped underscores act as database-level
  wildcards. Other grants, including delegation, administrative grants, and
  roles, cause verification to fail.
- Available/default InnoDB.
- For an initialized schema, all base tables use InnoDB, all staged migrations
  are applied, required core tables exist, and offers have the unique
  `(car_id, bidder_id)` index and expected foreign keys.

`verify` accepts a completely empty database before initialization; a partially
initialized schema fails. `migrate` verifies identity first and requires the full
schema checks afterward. A failed migration can leave partial DDL committed;
discard the environment and fix the source before rebuilding it. The `test`
command requires a fully migrated schema in the PHPUnit and worker bootstraps.

Stage 5.1 validation covered the pinned image's grants, database identity, InnoDB,
migrations, and schema. Stage 5.2 uses the same grant checks and database account.

## Interrupted operations

The wrapper acquires a nonblocking file lock on
`/tmp/car-market-concurrency-var-run-docker.sock.lock` for every command. The
location is fixed for the project and socket, independent of checkout or temp
settings. Docker child processes inherit the descriptor. Before a Docker
mutation the wrapper records an in-flight marker on the locked inode, then
clears it after successful completion. A recognized, completed test failure also
clears the marker after checking that the runner has exited. An interrupted test,
watchdog timeout, unexpected response, or uncertain Docker outcome preserves it.
This covers interrupted startup even if the daemon has yet to show a runner
container. Keep the lock file in place even when empty.

1. Establish that the interrupted Docker client, Compose plugin, and any daemon
   request for this project have finished. Use the original checkout and socket.
   A momentarily empty container listing alone does not establish that.
2. Check project status using metadata only. An active or created runner still
   blocks reconciliation. If a runner is stranded in `created`, have the Docker
   operator verify its exact project, service, working-directory, and config-file
   labels and confirm no startup is outstanding before separately authorizing
   removal of that exact inactive container. Leave the marker in place if the
   state cannot be established.
3. After confirming the project is quiescent, run
   `./scripts/concurrency reconcile --confirmed-quiescent`. The wrapper acquires
   the same lock, verifies container and network identity again, and clears
   only the marker. Then retry the intended lifecycle command.

If the host clears `/tmp` while the Docker daemon survives, re-establish
quiescence before using the wrapper again.

## InnoDB concurrency suite

The fixed Pest suite in `phpunit.concurrency.xml` runs `tests/Concurrency` with
its guarded Laravel TestCase. The suite fails if it is empty or a test is
skipped, incomplete, or risky. Features use their normal `RefreshDatabase`
setup. The concurrency test commits its fixture so independent sessions can see
it. The test uses two Symfony Process children inside the disposable runner.
Each child uses `PHP_BINARY`, the shared guard, and a fresh nonpersistent MariaDB
session. There is no `pcntl` requirement or Pest parallel mode.

1. The coordinator verifies that `cache_locks` uses InnoDB and commits a row
   with a unique test key and owner marker. The runner uses the array cache, so
   this row is only for the smoke test.
2. The holder reports `ready` after bootstrap and database verification. Only
   then does the coordinator start the contender. Both must acknowledge readiness
   with distinct PHP PIDs and MariaDB session IDs. This ordering serializes the
   two writes to the shared `/tmp/concurrency-environment/testing.env` file.
3. The holder uses `SELECT … FOR UPDATE` on the fixture primary key, verifies
   the key and owner, and reports `locked`. The contender runs the same statement
   with a 2-second session InnoDB lock timeout. Driver error 1205 from that
   query and an explicit contender rollback are required before release. A
   deadlock, early acquisition, or deadline expiry fails the test.
4. The holder checks that its original transaction is still active, rolls back
   on command, and acknowledges release. The contender opens a fresh transaction
   and must acquire the same row and roll back.
5. The coordinator requests shutdown and reaps both workers before checking that
   the fixture is unchanged and deleting it by exact key and owner.

The dedicated rollback case commits its own fixture, then starts a single
`rollback-holder`. The holder locks the exact key, verifies the owner, changes
only the expiration, and confirms the new value and active transaction on its
original PDO session. The distinct coordinator session requires error 1205
from the same primary-key locking query and rolls back its probe. The holder
then confirms its write and transaction are still active.

The coordinator matches the acknowledged PID to the Symfony Process it started,
sends `SIGKILL` through that process object with stdin still open, and requires
reaping with termination signal 9. A normal exit carrying status 137 does not
qualify. The coordinator locks the row in a fresh transaction and verifies the
original key, owner, and expiration. This checks that InnoDB undid the write
as well as releasing the lock. After rolling back the read, cleanup requires
exactly one row deleted for that key and owner and confirms the key is absent
before removing the recovery marker.

Worker commands and acknowledgements use newline-delimited JSON. The phase
limits are 10 seconds per bootstrap, 5 seconds for holder acquisition, 6 seconds
for the expected wait, 3 seconds each for confirming the held transaction and
releasing the lock, and 5 seconds for the retry. The 50-second coordinator target
reserves 8 seconds for shutdown and fixture cleanup. After runner bootstrap, a
65-second watchdog covers the Pest subprocess. The wrapper applies a 90-second
deadline to the Compose test invocation. The holder has a 20-second hold
deadline and rolls back if its control pipe closes while waiting for a command.
The rollback case uses a 35-second coordinator budget with 8 seconds reserved
for shutdown and cleanup, a 3-second reaping limit, and a 2-second session
InnoDB lock wait. Both cases share the 65-second Pest subprocess watchdog.

The coordinator rejects more than 4 KiB of pending protocol output after
Symfony Process reads the pipes. This is a parser limit. Symfony can buffer more
data before its callback runs, and continuous output can delay the coordinator's
poll loop or consume memory. The separate runner and Compose deadlines are the
fallback for a stalled coordinator. They do not impose a hard pipe read limit.

On failure, the coordinator attempts cooperative shutdown, then uses `SIGTERM`
and `SIGKILL` as needed. If workers cannot be reaped, cleanup is deferred. A hard
interruption can leave a committed row behind. A recognized runner failure may
report its exact disposable fixture key and owner. Fixture marker creation is
exclusive so a later suite case cannot overwrite an earlier recovery marker.
Use the interrupted operation
runbook when prompted, and restore a clean disposable environment only after
approval. There is no automatic table-wide fixture cleanup.

A future separate GitHub Actions job can prepare installed dependencies and
reuse this wrapper on a Linux Docker runner, with cleanup in an always-run step.
No CI changes or new dependencies are included here. MariaDB 10.8.3 is retained
for target compatibility, not offered as a public database service.

## Validation history

| Stage                   | Completed validation                                                                                                                                                                                                                                                                                                                                                                                                  |
| ----------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 5.1                     | Nine Docker-free wrapper regressions passed. The isolated MariaDB startup, privileges, InnoDB, migrations, and schema checks passed. This stage addressed Docker Compose v5.6.1 compatibility.                                                                                                                                                                                                                        |
| 5.2, before corrections | Fifteen Docker-free wrapper regressions passed. Three consecutive live InnoDB row-lock smoke runs passed, followed by final MariaDB verification.                                                                                                                                                                                                                                                                     |
| 5.2.1                   | Sixteen Docker-free Python regressions passed. The new regression used a standalone skipped PHPUnit fixture and a mocked Docker response to check wrapper failure.                                                                                                                                                                                                                                                    |
| 5.2.2                   | Seventeen Docker-free Python regressions passed. Mocked Docker metadata covered a database attached to an extra network, a mismatched network ID, and a valid sole attachment.                                                                                                                                                                                                                                        |
| 5.2.3                   | Nine focused Docker-free PHP cases passed with 79 assertions. They used standalone PHP children and mocked PDO.                                                                                                                                                                                                                                                                                                       |
| 5.2.4                   | Documentation and validation preparation only. At this stage the prepared snapshot still predates the latest code changes.                                                                                                                                                                                                                                                                                            |
| 5.2.5                   | Eighteen Docker-free Python regressions and nine focused PHP tests passed. After refreshing the snapshot, migrations, three consecutive row-lock smoke runs, and final MariaDB verification passed.                                                                                                                                                                                                                   |
| 5.2.6                   | After refreshing the isolated snapshot, pre-migration verification, migrations, and post-migration verification passed. Three consecutive live runs of the fixed concurrency suite passed, followed by final MariaDB verification. Eighteen Docker-free Python regressions and fourteen focused PHP tests with 123 assertions passed. PHPStan reported no errors, and Pint, PHP syntax, and whitespace checks passed. |

The unchanged prepared snapshot contained both `InnoDbRowLockTest.php` and
`InnoDbWorkerRollbackTest.php`, along with the fixed suite configuration that
selected both cases in the three successful runs.

The PHP regressions cover malformed JSON, a finite oversized response, early
exit, and a hung child. They check both child exits and PID disappearance from
Linux `/proc`, including escalation to `SIGKILL`. Fixture tests check rollback
ordering, the exact key and owner passed to deletion, and marker retention when
reaping, the deadline, or the deletion result prevents confirmation. The focused
tests also exercise the real process signal check, reject a mismatched PID and a
normal exit with status 137, and confirm an existing recovery marker survives
another fixture's attempt to record it. Mocked PDO
does not establish how MariaDB handles a lost connection with an open
transaction.

## Final validation after approval

1. Review the working tree and rerun the Docker-free checks. The standalone PHP
   cases use Linux procfs, PHP CLI, and the installed development dependencies.
   Check that the standalone skip-policy regression and worker cases actually
   run on the validation host instead of being skipped.

    ```bash
    python3 -B -m unittest discover -s scripts/tests -p 'test_concurrency_*.py'
    timeout 35s php -d auto_prepend_file= -d auto_append_file= vendor/bin/phpunit \
      --no-configuration --bootstrap vendor/autoload.php \
      --do-not-record-test-run-history \
      tests/Unit/ConcurrencyWorkerTest.php tests/Unit/ConcurrencyFixtureTest.php
    ```

2. Confirm the approved scope includes discarding this checkout's disposable
   database and `.concurrency/` state, and confirm the project is quiescent on
   the expected local daemon. Run these commands in order. Stop on any
   unexpected status. If a pending marker or ownership check blocks a command,
   follow [Interrupted operations](#interrupted-operations) before retrying.

    ```bash
    ./scripts/concurrency destroy
    ./scripts/concurrency prepare
    ./scripts/concurrency up --build
    ./scripts/concurrency verify
    ```

3. On the freshly prepared, unmigrated database, optionally run
   `./scripts/concurrency test` as a controlled negative check. Expect exit
   `10` and the fixed failure summary. This checks that the guarded suite
   refuses an unmigrated database and that the wrapper propagates a completed
   failure. It does not start the smoke test's workers. Proceed after the
   expected result. Treat any other status as an unexpected failure.

4. Initialize the disposable schema, then run the fixed suite three times and
   verify the database again. Expect exit zero and `InnoDB concurrency suite passed.`
   for each run. The suite requires both the original contention case and the
   rollback case to pass. The latter must observe signal 9 and the original
   expiration after the kill. Both must delete their exact fixtures. The final
   `verify` checks server identity, privileges, engine, and schema.

    ```bash
    ./scripts/concurrency migrate
    ./scripts/concurrency verify
    ./scripts/concurrency test
    ./scripts/concurrency test
    ./scripts/concurrency test
    ./scripts/concurrency verify
    ```

5. After recording the results and confirming that no runner is active, run
   `./scripts/concurrency destroy` if teardown is approved. It removes the
   isolated database, project containers and network, and staged state. A
   pending marker requires the interrupted-operation runbook before teardown.

The Stage 5.2.6 live validation is complete. The fixed suite covers the intended
worker termination and InnoDB rollback. Docker-free regressions cover failure
handling when reaping or cleanup cannot be confirmed.

The guards protect against accidental configuration leakage. They are not a
sandbox for hostile application code or Docker administrators, who can bypass
the wrapper. The fixed hostname identifies this configured container; it is not
cryptographic server authentication. Database contents and runtime logs are
intentionally disposable. Diagnostics are deliberately terse; any future debug
mode must preserve credential redaction.
