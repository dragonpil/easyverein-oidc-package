<?php

declare(strict_types=1);

namespace Joomla\Event {
    interface SubscriberInterface {}
}
namespace Joomla\Registry {
    class Registry {
        public function __construct(private array $values = []) {}
        public function get($key, $default = null) { return $this->values[$key] ?? $default; }
    }
}
namespace Joomla\CMS\Uri {
    class Uri { public static function root() { return 'https://example.test/sub/'; } }
}
namespace Joomla\CMS\Authentication {
    class Authentication { public const STATUS_SUCCESS = 1; }
}
namespace Joomla\CMS\Plugin {
    class CMSPlugin {
        public $app;
        public function getApplication() { return $this->app; }
    }
}
namespace Joomla\CMS\User {
    trait UserFactoryAwareTrait {
        public $userFactory;
        public function getUserFactory() { return $this->userFactory; }
    }
}
namespace Joomla\CMS\Event\User {
    class AuthenticationEvent {
        public $response;
        public $stopped = false;
        public function __construct(public array $credentials) { $this->response = new \stdClass(); }
        public function getCredentials() { return $this->credentials; }
        public function getAuthenticationResponse() { return $this->response; }
        public function stopPropagation() { $this->stopped = true; }
    }
}
namespace {
    define('_JEXEC', 1);
    require __DIR__ . '/../com_easyverein_oidc/site/src/Service/Pkce.php';
    require __DIR__ . '/../com_easyverein_oidc/site/src/Service/TokenRequest.php';
    require __DIR__ . '/../com_easyverein_oidc/site/src/Service/RedirectUri.php';
    require __DIR__ . '/../com_easyverein_oidc/site/src/Service/OidcService.php';
    require __DIR__ . '/../plg_authentication_easyverein_oidc/src/Extension/EasyvereinOidc.php';

    function check(bool $value, string $message): void {
        if (!$value) { throw new \RuntimeException($message); }
    }

