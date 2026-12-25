<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$base = trim((string) file_get_contents($root . '/VERSION'));
$directory = sys_get_temp_dir() . '/easyverein-package-test-' . bin2hex(random_bytes(8));
if (!mkdir($directory)) {
    throw new RuntimeException('Unable to create test directory.');
}

function runBuild(string $version, string $directory): int
{
    global $root;
    $process = proc_open(['bash', $root . '/build/build_package.sh', $version, $directory], [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start package build.');
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    if ($status !== 0 && $version !== '999999.0.0' && $version !== '../invalid') {
        throw new RuntimeException("Build failed: $stdout $stderr");
    }
    return $status;
}

function checkManifest(string $xml, string $version): void
{
    $manifest = simplexml_load_string($xml);
    if ($manifest === false || (string) $manifest->version !== $version) {
        throw new RuntimeException('Incorrect manifest version: expected ' . $version);
    }
    if ((string) $manifest->author !== 'Robert Banniza') {
        throw new RuntimeException('Incorrect extension author.');
    }
    if ((string) $manifest->license !== 'GPL-3.0-or-later'
        || !str_contains((string) $manifest->copyright, 'Robert Banniza')) {
        throw new RuntimeException('Missing extension license or copyright.');
    }
}

function runUpdateBuild(string $version, string $directory, bool $expectSuccess): void
{
    global $root;
    $process = proc_open(['php', $root . '/build/build_update.php', $version, $directory], [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start update metadata build.');
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    if (($status === 0) !== $expectSuccess) {
        throw new RuntimeException("Unexpected update metadata build result: $stdout $stderr");
    }
}

function checkPackagedNotices(ZipArchive $archive): void
{
    for ($index = 0; $index < $archive->numFiles; $index++) {
        $name = $archive->getNameIndex($index);
        if ($name === false || !preg_match('/\.(php|xml|ini)$/', $name)) {
            continue;
        }
        $content = $archive->getFromIndex($index);
        if (!is_string($content) || !str_contains($content, 'SPDX-License-Identifier: GPL-3.0-or-later')) {
            throw new RuntimeException('Missing license notice in ' . $name);
        }
        if (str_ends_with($name, '.php') && !str_contains($content, "defined('_JEXEC')")) {
            throw new RuntimeException('Missing Joomla access guard in ' . $name);
        }
    }
}

function checkLanguageEntries(ZipArchive $archive, string $xml): void
{
    $manifest = simplexml_load_string($xml);
    foreach ($manifest->xpath('//languages') as $section) {
        foreach (['en-GB', 'de-DE', 'it-IT', 'fr-FR', 'es-ES'] as $locale) {
            if (count($section->xpath('language[@tag="' . $locale . '"]')) === 0) {
                throw new RuntimeException('Missing manifest language: ' . $locale);
            }
        }
        $folder = trim((string) $section['folder'], '/');
        foreach ($section->language as $entry) {
            $path = ($folder === '' ? '' : $folder . '/') . (string) $entry;
            if ($archive->locateName($path) === false) {
                throw new RuntimeException('Missing declared package language file: ' . $path);
            }
        }
    }
}

$extensions = [
    'com_easyverein_oidc.zip' => 'easyverein_oidc.xml',
    'mod_easyverein_oidc_login.zip' => 'mod_easyverein_oidc_login.xml',
    'mod_easyverein_oidc_admin.zip' => 'mod_easyverein_oidc_admin.xml',
    'plg_authentication_easyverein_oidc.zip' => 'easyverein_oidc.xml',
];

try {
    runUpdateBuild($base, $directory, false);
    $moduleManifest = simplexml_load_file($root . '/mod_easyverein_oidc_admin/mod_easyverein_oidc_admin.xml');
    $descriptionKey = (string) $moduleManifest->description;
    foreach (['en-GB', 'de-DE', 'it-IT', 'fr-FR', 'es-ES'] as $locale) {
        $basePath = $root . '/mod_easyverein_oidc_admin/language/' . $locale . '/' . $locale . '.mod_easyverein_oidc_admin';
        $runtime = parse_ini_file($basePath . '.ini', false, INI_SCANNER_RAW);
        $system = parse_ini_file($basePath . '.sys.ini', false, INI_SCANNER_RAW);
        if (!is_array($runtime) || !is_array($system) || empty($runtime[$descriptionKey])
            || ($system[$descriptionKey] ?? null) !== $runtime[$descriptionKey]) {
            throw new RuntimeException('Administrator module description missing or inconsistent for ' . $locale);
        }
    }

    foreach (['--snapshot' => $base . '-SNAPSHOT', $base => $base, $base . '-rc.1' => $base . '-rc.1'] as $argument => $version) {
        if (runBuild($argument, $directory) !== 0) {
            throw new RuntimeException('Build failed: ' . $version);
        }
        $package = new ZipArchive();
        $packagePath = $directory . '/pkg_easyverein_oidc-' . $version . '.zip';
        if ($package->open($packagePath) !== true) {
            throw new RuntimeException('Package missing: ' . $packagePath);
        }
        $xml = $package->getFromName('pkg_easyverein_oidc.xml');
        if ($xml === false) {
            throw new RuntimeException('Package manifest missing.');
        }
        checkManifest($xml, $version);
        checkLanguageEntries($package, $xml);
        checkPackagedNotices($package);
        if ($package->getFromName('LICENSE.txt') !== file_get_contents($root . '/LICENSE')) {
            throw new RuntimeException('Package does not contain the full license.');
        }
        $packageManifest = simplexml_load_string($xml);
        if ((string) $packageManifest->updateservers->server !== 'https://github.com/dragonpil/easyverein-oidc-package/releases/latest/download/update.xml') {
            throw new RuntimeException('Package update server is missing.');
        }
        foreach (['en-GB/en-GB.pkg_easyverein_oidc.ini', 'en-GB/en-GB.pkg_easyverein_oidc.sys.ini', 'de-DE/de-DE.pkg_easyverein_oidc.ini', 'de-DE/de-DE.pkg_easyverein_oidc.sys.ini'] as $language) {
            if ($package->locateName('language/' . $language) === false) {
                throw new RuntimeException('Package language file missing: ' . $language);
            }
        }
        foreach ($extensions as $archive => $manifest) {
            $content = $package->getFromName($archive);
            if ($content === false) {
                throw new RuntimeException('Extension archive missing: ' . $archive);
            }
            $nestedPath = $directory . '/' . $archive;
            if (file_put_contents($nestedPath, $content) === false) {
                throw new RuntimeException('Unable to read extension archive: ' . $archive);
            }
            $nested = new ZipArchive();
            if ($nested->open($nestedPath) !== true) {
                throw new RuntimeException('Invalid extension archive: ' . $archive);
            }
            if ($archive === 'com_easyverein_oidc.zip' && $nested->locateName('site/src/Service/RedirectUri.php') === false) {
                throw new RuntimeException('Redirect URI service missing from component archive.');
            }
            $xml = $nested->getFromName($manifest);
            if ($xml === false) {
                throw new RuntimeException('Extension manifest missing: ' . $manifest);
            }
            checkManifest($xml, $version);
            checkLanguageEntries($nested, $xml);
            checkPackagedNotices($nested);
            $nested->close();
            unlink($nestedPath);
        }
        $package->close();
        if ($argument === $base) {
            runUpdateBuild($version, $directory, true);
            $update = simplexml_load_file($directory . '/update.xml');
            $expectedUrl = 'https://github.com/dragonpil/easyverein-oidc-package/releases/download/v' . $version . '/pkg_easyverein_oidc-' . $version . '.zip';
            $releaseUrl = 'https://github.com/dragonpil/easyverein-oidc-package/releases/tag/v' . $version;
            if ($update === false || (string) $update->update->version !== $version
                || (string) $update->update->element !== 'pkg_easyverein_oidc'
                || (string) $update->update->type !== 'package'
                || (string) $update->update->client !== 'site'
                || (string) $update->update->infourl !== $releaseUrl
                || (string) $update->update->downloads->downloadurl !== $expectedUrl
                || (string) $update->update->downloads->downloadurl['type'] !== 'full'
                || (string) $update->update->downloads->downloadurl['format'] !== 'zip'
                || (string) $update->update->tags->tag !== 'stable'
                || (string) $update->update->php_minimum !== '8.1') {
                throw new RuntimeException('Incorrect stable update metadata.');
            }
            $platform = $update->update->targetplatform;
            if ((string) $platform['name'] !== 'joomla') {
                throw new RuntimeException('Incorrect update target platform.');
            }
            $pattern = '/^' . (string) $platform['version'] . '/';
            foreach (['5.0.0' => 1, '5.12.0' => 1, '6.0.0' => 1, '6.12.0' => 1, '4.4.0' => 0, '7.0.0' => 0] as $joomla => $expected) {
                if (preg_match($pattern, $joomla) !== $expected) {
                    throw new RuntimeException('Incorrect Joomla update target for ' . $joomla);
                }
            }
        }
    }
    $stableUpdate = file_get_contents($directory . '/update.xml');
    runUpdateBuild($base . '-rc.1', $directory, false);
    if (file_get_contents($directory . '/update.xml') !== $stableUpdate) {
        throw new RuntimeException('Prerelease must not replace stable update metadata.');
    }
    foreach (['999999.0.0', '../invalid'] as $invalid) {
        if (runBuild($invalid, $directory) === 0) {
            throw new RuntimeException('Invalid version accepted: ' . $invalid);
        }
    }
    echo "Package tests passed.\n";
} finally {
    foreach (glob($directory . '/*') as $path) {
        if (is_file($path) && !unlink($path)) {
            throw new RuntimeException('Unable to remove test file: ' . $path);
        }
    }
    if (!rmdir($directory)) {
        throw new RuntimeException('Unable to remove test directory: ' . $directory);
    }
}
