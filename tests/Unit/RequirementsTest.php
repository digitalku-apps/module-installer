<?php

use Composer\InstalledVersions;
use Digitalku\Modules\Installer\Requirements;

// The release manifest (tools/build/release.sh) lists the ext-* that composer packages require.
// Every extension the installer demands must therefore be declared by core, or hosting panels
// and the updater pre-check would accept a server the installer then rejects.
it('declares every required extension in core/composer.json', function () {
    $composer = json_decode((string) file_get_contents(InstalledVersions::getInstallPath('digitalku-apps/core').'/composer.json'), true);
    $declared = array_map(fn (string $req) => substr($req, 4), array_filter(array_keys($composer['require']), fn (string $req) => str_starts_with($req, 'ext-')));

    expect(array_values(array_diff(Requirements::EXTENSIONS, $declared)))->toBe([]);
});
