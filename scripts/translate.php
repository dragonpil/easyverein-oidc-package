<?php

declare(strict_types=1);

const TRANSLATION_LOCALES = ['de-DE' => 'DE', 'it-IT' => 'IT', 'fr-FR' => 'FR', 'es-ES' => 'ES'];

function sourceCatalogs(string $root): array
{
    $files = [];
    foreach ([
        'build/language/en-GB/*.ini',
        'com_easyverein_oidc/{administrator,site}/language/en-GB/*.ini',
        'mod_*/language/en-GB/*.ini',
        'plg_*/language/en-GB/*.ini',
    ] as $pattern) {
        $matches = glob($root . '/' . $pattern, GLOB_BRACE);
        if ($matches === false) {
            throw new RuntimeException('Unable to find language files: ' . $pattern);
        }
        array_push($files, ...$matches);
    }
    sort($files);
    if ($files === []) {
        throw new RuntimeException('No English language files found.');
    }
    return $files;
}

function readCatalog(string $path): array
{
    $values = parse_ini_file($path, false, INI_SCANNER_RAW);
    if ($values === false) {
        throw new RuntimeException('Invalid language file: ' . $path);
    }
    foreach ($values as $key => $value) {
        if (!is_string($key) || !is_string($value)) {
            throw new RuntimeException('Unsupported language entry in: ' . $path);
        }
    }
    return $values;
}

