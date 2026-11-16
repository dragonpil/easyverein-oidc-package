<?php

declare(strict_types=1);

require __DIR__ . '/../scripts/translate.php';

$root = dirname(__DIR__) . '/com_easyverein_oidc';
$xml = simplexml_load_file($root . '/easyverein_oidc.xml');
if ($xml === false || count($xml->languages) !== 1 || count($xml->administration->languages) !== 1
    || (string) $xml->languages['folder'] !== 'site/language'
    || (string) $xml->administration->languages['folder'] !== 'administrator/language') {
    throw new RuntimeException('Joomla component language declarations must be in the correct client sections.');
}
$keys = [
    'COM_EASYVEREIN_OIDC_PROFILE_SYNC_ERROR', 'COM_EASYVEREIN_OIDC_PROFILE_SYNC_PLUGIN',
    'COM_EASYVEREIN_OIDC_PROFILE_SYNC_FIELDS', 'COM_EASYVEREIN_OIDC_PROFILE_SYNC_FIELD_DEFINITION',
    'COM_EASYVEREIN_OIDC_PROFILE_SYNC_PROFILE_SAVE', 'COM_EASYVEREIN_OIDC_PROFILE_SYNC_FIELD_SAVE',
];
foreach (['de-DE', 'en-GB', 'it-IT', 'fr-FR', 'es-ES'] as $locale) {
    $siteFile = $root . '/site/language/' . $locale . '/' . $locale . '.com_easyverein_oidc.ini';
    $site = parse_ini_file($siteFile);
    if ($site === false || count($xml->languages->xpath('language[@tag="' . $locale . '"]')) !== 1) {
        throw new RuntimeException('Missing frontend language file or manifest entry: ' . $locale);
    }
    foreach ($keys as $key) {
        if (empty($site[$key])) {
            throw new RuntimeException('Missing frontend translation: ' . $key);
        }
    }
}
foreach (sourceCatalogs(dirname(__DIR__)) as $sourcePath) {
    $source = readCatalog($sourcePath);
    foreach (TRANSLATION_LOCALES as $locale => $language) {
        $targetPath = str_replace(['language/en-GB/', '/en-GB.'], ['language/' . $locale . '/', '/' . $locale . '.'], $sourcePath);
        $target = readCatalog($targetPath);
        foreach ($source as $key => $text) {
            if (!isset($target[$key]) || trim($target[$key]) === '') {
                throw new RuntimeException('Missing translation: ' . $targetPath . ' / ' . $key);
            }
            preg_match_all('/%(?:[1-9][0-9]*\\$)?[-+0-9.]*[a-zA-Z%]/', $text, $sourcePlaceholders);
            preg_match_all('/%(?:[1-9][0-9]*\\$)?[-+0-9.]*[a-zA-Z%]/', $target[$key], $targetPlaceholders);
            sort($sourcePlaceholders[0]);
            sort($targetPlaceholders[0]);
            if ($sourcePlaceholders[0] !== $targetPlaceholders[0]) {
                throw new RuntimeException('Mismatched placeholders: ' . $targetPath . ' / ' . $key);
            }
        }
    }
}
echo "Language manifest tests passed.\n";