    $verifier = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
    check(\Ilarp\Component\EasyvereinOidc\Site\Service\Pkce::challenge($verifier) === 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM', 'RFC 7636 challenge');
    $generated = \Ilarp\Component\EasyvereinOidc\Site\Service\Pkce::verifier();
    check((bool) preg_match('/^[A-Za-z0-9._~-]{43,128}$/D', $generated), 'verifier format');
    check($generated !== \Ilarp\Component\EasyvereinOidc\Site\Service\Pkce::verifier(), 'verifier randomness');
    $oidcClass = \Ilarp\Component\EasyvereinOidc\Site\Service\OidcService::class;
    $redirect = new \ReflectionMethod($oidcClass, 'getRedirectUri');
    $params = new \Joomla\Registry\Registry(['redirect_uri' => 'https://example.test/custom']);
    check($redirect->invoke(new $oidcClass($params)) === 'https://example.test/custom', 'configured frontend redirect remains unchanged');
    $adminCallback = 'https://example.test/sub/administrator/index.php?option=com_ajax&module=easyverein_oidc_admin&format=raw&flow=callback';
    check($redirect->invoke(new $oidcClass($params, $adminCallback)) === $adminCallback, 'administrator uses its own redirect even with legacy frontend setting');

    $requestClass = \Ilarp\Component\EasyvereinOidc\Site\Service\TokenRequest::class;
    $id = 'id: +%';
    $secret = " secret:&+%\n";
    $post = $requestClass::build('client_secret_post', $id, $secret, 'the-code', 'https://example.test/cb?a=b', $generated);
    parse_str($post['body'], $postBody);
    check($postBody['client_id'] === $id && $postBody['client_secret'] === $secret, 'post credentials round trip');
    check($postBody['code'] === 'the-code' && $postBody['code_verifier'] === $generated, 'post code and verifier');
    check(count($post['headers']) === 2, 'post has no authorization header');
    $basic = $requestClass::build('client_secret_basic', $id, $secret, 'the-code', 'https://example.test/cb?a=b', $generated);
    parse_str($basic['body'], $basicBody);
    check(!array_key_exists('client_id', $basicBody) && !array_key_exists('client_secret', $basicBody), 'no duplicated credentials');
    check($basicBody['code'] === 'the-code' && $basicBody['code_verifier'] === $generated, 'basic code and verifier');
    check($basic['headers'][2] === 'Authorization: Basic ' . base64_encode('id%3A+%2B%25:+secret%3A%26%2B%25%0A'), 'RFC 6749 basic credential encoding');
    $longSecret = str_repeat('abc123', 25);
    $longPost = $requestClass::build('client_secret_post', $id, $longSecret, 'the-code', 'https://example.test/cb', $generated);
    parse_str($longPost['body'], $longBody);
    check($longBody['client_secret'] === $longSecret, 'long secret round trip');
    foreach (['/../com_easyverein_oidc/administrator/config.xml', '/../com_easyverein_oidc/easyverein_oidc.xml'] as $configPath) {
        $xml = simplexml_load_file(__DIR__ . $configPath);
        $secretFields = $xml->xpath('//field[@name="client_secret"]');
        check(count($secretFields) === 1 && (int) $secretFields[0]['maxlength'] >= strlen($longSecret), 'secret field accepts long secrets');
        check((string) $secretFields[0]['filter'] === 'raw', 'secret field uses raw filter');
    }
    try {
        $requestClass::build('unknown', $id, $secret, 'the-code', 'https://example.test/cb', $generated);
        throw new \RuntimeException('invalid method accepted');
    } catch (\RuntimeException $e) {
        check($e->getMessage() === 'Unbekannte Tokenendpoint-Authentifizierungsmethode.', 'invalid method rejected');
    }

    $session = new class {
        public array $values = [];
        public function get($key) { return $this->values[$key] ?? null; }
        public function set($key, $value) { $this->values[$key] = $value; }
    };
    $app = new class($session) {
        public string $client = 'site';
        public bool $offline = false;
        public function __construct(public $session) {}
        public function isClient($name) { return $name === $this->client; }
        public function getSession() { return $this->session; }
        public function get($key) { return $this->offline; }
    };
    $user = new class {
        public int $id = 7;
        public int $block = 0;
        public string $username = 'member';
        public string $name = 'Member';
        public string $email = 'member@example.invalid';
        public function getParam($key) { return ''; }
        public function authorise($action) { return false; }
    };
    $factory = new class($user) {
        public function __construct(public $user) {}
        public function loadUserById($id) { return $this->user; }
    };
    $plugin = new \Ilarp\Plugin\Authentication\EasyvereinOidc\Extension\EasyvereinOidc();
    $plugin->app = $app;
    $plugin->userFactory = $factory;
    $credentials = ['username' => 'member', 'easyverein_oidc_ticket' => 'random-ticket'];
    $setTicket = static function ($token, $expires) use ($session): void {
        $session->set('easyverein_oidc_login_ticket', ['token' => $token, 'user_id' => 7, 'expires' => $expires]);
    };
    $attempt = static function ($creds) use ($plugin) {
        $event = new \Joomla\CMS\Event\User\AuthenticationEvent($creds);
        $plugin->onUserAuthenticate($event);
        return $event;
    };

    $setTicket('random-ticket', time() + 60);
    $event = $attempt(['username' => 'member', 'password' => 'ordinary-login']);
    check(!$event->stopped && $session->get('easyverein_oidc_login_ticket') !== null, 'normal login unaffected');
    $event = $attempt($credentials);
    check($event->stopped && $event->response->status === 1 && $event->response->username === 'member', 'valid ticket');
    check($session->get('easyverein_oidc_login_ticket') === null && !$attempt($credentials)->stopped, 'ticket replay');
    $setTicket('other-ticket', time() + 60);
    check(!$attempt($credentials)->stopped && $session->get('easyverein_oidc_login_ticket') === null, 'wrong ticket');
    $setTicket('random-ticket', time() - 1);
    check(!$attempt($credentials)->stopped, 'expired ticket');
    $setTicket('random-ticket', time() + 60);
    $user->block = 1;
    check(!$attempt($credentials)->stopped, 'blocked user');
    $user->block = 0;
    $app->client = 'administrator';
    $app->offline = true;
    $setTicket('random-ticket', time() + 60);
    check($attempt($credentials)->stopped, 'administrator ticket works when frontend is offline');
    $setTicket('random-ticket', time() + 60);
    check(!$attempt(['username' => 'member', 'password' => 'normal'])->stopped, 'ordinary administrator login unaffected');
    $app->client = 'api';
    check(!$attempt($credentials)->stopped, 'ticket rejected outside site and administrator');
    echo "PKCE and authentication plugin tests passed.\n";
}