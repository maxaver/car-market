<?php

test('Nginx rejects legacy storage URLs before regex locations or the Laravel fallback', function (string $filename) {
    $config = file_get_contents(dirname(__DIR__, 2).'/docker/nginx/'.$filename);

    expect($config)
        ->toMatch('~location\s+=\s+/storage\s*\{\s*return\s+404;\s*}~')
        ->toMatch('~location\s+\^\~\s+/storage/\s*\{\s*return\s+404;\s*}~');
})->with(['local' => 'default.conf', 'production' => 'production.conf']);
