<?php

declare(strict_types=1);

// Small Joomla doubles: no Joomla installation is required to exercise the controller.
namespace Joomla\CMS\Uri {
    final class Uri {
        public static string $root = 'https://example.test/sub/';
        public static bool $denyInternal = false;
        public static function root(): string { return self::$root; }
        public static function isInternal($url): bool {
            if (self::$denyInternal) { return false; }
            // Mirrors the relevant absolute-URL branches of Joomla 5.4.7 isInternal().
            $parts = parse_url(str_replace('\\', '/', $url));
            if (!is_array($parts)) { return false; }
            $host = isset($parts['scheme'], $parts['host'])
                ? $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '') : '';
            $base = $host . ($parts['path'] ?? '');
            return $host !== '' && (str_starts_with($base, self::$root)
                || ($base === $host && str_starts_with(self::$root, $base)));
        }
    }
}
namespace Joomla\CMS {
    final class Factory {
        public static $app;
        public static function getApplication() { return self::$app; }
    }
}
namespace Joomla\CMS\Component {
    final class ComponentHelper { public static function getParams($name) { return null; } }
}
namespace Joomla\CMS\Language {
    final class Text {
        public static function _($key) { return $key; }
        public static function sprintf($key, ...$args) { return $key . ' ' . implode(' ', $args); }
    }
}
namespace Joomla\CMS\MVC\Controller {
    class BaseController {
        public $redirect;
        public function setRedirect($url, $message = null) { $this->redirect = $url; }
    }
}
namespace Joomla\CMS\Plugin {
    final class PluginHelper { public static function isEnabled($type, $name) { return true; } }
}
namespace Joomla\CMS\User {
    class User { public function __construct($id) {} }
}
namespace Ilarp\Component\EasyvereinOidc\Site\Service {
    final class OidcService {
        public static bool $failState = false;
        public static bool $failLogin = false;
        public function __construct($params) {}
        public function buildAuthorizationUrl(): string {
            if (self::$failLogin) { throw new \RuntimeException('login error'); }
            return 'https://provider.test/authorize';
        }
        public function handleCallback(): array {
            if (self::$failState) { throw new \RuntimeException('invalid state'); }
            return ['claims' => [], 'access_token' => '', 'id_token' => 'id-token'];
        }
    }
    final class UserSyncService {
        public static bool $failProfile = false;
        public static bool $knownFailure = false;
        public function __construct($params) {}
        public function sync($claims, $token) { return (object) ['id' => 7, 'username' => 'member']; }
        public function syncProfileFields($user, $claims): void {
            if (self::$knownFailure) { throw new ProfileSyncException('plugin', 'sensitive internal details'); }
            if (self::$failProfile) { throw new \RuntimeException('profile test failure'); }
        }
    }
}
namespace {
    use Ilarp\Component\EasyvereinOidc\Site\Controller\AuthController;
    use Ilarp\Component\EasyvereinOidc\Site\Service\OidcService;
    use Ilarp\Component\EasyvereinOidc\Site\Service\ReturnUrl;
    use Ilarp\Component\EasyvereinOidc\Site\Service\UserSyncService;
    use Joomla\CMS\Factory;
    use Joomla\CMS\Uri\Uri;

    define('_JEXEC', 1);
    define('JPATH_SITE', '/joomla');
    require __DIR__ . '/../com_easyverein_oidc/site/src/Service/ProfileSyncException.php';
    require __DIR__ . '/../com_easyverein_oidc/site/src/Service/ReturnUrl.php';
    require __DIR__ . '/../com_easyverein_oidc/site/src/Controller/AuthController.php';

    function check(bool $value, string $message): void {
        if (!$value) { throw new \RuntimeException($message); }
    }

    $valid = [
        'index.php?option=com_content&view=article&id=4' => 'https://example.test/sub/index.php?option=com_content&view=article&id=4',
        '/sub/articles?x=1#section' => 'https://example.test/sub/articles?x=1#section',
        'https://example.test/sub/articles?x=1#section' => 'https://example.test/sub/articles?x=1#section',
        'https://example.test/sub/' => 'https://example.test/sub/',
        'articles?search=hello%20world' => 'https://example.test/sub/articles?search=hello%20world',
    ];
    foreach ($valid as $input => $expected) {
        check(ReturnUrl::validate($input) === $expected, 'valid destination: ' . $input);
    }
    $invalid = [
        '', '//evil.test/path', '///evil.test', '/\\evil.test', 'https://example.test\\@evil.test/',
        "https://example.test/sub/\r\nLocation: https://evil.test", '/sub/%0d%0aevil', '/sub/%255cfoo',
        'https://evil.test/sub/', 'https://example.test.evil.test/sub/', 'https://example.test@evil.test/sub/',
        'https://example.test:444/sub/', 'http://example.test/sub/', 'javascript:alert(1)',
        '/other/index.php', '/submarine/', '/sub/../other', '/sub/%2e%2e/other', '/sub/%252e%252e/other',
        '/sub/%2f%2fevil', '/sub/index.php?option=com_easyverein_oidc&task=auth.callback',
        '/sub/index.php?task=auth.login', '/sub/index.php?task=AUTH%252ecallback', '/sub/index.php?task[auth.callback]=1',
        '/sub/index.php?task=auth.call!back', '/sub/index.php?controller=auth&task=callback',
        '/sub/index.php?option=other&option=com_easyverein_oidc&task=other',
        '/sub/index.php?option=com_easyverein_oidc&task=other&task=unrelated',
        '/sub/index.php?code=abc&state=xyz', '/sub/articles?code=abc', '/sub/articles?STATE=xyz',
        '/sub/component/easyverein-oidc/auth.callback', '/sub/component/easyverein_oidc/', '/sub/component/easyverein_oidc.html',
        '/sub/index.php/auth.callback', '/sub/auth/callback', '/sub/%61uth%2ecallback.html', '/sub/auth.callback.json',
    ];
    foreach ($invalid as $input) {
        check(ReturnUrl::validate($input) === null, 'unsafe destination: ' . $input);
    }
    Uri::$denyInternal = true;
    check(ReturnUrl::validate('https://example.test/sub/page') === null, 'Joomla internal check is enforced');
    Uri::$denyInternal = false;
    Uri::$root = 'https://example.test/';
    check(ReturnUrl::validate('/news') === 'https://example.test/news', 'root installation');
    Uri::$root = 'https://example.test/sub/';

