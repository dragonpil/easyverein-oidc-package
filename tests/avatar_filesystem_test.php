<?php

declare(strict_types=1);

namespace Joomla\Registry {
    class Registry {
        public function get($key, $default = null) { return $key === 'avatar_directory' ? 'images/test-avatars' : $default; }
    }
}
namespace Joomla\Filesystem {
    class Folder {
        public static array $created = [];
        public static function exists($path) { return false; }
        public static function create($path) { self::$created[] = $path; return true; }
    }
    class File {
        public static array $writes = [];
        public static function write($path, $contents) { self::$writes[$path] = $contents; return true; }
    }
}
namespace Ilarp\Component\EasyvereinOidc\Site\Service {
    function curl_init($url) { return $url; }
    function curl_setopt_array($handle, $options) { return true; }
    function curl_exec($handle) { return 'image-data'; }
    function curl_getinfo($handle, $option) { return $option === CURLINFO_HTTP_CODE ? 200 : 'image/jpeg'; }
    function curl_close($handle) {}
}
namespace {
    define('_JEXEC', 1);
    define('JPATH_ROOT', '/joomla');
    require __DIR__ . '/../com_easyverein_oidc/site/src/Service/UserSyncService.php';

    $class = new \ReflectionClass(\Ilarp\Component\EasyvereinOidc\Site\Service\UserSyncService::class);
    $service = $class->newInstanceWithoutConstructor();
    $class->getProperty('params')->setValue($service, new \Joomla\Registry\Registry());
    $path = $class->getMethod('downloadAvatar')->invoke($service, 42, 'https://example.test/avatar.jpg', 'token');
    if ($path !== 'images/test-avatars/user-42.jpg'
        || \Joomla\Filesystem\Folder::$created !== ['/joomla/images/test-avatars']
        || \Joomla\Filesystem\File::$writes !== ['/joomla/images/test-avatars/user-42.jpg' => 'image-data']) {
        throw new \RuntimeException('Avatar download must use the Joomla filesystem classes.');
    }
    echo "Avatar filesystem compatibility test passed.\n";
}
