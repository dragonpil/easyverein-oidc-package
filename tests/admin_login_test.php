<?php

declare(strict_types=1);

namespace Joomla\CMS\Access {
    class Access {
        public static function checkGroup($group, $action) {
            return ($group === 7 && $action === 'core.login.admin') || ($group === 8 && $action === 'core.admin');
        }
    }
}
namespace Joomla\CMS\Component {
    class ComponentHelper { public static function getParams($name) { return new \stdClass(); } }
}
namespace Joomla\CMS {
    class Factory { public static $app; public static function getApplication() { return self::$app; } }
}
namespace Joomla\CMS\Language {
    class Text {
        public static function _($key) { return $key; }
        public static function sprintf($key, ...$args) { return $key . ': ' . implode(' ', $args); }
    }
}
namespace Joomla\CMS\Plugin {
    class PluginHelper { public static bool $enabled = true; public static function isEnabled($type, $name) { return self::$enabled; } }
}
namespace Joomla\CMS\Session {
    class Session {
        public static bool $valid = true;
        public static function checkToken($method) { return self::$valid && $method === 'get'; }
        public static function getFormToken() { return 'test_token'; }
    }
}
namespace Joomla\CMS\Uri {
    class Uri {
        public static function root() { return 'https://example.test/sub/administrator/'; }
        public static function base() { return 'https://example.test/sub/administrator/'; }
    }
}
namespace Ilarp\Component\EasyvereinOidc\Site\Service {
    class OidcService {
        public static string $redirectUri = '';
        public static bool $invalidState = false;
        public function __construct($params, $redirectUri) { self::$redirectUri = $redirectUri; }
        public function buildAuthorizationUrl() { return 'https://provider.test/authorize'; }
        public function handleCallback() {
            if (self::$invalidState) { throw new \RuntimeException('invalid state'); }
            return ['claims' => ['sub' => 'example'], 'access_token' => 'access'];
        }
    }
    class UserSyncService {
        public static array $groups = [];
        public static int $syncCalls = 0;
        public function __construct($params) {}
        public function mappedGroupIds($claims) { return self::$groups; }
        public function sync($claims, $token) {
            self::$syncCalls++;
            return (object) ['id' => 42, 'username' => 'example'];
        }
    }
}
namespace {
    define('_JEXEC', 1);
    define('JPATH_ADMINISTRATOR', '/admin');
    require __DIR__ . '/../com_easyverein_oidc/site/src/Service/RedirectUri.php';
    require __DIR__ . '/../mod_easyverein_oidc_admin/helper.php';

    function checkAdmin(bool $value, string $message): void {
        if (!$value) { throw new \RuntimeException($message); }
    }

    function renderAdminModule(array $settings): string {
        $params = new class($settings) {
            public function __construct(private array $values) {}
            public function get($name, $default = null) { return $this->values[$name] ?? $default; }
        };
        ob_start();
        include __DIR__ . '/../mod_easyverein_oidc_admin/mod_easyverein_oidc_admin.php';
        return (string) ob_get_clean();
    }

    $module = renderAdminModule([]);
    checkAdmin(str_contains($module, 'MOD_EASYVEREIN_OIDC_ADMIN_LOGIN'), 'default label remains translated');
    checkAdmin(str_contains($module, 'flow=login&amp;test_token=1'), 'styled button retains login URL and CSRF token');
    checkAdmin(str_contains($module, 'background-color:#0d6efd') && str_contains($module, 'font-size:1rem'), 'existing module has usable default design');
    $custom = renderAdminModule([
        'login_label' => 'Login <Team>',
        'button_color' => '#123456',
        'button_text_color' => '#abc',
        'button_hover_color' => '#654321',
        'button_shape' => 'pill',
        'button_font' => 'serif',
        'button_font_size' => '1.25rem',
    ]);
    foreach (['Login &lt;Team&gt;', 'background-color:#123456', 'color:#abc', '--easyverein-admin-hover:#654321', 'border-radius:999px', 'font-family:serif', 'font-size:1.25rem'] as $expected) {
        checkAdmin(str_contains($custom, $expected), 'custom button renders ' . $expected);
    }
    checkAdmin(str_contains($custom, 'var(--easyverein-admin-hover)'), 'hover colour uses each button instance setting');
    $invalid = renderAdminModule(['button_color' => '#fff;display:none', 'button_font_size' => '1px;display:none']);
    checkAdmin(!str_contains($invalid, 'display:none'), 'invalid CSS values cannot inject declarations');
    checkAdmin(str_contains($invalid, 'background-color:#0d6efd') && str_contains($invalid, 'font-size:1rem'), 'invalid values use safe defaults');

    $manifest = simplexml_load_file(__DIR__ . '/../mod_easyverein_oidc_admin/mod_easyverein_oidc_admin.xml');
    foreach (['login_label', 'button_color', 'button_text_color', 'button_hover_color', 'button_shape', 'button_font', 'button_font_size'] as $field) {
        checkAdmin(count($manifest->xpath('//field[@name="' . $field . '"]')) === 1, 'module exposes ' . $field);
    }

