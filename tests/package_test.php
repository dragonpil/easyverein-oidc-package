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
            $nested->close();
            unlink($nestedPath);
        }
        $package->close();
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
