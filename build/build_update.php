<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$baseVersion = trim((string) file_get_contents($root . '/VERSION'));
$version = $argv[1] ?? '';
$directory = $argv[2] ?? $root . '/build/dist';

if (!preg_match('/\A(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\z/', $version)
    || $version !== $baseVersion) {
    throw new RuntimeException('Update metadata requires the stable version from VERSION.');
}

$packageName = 'pkg_easyverein_oidc-' . $version . '.zip';
if (!is_file($directory . '/' . $packageName)) {
    throw new RuntimeException('Build the matching package before generating update metadata.');
}

$releaseUrl = 'https://github.com/dragonpil/easyverein-oidc-package/releases/tag/v' . $version;
$downloadUrl = 'https://github.com/dragonpil/easyverein-oidc-package/releases/download/v' . $version . '/' . $packageName;
$xml = new SimpleXMLElement('<?xml version="1.0" encoding="utf-8"?><updates/>');
$update = $xml->addChild('update');
$update->addChild('name', 'EasyVerein OIDC Package');
$update->addChild('description', 'EasyVerein OpenID Connect login for Joomla');
$update->addChild('element', 'pkg_easyverein_oidc');
$update->addChild('type', 'package');
$update->addChild('client', 'site');
$update->addChild('version', $version);
$update->addChild('infourl', $releaseUrl)->addAttribute('title', 'EasyVerein OIDC ' . $version);
$download = $update->addChild('downloads')->addChild('downloadurl', $downloadUrl);
$download->addAttribute('type', 'full');
$download->addAttribute('format', 'zip');
$update->addChild('tags')->addChild('tag', 'stable');
$update->addChild('maintainer', 'Robert Banniza');
$target = $update->addChild('targetplatform');
$target->addAttribute('name', 'joomla');
$target->addAttribute('version', '(5|6)\.[0-9]+');
$update->addChild('php_minimum', '8.1');

$output = $xml->asXML();
if ($output === false || file_put_contents($directory . '/update.xml', $output) === false) {
    throw new RuntimeException('Unable to write update metadata.');
}
echo 'Built: ' . $directory . "/update.xml\n";
