<?php

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ConcurrencyTestCase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)->in('Feature');

// Image durability tests require real commits rather than the test transaction.
$committedFiles = [
    realpath(__DIR__.'/Feature/Car/SellerCarImageTest.php'),
    realpath(__DIR__.'/Feature/Car/ImageLedgerTest.php'),
    realpath(__DIR__.'/Feature/Car/ImageLedgerProcessTest.php'),
    realpath(__DIR__.'/Feature/Car/AdministratorSellerBoundaryTest.php'),
];
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/Feature'));
$transactionalFiles = [];
foreach ($files as $file) {
    if ($file->isFile() && $file->getExtension() === 'php' && ! in_array($file->getRealPath(), $committedFiles, true)) {
        $transactionalFiles[] = $file->getRealPath();
    }
}
pest()->use(RefreshDatabase::class)->in(...$transactionalFiles);

pest()->extend(ConcurrencyTestCase::class)->in('Concurrency');

function provisionImageTestLock(FilesystemAdapter $disk): void
{
    $handle = fopen($disk->path('.car-image-maintenance.lock'), 'x');
    if ($handle === false || ($stat = fstat($handle)) === false) {
        throw new RuntimeException('Cannot provision disposable image lock.');
    }
    fwrite($handle, $stat['dev'].':'.$stat['ino']."\n");
    fclose($handle);
}

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}
