<?php

use Digitalku\Modules\Installer\EnvWriter;
use Digitalku\Modules\Installer\Requirements;
use Illuminate\Support\Facades\File;

it('formats values safely for .env', function () {
    expect(EnvWriter::format('plain'))->toBe('plain')
        ->and(EnvWriter::format('with space'))->toBe('"with space"')
        ->and(EnvWriter::format('pa$$"w#rd'))->toBe('"pa\$\$\"w#rd"')
        ->and(EnvWriter::format(''))->toBe('""')
        ->and(EnvWriter::format(null))->toBe('')
        ->and(EnvWriter::format(true))->toBe('true');
});

it('replaces, uncomments and appends keys', function () {
    $dir = sys_get_temp_dir().'/dk-env-'.uniqid();
    mkdir($dir);
    app()->useEnvironmentPath($dir);
    file_put_contents($dir.'/.env', "APP_NAME=Old\n# DB_HOST=127.0.0.1\n");

    EnvWriter::write(['APP_NAME' => 'New Name', 'DB_HOST' => 'db', 'DB_PASSWORD' => 'a$b']);

    expect(file_get_contents($dir.'/.env'))->toBe("APP_NAME=\"New Name\"\nDB_HOST=db\nDB_PASSWORD=\"a\\\$b\"\n");
    File::deleteDirectory($dir);
});

it('detects the app root being served', function () {
    expect(Requirements::servedFromAppRoot('/public/install'))->toBeTrue()
        ->and(Requirements::servedFromAppRoot('/install'))->toBeFalse()
        ->and(Requirements::bytes('256M'))->toBe(268435456);
});
