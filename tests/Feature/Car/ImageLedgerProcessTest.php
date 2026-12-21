<?php

use App\Services\ImageFiles;
use App\Services\ImageStorageLock;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

beforeEach(function () {
    $this->artisan('migrate')->assertExitCode(0);
    $this->disk = Storage::fake('public');
    provisionImageTestLock($this->disk);
    $this->disk->makeDirectory('images');
});

test('a terminated writer releases the shared lock and cleanup can proceed afterwards', function () {
    $path = 'images/cm_'.str_repeat('k', 40).'.jpg';
    $script = <<<'SCRIPT'
$lock = fopen($argv[1], 'r+');
if (!$lock || !flock($lock, LOCK_SH | LOCK_NB)) exit(2);
$file = fopen($argv[2], 'xb');
if (!$file) exit(3);
fwrite($file, 'partial image'); fflush($file);
echo "READY\n"; fflush(STDOUT);
fgets(STDIN);
SCRIPT;
    $input = new InputStream;
    $worker = new Process([PHP_BINARY, '-r', $script, $this->disk->path('.car-image-maintenance.lock'), $this->disk->path($path)]);
    $worker->setInput($input)->setTimeout(10);
    $worker->start();
    try {
        expect($worker->waitUntil(fn ($type, $output) => str_contains($output, 'READY')))->toBeTrue();
        app(ImageFiles::class)->cleanup($path);
        $this->disk->assertExists($path);
        $worker->signal(9);
        $worker->wait();
        expect($worker->isRunning())->toBeFalse();
    } finally {
        if ($worker->isRunning()) {
            $worker->stop(1, 9);
        }
        $input->close();
    }
    app(ImageFiles::class)->cleanup($path);
    $this->disk->assertMissing($path);
});

test('a replaced lock inode is refused even if its old identity bytes were copied', function () {
    $path = $this->disk->path('.car-image-maintenance.lock');
    $original = fopen($path, 'r');
    $identity = stream_get_contents($original);
    unlink($path);
    file_put_contents($path, $identity);
    try {
        expect(fn () => app(ImageStorageLock::class)->acquire(false))->toThrow(RuntimeException::class, 'identity changed');
    } finally {
        fclose($original);
    }
});