    $app = new class {
        public string $client = 'administrator';
        public object $identity;
        public object $input;
        public object $session;
        public array $redirects = [];
        public array $messages = [];
        public array $loginOptions = [];
        public bool $acceptLogin = true;
        public function __construct() {
            $this->identity = (object) ['guest' => true, 'id' => 0];
            $this->input = new class {
                public string $flow = 'login';
                public function getCmd($key, $default) { return $this->flow; }
            };
            $this->session = new class {
                public array $values = [];
                public function set($key, $value) { $this->values[$key] = $value; }
            };
        }
        public function isClient($name) { return $name === $this->client; }
        public function getIdentity() { return $this->identity; }
        public function getSession() { return $this->session; }
        public function getLanguage() { return new class { public function load(...$args) {} }; }
        public function redirect($url) { $this->redirects[] = $url; }
        public function enqueueMessage($message, $type) { $this->messages[] = [$message, $type]; }
        public function login($credentials, $options) {
            $this->loginOptions = $options;
            checkAdmin($credentials['easyverein_oidc_ticket'] === $this->session->values['easyverein_oidc_login_ticket']['token'], 'ticket reaches Joomla');
            if ($this->acceptLogin) { $this->identity = (object) ['guest' => false, 'id' => 42]; }
            return $this->acceptLogin;
        }
    };
    \Joomla\CMS\Factory::$app = $app;
    \ModEasyvereinOidcAdminHelper::getAjax();
    checkAdmin(end($app->redirects) === 'https://provider.test/authorize', 'start redirects to provider');
    checkAdmin(\Ilarp\Component\EasyvereinOidc\Site\Service\OidcService::$redirectUri === 'https://example.test/sub/administrator/index.php?option=com_ajax&module=easyverein_oidc_admin&format=raw&flow=callback', 'callback preserves subdirectory');

    \Joomla\CMS\Session\Session::$valid = false;
    \ModEasyvereinOidcAdminHelper::getAjax();
    checkAdmin(end($app->messages)[1] === 'error', 'start requires CSRF token');
    \Joomla\CMS\Session\Session::$valid = true;
    $app->input->flow = 'callback';
    \Ilarp\Component\EasyvereinOidc\Site\Service\OidcService::$invalidState = true;
    \ModEasyvereinOidcAdminHelper::getAjax();
    checkAdmin(\Ilarp\Component\EasyvereinOidc\Site\Service\UserSyncService::$syncCalls === 0, 'invalid state never synchronizes');
    \Ilarp\Component\EasyvereinOidc\Site\Service\OidcService::$invalidState = false;
    \Joomla\CMS\Plugin\PluginHelper::$enabled = false;
    \ModEasyvereinOidcAdminHelper::getAjax();
    checkAdmin(\Ilarp\Component\EasyvereinOidc\Site\Service\UserSyncService::$syncCalls === 0, 'disabled authentication plugins prevent synchronization');
    \Joomla\CMS\Plugin\PluginHelper::$enabled = true;
    \Ilarp\Component\EasyvereinOidc\Site\Service\UserSyncService::$groups = [2];
    \ModEasyvereinOidcAdminHelper::getAjax();
    checkAdmin(\Ilarp\Component\EasyvereinOidc\Site\Service\UserSyncService::$syncCalls === 0, 'unprivileged mapped group denied before synchronization');

    \Ilarp\Component\EasyvereinOidc\Site\Service\UserSyncService::$groups = [7];
    $app->acceptLogin = false;
    \ModEasyvereinOidcAdminHelper::getAjax();
    checkAdmin(end($app->messages)[1] === 'error' && $app->session->values['easyverein_oidc_login_ticket'] === null, 'Joomla denial and ticket cleanup');
    $app->acceptLogin = true;
    \ModEasyvereinOidcAdminHelper::getAjax();
    checkAdmin($app->identity->id === 42 && $app->loginOptions['action'] === 'core.login.admin', 'mapped group logs in through Joomla');
    checkAdmin(end($app->redirects) === 'https://example.test/sub/administrator/index.php', 'success returns to backend');
    checkAdmin($app->session->values['easyverein_oidc_login_ticket'] === null, 'ticket cleaned after login');
    $app->identity = (object) ['guest' => true, 'id' => 0];
    \Ilarp\Component\EasyvereinOidc\Site\Service\UserSyncService::$groups = [8];
    \ModEasyvereinOidcAdminHelper::getAjax();
    checkAdmin($app->identity->id === 42, 'mapped super user group is accepted');
    $before = \Ilarp\Component\EasyvereinOidc\Site\Service\UserSyncService::$syncCalls;
    \ModEasyvereinOidcAdminHelper::getAjax();
    checkAdmin(\Ilarp\Component\EasyvereinOidc\Site\Service\UserSyncService::$syncCalls === $before, 'existing administrator session is not replaced');
    echo "Administrator login tests passed.\n";
}
