# Asset preparation

Stage 6.3A validates and stages a production image's public files. It does not activate them. The existing Compose `assets` service still clears the live public volume and is unsafe. Do not use it as a substitute for this preparation step.

The script needs PHP and an application source directory containing the built `public` directory and `resources/js/pages`. The Vite configuration supplies `resources/css/app.css` and `resources/js/app.ts` as inputs. The Inertia plugin discovers Vue files under `resources/js/pages`, and the Blade view requests the current page from the manifest. The validator requires entries for those inputs and every Vue file in that directory. Update this logic if the project's Vite inputs or page discovery change.

For local use, build assets separately in the supported development environment, then choose an existing, dedicated staging directory outside the application tree. Use its canonical absolute path. For example, with `/path/to/application` and `/path/to/staging` replaced by actual paths:

```sh
php scripts/prepare-assets.php validate /path/to/application
php scripts/prepare-assets.php prepare /path/to/application /path/to/staging release-001
```

Do not point the staging destination at the live public directory or a production volume. The destination must be trusted and writable only by authorized preparation processes. It holds a lock file, temporary directories, and completed releases. The script rejects symbolic links anywhere in the source public tree or page tree, as well as non-regular files, and validates the source and staged manifests and their references.

A local development tree may contain a `public/storage` symbolic link. Validation rejects that link, even when the Vite build itself is valid. Use an isolated copy of the public tree without the development link when checking local build output.

A completed release is the directory named by the release identifier inside the destination. It contains a copy of the entire public tree, including `index.php`, and appears only after staging and validation finish. Temporary directories are created on the destination filesystem so the final rename stays on that filesystem. A retry succeeds when the existing completed release has identical files and directories. Different contents under the same identifier cause an error and leave the existing release intact. Concurrent script invocations for the same destination use an exclusive lock.

Validation establishes the internal consistency of the staged files with the supplied source tree. A completed release is not automatically compatible with the application image currently running in production. Stage 6.3B must establish a matching release identity for the application image and prepared assets and coordinate their activation.

Ordinary failures remove the temporary directory created by that invocation. An abrupt termination can leave a `.staging-*` directory. Such a directory is incomplete and is never activated or reused automatically. Inspect and remove abandoned temporary directories manually only after confirming no preparation is running. Keep the source and destination stable during preparation and do not allow untrusted processes to modify them concurrently.

Stage 6.3B must define coordinated activation, maintenance mode, application image selection, rollback, and recovery. This stage does not switch a manifest or replace any active public files.