function encodeTranslation(string $text): string
{
    $parts = preg_split('/(%(?:[1-9][0-9]*\\$)?[-+0-9.]*[a-zA-Z%]|&(?:#[0-9]+|#x[0-9a-fA-F]+|[a-zA-Z][a-zA-Z0-9]+);|<[^>]+>)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
    if ($parts === false) {
        throw new RuntimeException('Unable to protect translation placeholders.');
    }
    $result = '';
    foreach ($parts as $index => $part) {
        $escaped = htmlspecialchars($part, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $result .= $index % 2 === 1 ? '<x id="' . $index . '">' . $escaped . '</x>' : $escaped;
    }
    return $result;
}

function decodeTranslation(string $source, string $translated): string
{
    $expected = new DOMDocument();
    $result = new DOMDocument();
    if (!$expected->loadXML('<root>' . encodeTranslation($source) . '</root>', LIBXML_NONET)
        || !$result->loadXML('<root>' . $translated . '</root>', LIBXML_NONET)) {
        throw new RuntimeException('Translation service returned invalid XML.');
    }
    $tokens = [];
    foreach ($expected->documentElement->childNodes as $node) {
        if ($node instanceof DOMElement) {
            $tokens[$node->getAttribute('id')] = $node->textContent;
        }
    }
    $seen = [];
    $text = '';
    foreach ($result->documentElement->childNodes as $node) {
        if ($node instanceof DOMText) {
            $text .= $node->textContent;
        } elseif ($node instanceof DOMElement && $node->tagName === 'x') {
            $id = $node->getAttribute('id');
            if (!array_key_exists($id, $tokens) || isset($seen[$id]) || $node->textContent !== $tokens[$id]) {
                throw new RuntimeException('Translation changed a protected placeholder.');
            }
            $seen[$id] = true;
            $text .= $tokens[$id];
        } else {
            throw new RuntimeException('Translation contains unexpected markup.');
        }
    }
    if (count($seen) !== count($tokens) || str_contains($text, "\n") || str_contains($text, "\r")) {
        throw new RuntimeException('Translation omitted a placeholder or contains a line break.');
    }
    return str_replace('"', '&quot;', $text);
}

function translateWithDeepL(array $texts, string $language): array
{
    $key = getenv('DEEPL_API_KEY');
    if ($key === false || $key === '') {
        throw new RuntimeException('DEEPL_API_KEY is required for untranslated or changed English texts.');
    }
    if (!function_exists('curl_init')) {
        throw new RuntimeException('The PHP curl extension is required.');
    }
    $url = str_ends_with($key, ':fx') ? 'https://api-free.deepl.com/v2/translate' : 'https://api.deepl.com/v2/translate';
    $handle = curl_init($url);
    if ($handle === false) {
        throw new RuntimeException('Unable to initialize the DeepL request.');
    }
    $payload = json_encode([
        'text' => array_map('encodeTranslation', $texts),
        'source_lang' => 'EN',
        'target_lang' => $language,
        'tag_handling' => 'xml',
        'ignore_tags' => ['x'],
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    if (!curl_setopt_array($handle, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Authorization: DeepL-Auth-Key ' . $key, 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 90,
    ])) {
        unset($handle);
        throw new RuntimeException('Unable to configure the DeepL request.');
    }
    $response = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
    unset($handle);
    if (!is_string($response) || $status !== 200) {
        throw new RuntimeException('DeepL translation failed (HTTP ' . $status . ').');
    }
    $data = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
    $translations = $data['translations'] ?? null;
    if (!is_array($translations) || count($translations) !== count($texts)) {
        throw new RuntimeException('DeepL returned an unexpected number of translations.');
    }
    $result = [];
    foreach ($texts as $index => $text) {
        if (!isset($translations[$index]['text']) || !is_string($translations[$index]['text'])) {
            throw new RuntimeException('DeepL returned an invalid translation.');
        }
        $result[] = decodeTranslation($text, $translations[$index]['text']);
    }
    return $result;
}

function addManifestLocales(string $xml): string
{
    if (simplexml_load_string($xml) === false) {
        throw new RuntimeException('Invalid extension manifest.');
    }
    $count = 0;
    $updated = preg_replace_callback(
        '/<languages(?:\s[^>]*)?>.*?<\/languages>/s',
        static function (array $section) use (&$count): string {
            $updatedSection = preg_replace_callback(
                '/^([ \t]*)<language tag="en-GB">([^<]+)<\/language>[ \t]*$/m',
                static function (array $match) use ($section, &$count): string {
                    $count++;
                    $lines = [$match[0]];
                    foreach (array_keys(TRANSLATION_LOCALES) as $locale) {
                        $entry = '<language tag="' . $locale . '">' . str_replace('en-GB', $locale, $match[2]) . '</language>';
                        if (!str_contains($section[0], $entry)) {
                            $lines[] = $match[1] . $entry;
                        }
                    }
                    return implode("\n", $lines);
                },
                $section[0]
            );
            if ($updatedSection === null) {
                throw new RuntimeException('Unable to update manifest language section.');
            }
            return $updatedSection;
        },
        $xml
    );
    if ($updated === null || $count === 0 || simplexml_load_string($updated) === false) {
        throw new RuntimeException('Unable to update manifest languages.');
    }
    return $updated;
}

function synchronizeTranslations(string $root, callable $translate): array
{
    $statePath = $root . '/.translation-sources.json';
    $state = is_file($statePath) ? json_decode((string) file_get_contents($statePath), true, 512, JSON_THROW_ON_ERROR) : [];
    if (!is_array($state)) {
        throw new RuntimeException('Invalid translation source state.');
    }
    $pending = [];
    foreach (sourceCatalogs($root) as $sourcePath) {
        $relative = substr($sourcePath, strlen($root) + 1);
        $source = readCatalog($sourcePath);
        foreach (TRANSLATION_LOCALES as $locale => $language) {
            $target = str_replace(['language/en-GB/', '/en-GB.'], ['language/' . $locale . '/', '/' . $locale . '.'], $sourcePath);
            $values = is_file($target) ? readCatalog($target) : [];
            $needsTranslation = [];
            foreach ($source as $key => $text) {
                $hash = hash('sha256', $text);
                $previous = $state[$locale][$relative][$key] ?? null;
                if (!array_key_exists($key, $values) || ($previous !== null && $previous !== $hash)) {
                    $needsTranslation[$key] = $text;
                }
                $state[$locale][$relative][$key] = $hash;
            }
            foreach (array_chunk($needsTranslation, 50, true) as $batch) {
                $translated = $translate(array_values($batch), $language);
                if (count($translated) !== count($batch)) {
                    throw new RuntimeException('Translation count does not match the source.');
                }
                foreach (array_keys($batch) as $index => $key) {
                    $values[$key] = $translated[$index];
                }
            }
            if ($needsTranslation !== []) {
                $headerPath = is_file($target) ? $target : $sourcePath;
                $headerContent = file_get_contents($headerPath);
                if ($headerContent === false || preg_match('/\A(?:[ \t]*;[^\r\n]*(?:\r?\n|\z)|[ \t]*\r?\n)*/', $headerContent, $header) !== 1) {
                    throw new RuntimeException('Unable to read catalog header: ' . $headerPath);
                }
                $output = $header[0];
                foreach ($values as $key => $value) {
                    if (str_contains($value, '"') || str_contains($value, "\n") || str_contains($value, "\r")) {
                        throw new RuntimeException('Invalid language value: ' . $target . ' / ' . $key);
                    }
                    $output .= $key . '="' . $value . '"' . "\n";
                }
                $pending[$target] = $output;
            }
        }
    }
    foreach ([
        'build/pkg_easyverein_oidc.xml',
        'com_easyverein_oidc/easyverein_oidc.xml',
        'mod_easyverein_oidc_login/mod_easyverein_oidc_login.xml',
        'mod_easyverein_oidc_admin/mod_easyverein_oidc_admin.xml',
        'plg_authentication_easyverein_oidc/easyverein_oidc.xml',
    ] as $manifest) {
        $path = $root . '/' . $manifest;
        $original = file_get_contents($path);
        if ($original === false) {
            throw new RuntimeException('Unable to read manifest: ' . $path);
        }
        $updated = addManifestLocales($original);
        if ($updated !== $original) {
            $pending[$path] = $updated;
        }
    }
    $stateJson = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    if (!is_file($statePath) || file_get_contents($statePath) !== $stateJson) {
        $pending[$statePath] = $stateJson;
    }
    foreach ($pending as $path => $content) {
        $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create translation directory: ' . $directory);
        }
        if (file_put_contents($path, $content) === false) {
            throw new RuntimeException('Unable to write translation file: ' . $path);
        }
    }
    return array_keys($pending);
}

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    try {
        $changed = synchronizeTranslations(dirname(__DIR__), 'translateWithDeepL');
        if ($changed !== []) {
            fwrite(STDERR, "Translations changed. Review and stage the updated language files, manifests and .translation-sources.json, then commit again.\n");
            exit(1);
        }
        echo "Translations are up to date.\n";
    } catch (Throwable $error) {
        fwrite(STDERR, 'Translation failed: ' . $error->getMessage() . "\n");
        exit(1);
    }
}
