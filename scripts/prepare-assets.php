<?php

declare(strict_types=1);

/** Prepare a production image's public directory without activating it. */

function fail(string $message): never
{
    throw new RuntimeException($message);
}

function safePath(string $path): bool
{
    return $path !== '' && ! str_starts_with($path, '/') && ! str_contains($path, '\\')
        && ! preg_match('/\A[A-Za-z]:/', $path)
        && ! preg_match('~(^|/)(\.|\.\.)(/|$)|//|[\x00-\x1f]~', $path);
}

/** Return a deterministic inventory and reject links and special files. */
function inventory(string $root): array
{
    if (is_link($root) || ! is_dir($root)) {
        fail("Directory missing or unsafe: $root");
    }
    $result = [];
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST,
    );
    foreach ($items as $item) {
        $path = $item->getPathname();
        $relative = substr($path, strlen($root) + 1);
        if (! safePath($relative) || $item->isLink()) {
            fail("Unsafe path or symbolic link: $path");
        }
        if ($item->isDir()) {
            $result[$relative] = 'directory';
        } elseif ($item->isFile()) {
            $hash = hash_file('sha256', $path);
            if ($hash === false) {
                fail("Cannot read file: $path");
            }
            $result[$relative] = $hash;
        } else {
            fail("Unsupported file type: $path");
        }
    }
    ksort($result);

    return $result;
}

