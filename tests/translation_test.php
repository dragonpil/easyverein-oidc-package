<?php

declare(strict_types=1);

require __DIR__ . '/../scripts/translate.php';

function checkTranslation(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$original = dirname(__DIR__);
$root = sys_get_temp_dir() . '/easyverein-translation-test-' . bin2hex(random_bytes(8));
if (!mkdir($root)) {
    throw new RuntimeException('Unable to create translation test directory.');
}

try {
    $files = sourceCatalogs($original);
    foreach ($files as $source) {
        foreach ([$source, str_replace(['language/en-GB/', '/en-GB.'], ['language/de-DE/', '/de-DE.'], $source)] as $path) {
            $destination = $root . substr($path, strlen($original));
            if (!is_dir(dirname($destination)) && !mkdir(dirname($destination), 0775, true) && !is_dir(dirname($destination))) {
                throw new RuntimeException('Unable to create fixture directory.');
            }
            if (!copy($path, $destination)) {
                throw new RuntimeException('Unable to copy fixture: ' . $path);
            }
        }
    }
    foreach ([
        'build/pkg_easyverein_oidc.xml',
        'com_easyverein_oidc/easyverein_oidc.xml',
        'mod_easyverein_oidc_login/mod_easyverein_oidc_login.xml',
        'mod_easyverein_oidc_admin/mod_easyverein_oidc_admin.xml',
        'plg_authentication_easyverein_oidc/easyverein_oidc.xml',
    ] as $path) {
        copy($original . '/' . $path, $root . '/' . $path);
    }
    $calls = [];
    $fake = static function (array $texts, string $language) use (&$calls): array {
        $calls[] = [$language, count($texts)];
        return array_map(static fn(string $text): string => '[' . $language . '] ' . decodeTranslation($text, encodeTranslation($text)), $texts);
    };

    $de = $root . '/mod_easyverein_oidc_login/language/de-DE/de-DE.mod_easyverein_oidc_login.ini';
    $originalGerman = file_get_contents($de);
    $changed = synchronizeTranslations($root, $fake);
    checkTranslation($changed !== [] && $calls !== [], 'missing translations are generated');
    checkTranslation(file_get_contents($de) === $originalGerman, 'existing German translations are preserved');
    $italian = $root . '/mod_easyverein_oidc_login/language/it-IT/it-IT.mod_easyverein_oidc_login.ini';
    checkTranslation(readCatalog($italian)['MOD_EASYVEREIN_OIDC_HELLO_NAME'] === '[IT] Hello %s', 'target locale and placeholders are preserved');
    checkTranslation(str_contains((string) file_get_contents($italian), 'SPDX-License-Identifier: GPL-3.0-or-later'), 'generated catalog retains license notice');
    $manifest = simplexml_load_file($root . '/mod_easyverein_oidc_login/mod_easyverein_oidc_login.xml');
    checkTranslation(count($manifest->xpath('//language[@tag="it-IT"]')) === 2, 'generated catalogs are declared for Joomla');
    checkTranslation(count($manifest->xpath('//language[@tag="fr-FR"]')) === 2, 'French catalogs are declared for Joomla');
    $componentPath = $root . '/com_easyverein_oidc/easyverein_oidc.xml';
    $component = simplexml_load_file($componentPath);
    checkTranslation(count($component->xpath('/extension/administration/languages/language[@tag="it-IT"]')) === 2, 'administrator catalogs are declared');
    checkTranslation(count($component->xpath('/extension/languages/language[@tag="it-IT"]')) === 1, 'site catalog is declared');
    $componentXml = file_get_contents($componentPath);
    $entry = '<language tag="it-IT">it-IT/it-IT.com_easyverein_oidc.ini</language>';
    $last = strrpos($componentXml, $entry);
    checkTranslation($last !== false, 'site fixture exists');
    $partial = substr_replace($componentXml, '', $last, strlen($entry));
    $repaired = simplexml_load_string(addManifestLocales($partial));
    checkTranslation(count($repaired->xpath('/extension/languages/language[@tag="it-IT"]')) === 1, 'partially declared site catalog is restored independently');
    $calls = [];
    checkTranslation(synchronizeTranslations($root, $fake) === [] && $calls === [], 'second run is idempotent and needs no API calls');

    $english = $root . '/mod_easyverein_oidc_login/language/en-GB/en-GB.mod_easyverein_oidc_login.ini';
    $englishText = file_get_contents($english);
    file_put_contents($english, str_replace('="Hello %s"', '="Welcome %s"', $englishText));
    file_put_contents($italian, "; Additional translator notice\n" . file_get_contents($italian));
    $calls = [];
    synchronizeTranslations($root, $fake);
    checkTranslation(count($calls) === 4, 'changed source is translated once for each target language');
    checkTranslation(readCatalog($italian)['MOD_EASYVEREIN_OIDC_HELLO_NAME'] === '[IT] Welcome %s', 'changed source updates its translation');
    checkTranslation(str_contains((string) file_get_contents($italian), '; Additional translator notice'), 'existing catalog notices are preserved');
    checkTranslation(readCatalog($de)['MOD_EASYVEREIN_OIDC_LOGOUT'] === readCatalogFromString($originalGerman)['MOD_EASYVEREIN_OIDC_LOGOUT'], 'unrelated manual translation is preserved');

    $state = file_get_contents($root . '/.translation-sources.json');
    file_put_contents($english, str_replace('="Welcome %s"', '="Hi %s"', file_get_contents($english)));
    try {
        synchronizeTranslations($root, static function (): array { throw new RuntimeException('simulated API failure'); });
        throw new RuntimeException('Translation failure was ignored.');
    } catch (RuntimeException $error) {
        checkTranslation($error->getMessage() === 'simulated API failure', 'translation failure propagated');
    }
    checkTranslation(file_get_contents($root . '/.translation-sources.json') === $state, 'failed API requests do not change state');
    checkTranslation(readCatalog($italian)['MOD_EASYVEREIN_OIDC_HELLO_NAME'] === '[IT] Welcome %s', 'failed API requests do not alter catalogs');

    try {
        decodeTranslation('Hello %s', 'Hello');
        throw new RuntimeException('Missing placeholder was accepted.');
    } catch (RuntimeException $error) {
        checkTranslation(str_contains($error->getMessage(), 'placeholder'), 'missing placeholders fail explicitly');
    }
    echo "Translation hook tests passed.\n";
} finally {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $item) {
        if ($item->isDir()) {
            rmdir($item->getPathname());
        } else {
            unlink($item->getPathname());
        }
    }
    rmdir($root);
}

function readCatalogFromString(string $text): array
{
    $result = parse_ini_string($text, false, INI_SCANNER_RAW);
    if ($result === false) {
        throw new RuntimeException('Invalid fixture.');
    }
    return $result;
}
