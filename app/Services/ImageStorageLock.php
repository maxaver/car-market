<?php

namespace App\Services;

use Illuminate\Filesystem\LocalFilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Coordinates all upload writers with physical cleanup on the shared local volume. */
final class ImageStorageLock
{
    private const LOCK_NAME = '.car-image-maintenance.lock';

    /** @var resource|null */
    private $handle = null;

    private bool $shared = false;

    public function root(): string
    {
        $disk = Storage::disk('public');
        if (! $disk instanceof LocalFilesystemAdapter) {
            throw new RuntimeException('Image storage is not a local disk.');
        }
        $root = rtrim($disk->path(''), '/');
        $stat = @lstat($root);
        if ($stat === false || realpath($root) !== $root || ($stat['mode'] & 0170000) !== 0040000 || ($stat['mode'] & 0002) !== 0 || ! is_readable($root) || ! is_writable($root)) {
            throw new RuntimeException('Image storage root is unsafe or inaccessible.');
        }
        if (! function_exists('posix_geteuid') || ! function_exists('posix_getegid') || ! in_array($stat['uid'], [0, posix_geteuid()], true)
            || (($stat['mode'] & 0020) !== 0 && ! in_array($stat['gid'], [0, posix_getegid()], true))) {
            throw new RuntimeException('Image storage ownership cannot be trusted.');
        }

        return $root;
    }

    public function acquire(bool $exclusive): bool
    {
        if (is_resource($this->handle)) {
            throw new RuntimeException('Image storage lock is already held.');
        }
        $root = $this->root();
        $path = $root.'/'.self::LOCK_NAME;
        clearstatcache(true, $path);
        $before = @lstat($path);
        if ($before === false || ($before['mode'] & 0170000) !== 0100000 || ($before['mode'] & 0002) !== 0 || $before['nlink'] !== 1
            || ! in_array($before['uid'], [0, posix_geteuid()], true)
            || (($before['mode'] & 0020) !== 0 && ! in_array($before['gid'], [0, posix_getegid()], true))) {
            throw new RuntimeException('Image storage lock is missing or unsafe.');
        }
        $handle = @fopen($path, 'r+');
        if ($handle === false) {
            throw new RuntimeException('Image storage lock is inaccessible.');
        }
        if (! flock($handle, ($exclusive ? LOCK_EX : LOCK_SH) | LOCK_NB)) {
            fclose($handle);

            return false;
        }
        clearstatcache(true, $path);
        $after = @lstat($path);
        $opened = fstat($handle);
        rewind($handle);
        $identity = stream_get_contents($handle, 128);
        if ($after === false || $opened === false || ($after['mode'] & 0170000) !== 0100000 || $after['nlink'] !== 1
            || $opened['dev'] !== $before['dev'] || $opened['ino'] !== $before['ino']
            || $opened['dev'] !== $after['dev'] || $opened['ino'] !== $after['ino']
            || $identity !== $opened['dev'].':'.$opened['ino']."\n") {
            flock($handle, LOCK_UN);
            fclose($handle);
            throw new RuntimeException('Image storage lock identity changed.');
        }
        $this->handle = $handle;
        $this->shared = ! $exclusive;

        return true;
    }

    public function hasSharedLock(): bool
    {
        return $this->shared && is_resource($this->handle);
    }

    public function release(): void
    {
        if (is_resource($this->handle)) {
            flock($this->handle, LOCK_UN);
            fclose($this->handle);
        }
        $this->handle = null;
        $this->shared = false;
    }

    public function __destruct()
    {
        $this->release();
    }
}
