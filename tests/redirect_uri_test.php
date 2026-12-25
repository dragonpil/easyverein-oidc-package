<?php

declare(strict_types=1);

namespace Joomla\Registry {
    class Registry {
        public function __construct(private array $values = []) {}
        public function get($key, $default = null) { return $this->values[$key] ?? $default; }
    }
}
namespace Joomla\CMS\Uri {
    class Uri {
        public static string $root = '';
        public static string $base = '';
        public static function root(): string { return self::$root; }
        public static function base(): string { return self::$base; }
    }
}
namespace Joomla\CMS\Component {
    class ComponentHelper {
        public static \Joomla\Registry\Registry $params;
        public static function getParams($component) { return self::$params; }
    }
}
namespace Joomla\CMS\Form\Field {
    class TextField {
        protected $id = 'redirect-uri';
        protected $element;
        public function configure(string $client): void {
            $this->element = new \SimpleXMLElement('<field client="' . $client . '" />');
        }
        public function render(): string { return $this->getInput(); }
    }
}
namespace Joomla\CMS\MVC\Controller {
    class BaseController {}
}
namespace {
    use Ilarp\Component\EasyvereinOidc\Administrator\Controller\MappingController;
    use Ilarp\Component\EasyvereinOidc\Administrator\Field\ComputedredirectField;
    use Ilarp\Component\EasyvereinOidc\Site\Service\OidcService;
    use Ilarp\Component\EasyvereinOidc\Site\Service\RedirectUri;
    use Joomla\CMS\Component\ComponentHelper;
    use Joomla\CMS\Uri\Uri;
    use Joomla\Registry\Registry;

    define('_JEXEC', 1);
    require __DIR__ . '/../com_easyverein_oidc/site/src/Service/RedirectUri.php';
    require __DIR__ . '/../com_easyverein_oidc/site/src/Service/OidcService.php';
    require __DIR__ . '/../com_easyverein_oidc/administrator/src/Controller/MappingController.php';
    require __DIR__ . '/../com_easyverein_oidc/administrator/src/Field/ComputedredirectField.php';

    function checkRedirect(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    $runtimeFrontend = new \ReflectionMethod(OidcService::class, 'getRedirectUri');
    $runtimeClaimTest = new \ReflectionMethod(MappingController::class, 'adminCallbackUri');
    $field = new ComputedredirectField();
    foreach ([
        ['https://example.test/', 'https://example.test/administrator/', 'https://example.test'],
        ['https://example.test/sub/', 'https://example.test/sub/administrator/', 'https://example.test/sub'],
        ['https://example.test/sub/administrator/', 'https://example.test/sub/administrator/', 'https://example.test/sub'],
    ] as [$root, $base, $site]) {
        Uri::$root = $root;
        Uri::$base = $base;
        ComponentHelper::$params = new Registry();
        $urls = [
            '' => $site . '/index.php?option=com_easyverein_oidc&task=auth.callback',
            'administrator' => $site . '/administrator/index.php?option=com_ajax&module=easyverein_oidc_admin&format=raw&flow=callback',
            'claim-test' => $site . '/administrator/index.php?option=com_easyverein_oidc&task=mapping.callback',
        ];
        checkRedirect($runtimeFrontend->invoke(new OidcService(ComponentHelper::$params)) === $urls[''], 'frontend uses displayed URI');
        checkRedirect(RedirectUri::administrator() === $urls['administrator'], 'administrator uses displayed URI');
        checkRedirect($runtimeClaimTest->invoke(new MappingController()) === $urls['claim-test'], 'claim test uses displayed URI');
        foreach ($urls as $client => $expected) {
            $field->configure($client);
            $rendered = $field->render();
            checkRedirect(str_contains($rendered, htmlspecialchars($expected, ENT_QUOTES, 'UTF-8')), 'full escaped URI displayed for ' . $client);
            checkRedirect(str_contains($rendered, '<output ') && !str_contains($rendered, '<input '), 'URI shown as readable non-input output');
        }
    }

    ComponentHelper::$params = new Registry(['redirect_uri' => 'https://legacy.test/callback?foo=1&bar=2']);
    $field->configure('');
    checkRedirect(str_contains($field->render(), 'https://legacy.test/callback?foo=1&amp;bar=2'), 'legacy configured frontend URI displayed safely');
    checkRedirect($runtimeFrontend->invoke(new OidcService(ComponentHelper::$params)) === 'https://legacy.test/callback?foo=1&bar=2', 'legacy frontend URI preserved');
    foreach (['/../com_easyverein_oidc/administrator/config.xml', '/../com_easyverein_oidc/easyverein_oidc.xml'] as $path) {
        $xml = simplexml_load_file(__DIR__ . $path);
        foreach (['computed_redirect_uri', 'computed_admin_redirect_uri', 'computed_claim_redirect_uri'] as $name) {
            checkRedirect(count($xml->xpath('//field[@name="' . $name . '"]')) === 1, 'configuration declares ' . $name);
        }
        $guide = $xml->xpath('//fieldset[@name="admin_setup"]');
        checkRedirect(count($guide) === 1, 'configuration declares administrator setup tab');
        checkRedirect(count($guide[0]->field) === 7, 'setup tab contains all steps and safety checks');
        checkRedirect(count($guide[0]->xpath('field[@name="setup_frontend"]')) === 1, 'setup tab includes frontend instructions');
        checkRedirect(count($guide[0]->xpath('field[@name="admin_setup_module"]')) === 1, 'setup tab includes administrator instructions');
        foreach (['en-GB', 'de-DE', 'it-IT', 'fr-FR', 'es-ES'] as $locale) {
            $catalog = parse_ini_file(__DIR__ . '/../com_easyverein_oidc/administrator/language/' . $locale . '/' . $locale . '.com_easyverein_oidc.ini', false, INI_SCANNER_RAW);
            checkRedirect(is_array($catalog), 'valid component catalog for ' . $locale);
            checkRedirect(!empty($catalog[(string) $guide[0]['label']]), 'translated setup tab for ' . $locale);
            foreach ($guide[0]->field as $note) {
                checkRedirect((string) $note['type'] === 'note', 'setup instructions do not create settings');
                foreach (['label', 'description'] as $attribute) {
                    checkRedirect(!empty($catalog[(string) $note[$attribute]]), 'translated setup ' . $attribute . ' for ' . $locale);
                }
            }
        }
    }
    echo "Redirect URI tests passed.\n";
}