    $session = new class {
        public array $values = [];
        public function get($key, $default = null) { return $this->values[$key] ?? $default; }
        public function set($key, $value) { $this->values[$key] = $value; }
    };
    $input = new class {
        public string $value = '';
        public function getBase64($key, $default = '') { return $this->value; }
    };
    $language = new class {
        public array $loads = [];
        public function load(...$args) { $this->loads[] = $args; return true; }
    };
    Factory::$app = new class($session, $input, $language) {
        public array $messages = [];
        public function __construct(public $session, public $input, public $language) {}
        public function getSession() { return $this->session; }
        public function getLanguage() { return $this->language; }
        public function enqueueMessage($message, $type) { $this->messages[] = [$message, $type]; }
        public function login($credentials) { return true; }
        public function getIdentity() { return (object) ['id' => 7]; }
    };
    $key = 'easyverein_oidc_return_url';
    $controller = new AuthController();
    $session->set($key, 'https://example.test/sub/stale');
    $input->value = '';
    $controller->login();
    check($session->get($key) === null, 'missing return clears stale session value');
    check($controller->redirect === 'https://provider.test/authorize', 'login redirects to provider');
    $session->set($key, 'https://example.test/sub/stale');
    $input->value = base64_encode('https://evil.test/');
    $controller->login();
    check($session->get($key) === null, 'invalid return clears stale session value');
    $input->value = base64_encode('https://example.test/sub/desired?foo=bar');
    $controller->login();
    check($session->get($key) === 'https://example.test/sub/desired?foo=bar', 'absolute module return stored');
    OidcService::$failState = true;
    $controller->callback();
    check($session->get($key) === 'https://example.test/sub/desired?foo=bar', 'invalid state does not consume pending return');
    check($controller->redirect === Uri::root(), 'invalid state redirects to root');
    OidcService::$failState = false;
    $controller->callback();
    check($controller->redirect === 'https://example.test/sub/desired?foo=bar', 'callback redirects directly without routing');
    check(array_slice($language->loads, -2) === [
        ['com_easyverein_oidc', JPATH_SITE . '/components/com_easyverein_oidc', null, true],
        ['com_easyverein_oidc', JPATH_SITE, null, true],
    ], 'local and global site translations reloaded after login');
    check($session->get($key) === null, 'callback consumes return');
    UserSyncService::$failProfile = true;
    $controller->callback();
    check(end(Factory::$app->messages) === ['COM_EASYVEREIN_OIDC_PROFILE_SYNC_ERROR_WITH_DETAIL profile test failure', 'warning'], 'profile failure reported as warning after translation reload');
    check($controller->redirect === Uri::root(), 'profile failure does not invalidate login');
    UserSyncService::$failProfile = false;
    UserSyncService::$knownFailure = true;
    $controller->callback();
    check(end(Factory::$app->messages) === ['COM_EASYVEREIN_OIDC_PROFILE_SYNC_ERROR_WITH_DETAIL COM_EASYVEREIN_OIDC_PROFILE_SYNC_PLUGIN', 'warning'], 'known failure uses safe category without internal details');
    UserSyncService::$knownFailure = false;
    $session->set($key, '//evil.test/');
    $controller->callback();
    check($controller->redirect === Uri::root() && $session->get($key) === null, 'stored return is revalidated and consumed');
    $session->set($key, '/sub/index.php?code=abc&state=xyz');
    $controller->callback();
    check($controller->redirect === Uri::root(), 'stored callback cannot loop');
    $controller->callback();
    check($controller->redirect === Uri::root(), 'missing return defaults to root');
    OidcService::$failLogin = true;
    $input->value = base64_encode('https://example.test/sub/new');
    $session->set($key, 'stale');
    $controller->login();
    check($controller->redirect === Uri::root() && $session->get($key) === null, 'failed login clears stale return');
    echo "Return URL and controller tests passed.\n";
}