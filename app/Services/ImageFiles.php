<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Local image writes and conservative, lock-coordinated cleanup. */
class ImageFiles
{
    public function __construct(private readonly ImageStorageLock $lock) {}

    public function beginUpload(): bool
    {
        return $this->lock->acquire(false);
    }

    public function endUpload(): void
    {
        $this->lock->release();
    }

    /** @param array<string, array{dev:int,ino:int}> $owned */
    public function write(UploadedFile $file, array &$owned): string
    {
        if (! $this->lock->hasSharedLock() || DB::transactionLevel() !== 0) {
            throw new RuntimeException('Image writing requires a shared lock outside a transaction.');
        }
        $extension = $file->getMimeType() === 'image/png' ? 'png' : 'jpg';
        $path = 'images/cm_'.Str::random(40).'.'.$extension;
        if (DB::table('car_images')->useWritePdo()->where('filename', $path)->exists()) {
            throw new RuntimeException('Image path is already referenced.');
        }
        $target = $this->imageDirectory(true).'/'.basename($path);
        $input = @fopen($file->getRealPath(), 'rb');
        if ($input === false) {
            throw new RuntimeException('Uploaded image cannot be read.');
        }
        $output = @fopen($target, 'xb');
        if ($output === false) {
            fclose($input);
            throw new RuntimeException('Image destination cannot be created exclusively.');
        }
        try {
            $identity = fstat($output);
            if ($identity === false) {
                throw new RuntimeException('Image identity cannot be established.');
            }
            $owned[$path] = ['dev' => $identity['dev'], 'ino' => $identity['ino']];
            $inputStat = fstat($input);
            $expected = $inputStat === false ? false : $inputStat['size'];
            $written = $this->transfer($input, $output);
            if ($written === false || $expected === false || $written !== $expected || ! fflush($output) || (function_exists('fsync') && ! fsync($output))) {
                throw new RuntimeException('Image write was incomplete.');
            }
        } finally {
            fclose($input);
            fclose($output);
        }
        clearstatcache(true, $target);
        $stat = @lstat($target);
        if ($stat === false || ($stat['mode'] & 0170000) !== 0100000 || $stat['nlink'] !== 1 || $stat['size'] !== $expected
            || $stat['dev'] !== $identity['dev'] || $stat['ino'] !== $identity['ino']) {
            throw new RuntimeException('Image file verification failed.');
        }

        return $path;
    }

    /**
     * @param  resource  $input
     * @param  resource  $output
     */
    protected function transfer($input, $output): int|false
    {
        return stream_copy_to_stream($input, $output);
    }

    /** @param array{dev:int,ino:int}|null $identity */
    public function cleanup(string $path, ?array $identity = null): void
    {
        if (DB::transactionLevel() !== 0 || ! preg_match('~\Aimages/(?:cm_)?[A-Za-z0-9]{40}\.(?:jpg|jpeg|png)\z~D', $path)) {
            return;
        }
        if (! $this->lock->acquire(true)) {
            return;
        }
        try {
            if (DB::table('car_images')->useWritePdo()->where('filename', $path)->exists()) {
                return;
            }
            $directory = $this->imageDirectory(false);
            if ($directory === null) {
                return;
            }
            $target = $directory.'/'.basename($path);
            clearstatcache(true, $target);
            $stat = @lstat($target);
            if ($stat === false || ($stat['mode'] & 0170000) !== 0100000 || $stat['nlink'] !== 1
                || ($identity !== null && ($stat['dev'] !== $identity['dev'] || $stat['ino'] !== $identity['ino']))) {
                return;
            }
            if (! @unlink($target)) {
                throw new RuntimeException('Image deletion failed.');
            }
        } finally {
            $this->lock->release();
        }
    }

    private function imageDirectory(bool $create): ?string
    {
        $root = $this->lock->root();
        $path = $root.'/images';
        clearstatcache(true, $path);
        if ($create && ! file_exists($path) && ! is_link($path) && ! @mkdir($path, 0750) && ! is_dir($path)) {
            throw new RuntimeException('Cannot create image directory.');
        }
        $stat = @lstat($path);
        if (! $create && $stat === false) {
            $entries = @scandir($root);
            if ($entries !== false && ! in_array('images', $entries, true)) {
                return null;
            }
        }
        if ($stat !== false && (($stat['mode'] & 0170000) !== 0040000 || ($stat['mode'] & 0002) !== 0 || ! in_array($stat['uid'], [0, posix_geteuid()], true)
            || (($stat['mode'] & 0020) !== 0 && ! in_array($stat['gid'], [0, posix_getegid()], true)))) {
            throw new RuntimeException('Image directory is unsafe.');
        }
        if ($stat === false || ! is_readable($path) || ! is_writable($path)) {
            throw new RuntimeException('Image directory is unsafe or inaccessible.');
        }

        return $path;
    }
}
