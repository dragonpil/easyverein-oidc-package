<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$baseVersion = trim((string) file_get_contents($root . '/VERSION'));
if (!preg_match('/\A(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\z/', $baseVersion)) {
    throw new RuntimeException('VERSION must contain a numeric major.minor.patch version.');
}

$version = $argv[1] ?? '--snapshot';
if ($version === '--snapshot') {
    $version = $baseVersion . '-SNAPSHOT';
}
if (!preg_match('/\A' . preg_quote($baseVersion, '/') . '(?:-[0-9A-Za-z]+(?:[.-][0-9A-Za-z]+)*)?\z/', $version)) {
    throw new RuntimeException('Build version must match VERSION, optionally followed by a prerelease suffix.');
}
$dist = $argv[2] ?? $root . '/build/dist';
if (!is_dir($dist) && !mkdir($dist, 0775, true) && !is_dir($dist)) {
    throw new RuntimeException('Unable to create build directory: ' . $dist);
}

function openArchive(string $path): ZipArchive
{
    $zip = new ZipArchive();
    $result = $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    if ($result !== true) {
        throw new RuntimeException('Unable to create ZIP: ' . $path . ' (' . $result . ')');
    }
    return $zip;
}

function manifestWithVersion(string $path, string $version): string
{
    $xml = file_get_contents($path);
    if ($xml === false || simplexml_load_string($xml) === false) {
        throw new RuntimeException('Invalid extension manifest: ' . $path);
    }
    $updated = preg_replace('/(<version>)[^<]*(<\/version>)/', '${1}' . $version . '${2}', $xml, 1, $count);
    if ($count !== 1 || $updated === null) {
        throw new RuntimeException('Extension manifest has no version: ' . $path);
    }
    return $updated;
}

function addDirectory(ZipArchive $zip, string $directory, string $prefix = '', ?string $manifest = null, ?string $version = null): void
{
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if (!$file->isFile() || $file->isLink()) {
            continue;
        }
        $relative = substr($file->getPathname(), strlen($directory) + 1);
        $name = $prefix . str_replace(DIRECTORY_SEPARATOR, '/', $relative);
        $success = $relative === $manifest
            ? $zip->addFromString($name, manifestWithVersion($file->getPathname(), $version))
            : $zip->addFile($file->getPathname(), $name);
        if (!$success) {
            throw new RuntimeException('Unable to add file to ZIP: ' . $name);
        }
    }
}

$extensions = [
    'com_easyverein_oidc' => 'easyverein_oidc.xml',
    'mod_easyverein_oidc_login' => 'mod_easyverein_oidc_login.xml',
    'mod_easyverein_oidc_admin' => 'mod_easyverein_oidc_admin.xml',
    'plg_authentication_easyverein_oidc' => 'easyverein_oidc.xml',
];
$temporary = [];
$packageTemp = false;
try {
    foreach ($extensions as $directory => $manifest) {
        $path = tempnam(sys_get_temp_dir(), 'easyverein-oidc-');
        if ($path === false) {
            throw new RuntimeException('Unable to create temporary extension archive.');
        }
        $temporary[$directory . '.zip'] = $path;
        $zip = openArchive($path);
        addDirectory($zip, $root . '/' . $directory, '', $manifest, $version);
        if (!$zip->close()) {
            throw new RuntimeException('Unable to finish extension archive: ' . $directory);
        }
    }

    $packagePath = $dist . '/pkg_easyverein_oidc-' . $version . '.zip';
    $packageTemp = tempnam($dist, '.easyverein-oidc-');
    if ($packageTemp === false) {
        throw new RuntimeException('Unable to create temporary package archive.');
    }
    $zip = openArchive($packageTemp);
    if (!$zip->addFromString('pkg_easyverein_oidc.xml', manifestWithVersion($root . '/build/pkg_easyverein_oidc.xml', $version))) {
        throw new RuntimeException('Unable to add package manifest.');
    }
    if (!$zip->addFile($root . '/LICENSE', 'LICENSE.txt')) {
        throw new RuntimeException('Unable to add package license.');
    }
    foreach ($temporary as $name => $path) {
        if (!$zip->addFile($path, $name)) {
            throw new RuntimeException('Unable to add extension archive: ' . $name);
        }
    }
    addDirectory($zip, $root . '/build/language', 'language/');
    if (!$zip->close()) {
        throw new RuntimeException('Unable to finish package archive.');
    }
    if (!rename($packageTemp, $packagePath)) {
        throw new RuntimeException('Unable to publish package archive: ' . $packagePath);
    }
    $packageTemp = false;
    echo 'Built: ' . $packagePath . PHP_EOL;
} finally {
    foreach ($temporary as $path) {
        if (is_file($path) && !unlink($path)) {
            throw new RuntimeException('Unable to remove temporary archive: ' . $path);
        }
    }
    if ($packageTemp !== false && is_file($packageTemp) && !unlink($packageTemp)) {
        throw new RuntimeException('Unable to remove temporary package: ' . $packageTemp);
    }
}