function validateAssets(string $public, array $required): void
{
    inventory($public);
    if (! is_file($public.'/index.php') || is_link($public.'/index.php')) {
        fail('Public index.php is missing or unsafe');
    }
    $build = $public.'/build';
    $manifestPath = $build.'/manifest.json';
    if (! is_file($manifestPath) || is_link($manifestPath)) {
        fail("Manifest missing: $manifestPath");
    }
    try {
        $manifest = json_decode((string) file_get_contents($manifestPath), false, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        fail('Invalid manifest JSON: '.$exception->getMessage());
    }
    if (! is_object($manifest) || ! get_object_vars($manifest)) {
        fail('Manifest must be a non-empty object');
    }
    foreach ($required as $entry) {
        if (! property_exists($manifest, $entry)) {
            fail("Required manifest entry missing: $entry");
        }
    }
    foreach ($manifest as $key => $entry) {
        if (! is_string($key) || $key === '' || ! is_object($entry)
            || ! isset($entry->file) || ! is_string($entry->file)) {
            fail("Malformed manifest entry: $key");
        }
        foreach (['isEntry', 'isDynamicEntry'] as $field) {
            if (property_exists($entry, $field) && ! is_bool($entry->$field)) {
                fail("Invalid $field in manifest entry: $key");
            }
        }
        $files = [$entry->file];
        foreach (['css', 'assets', 'imports', 'dynamicImports'] as $field) {
            if (! property_exists($entry, $field)) {
                continue;
            }
            if (! is_array($entry->$field)) {
                fail("Invalid $field in manifest entry: $key");
            }
            foreach ($entry->$field as $value) {
                if (! is_string($value) || $value === '') {
                    fail("Invalid $field reference in manifest entry: $key");
                }
                if ($field === 'imports' || $field === 'dynamicImports') {
                    if (! property_exists($manifest, $value)) {
                        fail("Missing import $value in manifest entry: $key");
                    }
                } else {
                    $files[] = $value;
                }
            }
        }
        foreach ($files as $file) {
            if (! safePath($file) || ! is_file($build.'/'.$file) || is_link($build.'/'.$file)) {
                fail("Missing or unsafe output $file in manifest entry: $key");
            }
        }
    }
}

function requiredEntries(string $source): array
{
    $pages = $source.'/resources/js/pages';
    if (realpath($pages) !== $pages) {
        fail('Inertia page directory is missing or contains a symbolic link');
    }
    $pageFiles = inventory($pages);
    $required = ['resources/css/app.css', 'resources/js/app.ts'];
    foreach ($pageFiles as $path => $type) {
        if ($type !== 'directory' && str_ends_with($path, '.vue')) {
            $required[] = 'resources/js/pages/'.$path;
        }
    }
    if (count($required) === 2) {
        fail('No Inertia Vue pages found');
    }

    return $required;
}

function copyTree(string $source, string $target): void
{
    foreach (inventory($source) as $path => $type) {
        if ($type === 'directory') {
            if (! mkdir($target.'/'.$path, 0755)) {
                fail("Cannot create directory: $path");
            }
        } elseif (! copy($source.'/'.$path, $target.'/'.$path)) {
            fail("Cannot copy file: $path");
        }
    }
}

function removeTemporary(string $path): void
{
    if (! is_dir($path)) {
        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($items as $item) {
        $removed = $item->isDir() && ! $item->isLink()
            ? @rmdir($item->getPathname())
            : @unlink($item->getPathname());
        if (! $removed) {
            fail('Cannot remove temporary path: '.$item->getPathname());
        }
    }
    if (! @rmdir($path)) {
        fail("Cannot remove temporary directory: $path");
    }
}

try {
    $command = $argv[1] ?? '';
    if (($command === 'validate' && $argc !== 3) || ($command === 'prepare' && $argc !== 5)
        || ! in_array($command, ['validate', 'prepare'], true)) {
        fail('Usage: php scripts/prepare-assets.php validate SOURCE or prepare SOURCE DESTINATION RELEASE');
    }
    $source = realpath($argv[2]);
    if ($source === false || ! is_dir($source)) {
        fail('Source must be an existing application directory');
    }
    $required = requiredEntries($source);
    $public = $source.'/public';
    validateAssets($public, $required);
    if ($command === 'validate') {
        echo "Asset validation succeeded\n";
        exit(0);
    }
    $destination = realpath($argv[3]);
    $release = $argv[4];
    if ($destination === false || ! is_dir($destination) || $destination === '/'
        || $argv[3] !== $destination || $destination === $source
        || str_starts_with($destination.'/', $source.'/')
        || str_starts_with($source.'/', $destination.'/')) {
        fail('Destination must be an existing canonical absolute directory outside the source tree');
    }
    if (! preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._-]{0,127}\z/', $release)
        || str_contains($release, '..')) {
        fail('Unsafe release identifier');
    }
    $lockPath = $destination.'/.prepare-assets.lock';
    if (is_link($lockPath) || (file_exists($lockPath) && ! is_file($lockPath))) {
        fail('Preparation lock path is unsafe');
    }
    $lock = fopen($lockPath, 'c');
    if ($lock === false) {
        fail('Cannot acquire preparation lock');
    }
    if (! flock($lock, LOCK_EX)) {
        fclose($lock);
        fail('Cannot acquire preparation lock');
    }
    try {
        $temporary = $destination.'/.staging-'.bin2hex(random_bytes(16));
        if (! mkdir($temporary, 0700)) {
            fail('Cannot create temporary staging directory');
        }
        $preparationError = null;
        try {
            copyTree($public, $temporary);
            validateAssets($temporary, $required);
            if (inventory($public) !== inventory($temporary)) {
                fail('Source changed during preparation');
            }
            $final = $destination.'/'.$release;
            if (file_exists($final) || is_link($final)) {
                if (inventory($final) !== inventory($temporary)) {
                    fail("Release already exists with different contents: $release");
                }
                $message = "Release already prepared: $release";
            } else {
                if (! chmod($temporary, 0755)) {
                    fail('Cannot set staging directory permissions');
                }
                if (! rename($temporary, $final)) {
                    fail('Cannot complete staging rename');
                }
                $message = "Release prepared: $release";
            }
        } catch (Throwable $exception) {
            $preparationError = $exception;
            throw $exception;
        } finally {
            try {
                removeTemporary($temporary);
            } catch (Throwable $cleanupError) {
                if ($preparationError === null) {
                    throw $cleanupError;
                }
                fwrite(STDERR, 'Temporary cleanup failed: '.$cleanupError->getMessage()."\n");
            }
        }
        echo $message."\n";
    } finally {
        try {
            flock($lock, LOCK_UN);
        } finally {
            fclose($lock);
        }
    }
} catch (Throwable $exception) {
    fwrite(STDERR, 'Asset preparation failed: '.$exception->getMessage()."\n");
    exit(1);
}
