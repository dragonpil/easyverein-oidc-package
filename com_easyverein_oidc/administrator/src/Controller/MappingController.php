<?php

/*
 * @copyright (C) 2026 Robert Banniza
 * @license GNU General Public License version 3 or later; see LICENSE.txt
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Ilarp\Component\EasyvereinOidc\Administrator\Controller;

use Ilarp\Component\EasyvereinOidc\Site\Service\ClaimMerger;
use Ilarp\Component\EasyvereinOidc\Site\Service\OidcService;
use Ilarp\Component\EasyvereinOidc\Site\Service\Pkce;
use Ilarp\Component\EasyvereinOidc\Site\Service\RedirectUri;
use Ilarp\Component\EasyvereinOidc\Site\Service\TokenRequest;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Session\Session;

\defined('_JEXEC') or die;

final class MappingController extends BaseController
{
    public function seedconfig(): void
    {
        $app = Factory::getApplication();
        $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);

        if (!Session::checkToken('post')) {
            $app->setHeader('status', '403', true);
            echo json_encode(['ok' => false, 'message' => 'Ungueltiges CSRF-Token.'], JSON_UNESCAPED_UNICODE);
            $app->close();
        }

        // Old cached pages may still call this endpoint. Never retain their credentials.
        $app->getSession()->set('easyverein_oidc_admin_map_overrides', null);

        echo json_encode([
            'ok' => true,
            'authorizeUrl' => 'index.php?option=com_easyverein_oidc&task=mapping.authorize&' . Session::getFormToken() . '=1',
        ], JSON_UNESCAPED_UNICODE);
        $app->close();
    }

    public function authorize(): void
    {
        $app = Factory::getApplication();
        if (!Session::checkToken('get')) {
            throw new \RuntimeException('Ungueltiges CSRF-Token.');
        }

        $app->getSession()->set('easyverein_oidc_admin_map_overrides', null);
        $app->getSession()->set('easyverein_oidc_admin_map_diagnostic', null);
        $app->getSession()->set('easyverein_oidc_admin_map_claim_diagnostic', null);
        $app->getSession()->set('easyverein_oidc_admin_map_claims', []);
        $params = ComponentHelper::getParams('com_easyverein_oidc');
        $discovery = $this->discover($params);
        $clientId = $this->requiredParam($params, ['client_id', 'oidc_client_id', 'oidcClientId'], 'client_id');
        $scopes = $this->resolveParam($params, ['scopes'], 'openid profile myself custom');

        $session = $app->getSession();
        $state = $this->randomToken();
        $nonce = $this->randomToken();
        $verifier = Pkce::verifier();
        $session->set('easyverein_oidc_admin_map_state', $state);
        $session->set('easyverein_oidc_admin_map_nonce', $nonce);
        $session->set('easyverein_oidc_admin_map_pkce_verifier', $verifier);

        $query = [
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => $this->adminCallbackUri(),
            'scope' => $scopes,
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => Pkce::challenge($verifier),
            'code_challenge_method' => 'S256',
        ];

        $prompt = $this->resolveParam($params, ['auth_prompt'], '');
        if ($prompt !== '') {
            $query['prompt'] = $prompt;
        }

        $app->redirect((string) $discovery['authorization_endpoint'] . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986));
        $app->close();
    }

    public function callback(): void
    {
        $app = Factory::getApplication();
        $params = ComponentHelper::getParams('com_easyverein_oidc');

        try {
            $session = $app->getSession();
            $state = trim((string) $app->input->getString('state', ''));
            $expectedState = trim((string) $session->get('easyverein_oidc_admin_map_state', ''));
            if ($state === '' || $expectedState === '' || !hash_equals($expectedState, $state)) {
                throw new \RuntimeException('Ungueltiger state im Mapping-Callback.');
            }

            $nonce = (string) $session->get('easyverein_oidc_admin_map_nonce', '');
            $verifier = (string) $session->get('easyverein_oidc_admin_map_pkce_verifier', '');
            $session->set('easyverein_oidc_admin_map_state', null);
            $session->set('easyverein_oidc_admin_map_nonce', null);
            $session->set('easyverein_oidc_admin_map_pkce_verifier', null);
            if ($verifier === '') {
                throw new \RuntimeException('PKCE-Verifier fehlt. Bitte Claim-Test erneut starten.');
            }

            $code = trim((string) $app->input->getString('code', ''));
            if ($code === '') {
                $error = trim((string) $app->input->getString('error', 'authorization_failed'));
                $errorDescription = trim((string) $app->input->getString('error_description', ''));
                throw new \RuntimeException($error . ($errorDescription !== '' ? ': ' . $errorDescription : ''));
            }

            $discovery = $this->discover($params);
            $tokenData = $this->exchangeCode($params, $code, (string) $discovery['token_endpoint'], $verifier);

            $idToken = trim((string) ($tokenData['id_token'] ?? ''));
            if ($idToken === '') {
                throw new \RuntimeException('Kein id_token erhalten.');
            }
            $claims = (new OidcService($params))->validatedIdTokenClaims(
                $idToken,
                $discovery,
                $nonce
            );

            $accessToken = trim((string) ($tokenData['access_token'] ?? ''));
            if ($accessToken !== '' && isset($discovery['userinfo_endpoint']) && is_string($discovery['userinfo_endpoint']) && trim((string) $discovery['userinfo_endpoint']) !== '') {
                $userinfo = $this->fetchJson((string) $discovery['userinfo_endpoint'], ['Authorization: Bearer ' . $accessToken]);
                if (!isset($userinfo['sub']) || !is_string($userinfo['sub']) || !hash_equals($claims['sub'], $userinfo['sub'])) {
                    throw new \RuntimeException('UserInfo-Subject passt nicht zum ID-Token.');
                }
                $claims = ClaimMerger::merge($claims, $userinfo);
            }

            if ($claims === []) {
                throw new \RuntimeException('Keine Claims in ID-Token/UserInfo gefunden.');
            }

            $flat = [];
            $this->flattenClaims($claims, '', $flat);
            $entries = [];
            foreach ($flat as $path => $value) {
                $entries[] = [
                    'path' => $path,
                    'value' => is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE),
                ];
            }
            usort($entries, static fn(array $a, array $b): int => strcmp($a['path'], $b['path']));

            $session->set('easyverein_oidc_admin_map_claims', $entries);
            $session->set('easyverein_oidc_admin_map_state', null);
            $session->set('easyverein_oidc_admin_map_nonce', null);
            $session->set('easyverein_oidc_admin_map_overrides', null);

            $app->enqueueMessage('Claims erfolgreich geladen: ' . count($entries), 'message');
        } catch (\Throwable $e) {
            $app->getSession()->set('easyverein_oidc_admin_map_overrides', null);
            $app->getSession()->set('easyverein_oidc_admin_map_state', null);
            $app->getSession()->set('easyverein_oidc_admin_map_nonce', null);
            $app->getSession()->set('easyverein_oidc_admin_map_pkce_verifier', null);
            $app->enqueueMessage('Claim-Test fehlgeschlagen: ' . $e->getMessage(), 'error');
        }

        $app->redirect('index.php?option=com_config&view=component&component=com_easyverein_oidc');
        $app->close();
    }

    public function cachedclaims(): void
    {
        $app = Factory::getApplication();
        $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);

        if (!Session::checkToken('get')) {
            $app->setHeader('status', '403', true);
            echo json_encode(['ok' => false, 'message' => 'Ungueltiges CSRF-Token.'], JSON_UNESCAPED_UNICODE);
            $app->close();
        }

        $claims = $app->getSession()->get('easyverein_oidc_admin_map_claims', []);
        if (!is_array($claims)) {
            $claims = [];
        }

        echo json_encode([
            'ok' => true,
            'claims' => $claims,
            'sampleCount' => count($claims),
        ], JSON_UNESCAPED_UNICODE);
        $app->close();
    }

    public function testclaims(): void
    {
        $this->cachedclaims();
    }

    private function discover($params): array
    {
        $configUrl = $this->resolveParam($params, ['openid_configuration_url'], '');
        if ($configUrl === '') {
            $configUrl = 'https://easyverein.com/oauth2/.well-known/openid-configuration';
        }

        $discovery = $this->fetchJson($configUrl);
        foreach (['authorization_endpoint', 'token_endpoint', 'jwks_uri', 'issuer'] as $requiredKey) {
            if (!isset($discovery[$requiredKey]) || !is_string($discovery[$requiredKey]) || trim((string) $discovery[$requiredKey]) === '') {
                throw new \RuntimeException('Discovery-Parameter fehlt: ' . $requiredKey);
            }
        }

        return $discovery;
    }

    private function exchangeCode($params, string $code, string $tokenEndpoint, string $verifier): array
    {
        $clientId = $this->requiredParam($params, ['client_id', 'oidc_client_id', 'oidcClientId'], 'client_id');
        $clientSecret = $this->requiredParam($params, ['client_secret', 'oidc_client_secret', 'oidcClientSecret'], 'client_secret');

        $method = (string) $params->get('token_auth_method', 'client_secret_post');
        $request = TokenRequest::build($method, $clientId, $clientSecret, $code, $this->adminCallbackUri(), $verifier);

        $responsePost = $this->httpRequest(
            $tokenEndpoint,
            'POST',
            $request['headers'],
            $request['body']
        );

        if ($responsePost['status'] >= 200 && $responsePost['status'] < 300) {
            $decoded = json_decode($responsePost['body'], true);
            if (!is_array($decoded)) {
                throw new \RuntimeException('Tokenendpoint lieferte ungueltiges JSON.');
            }

            return $decoded;
        }

        $postDetail = $this->tokenErrorDetail($responsePost);
        throw new \RuntimeException('Tokenendpoint Fehler: HTTP ' . $responsePost['status'] . ($postDetail !== '' ? ' - ' . $postDetail : '') . ' (' . $method . '; gespeicherte Komponentenoptionen)');
    }

    private function tokenErrorDetail(array $response): string
    {
        $detail = '';
        $decodedError = json_decode((string) ($response['body'] ?? ''), true);
        if (is_array($decodedError)) {
            $providerError = (string) ($decodedError['error'] ?? '');
            $detail = preg_match('/^[a-zA-Z0-9_]{1,80}$/', $providerError) ? $providerError : '';
        }

        return $detail;
    }

    private function requiredParam($params, array $keys, string $label): string
    {
        $value = $this->resolveParam($params, $keys, '');
        if ($value !== '') {
            return $value;
        }

        throw new \RuntimeException($label . ' fehlt. Bitte in Komponenten -> EasyVerein OIDC -> Optionen Client-ID/Client-Secret eintragen und zuerst speichern.');
    }

    private function resolveParam($params, array $keys, string $default): string
    {
        foreach ($keys as $key) {
            $value = (string) $params->get($key, '');
            if (!in_array($key, ['client_secret', 'oidc_client_secret', 'oidcClientSecret'], true)) {
                $value = trim($value);
            }
            if ($value !== '') {
                return $value;
            }
        }

        return $default;
    }


    private function adminCallbackUri(): string
    {
        return RedirectUri::claimTest();
    }

    private function fetchJson(string $url, array $headers = []): array
    {
        $response = $this->httpRequest($url, 'GET', array_merge(['Accept: application/json'], $headers));
        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw new \RuntimeException('HTTP ' . $response['status'] . ' beim Abruf: ' . $url);
        }

        $decoded = json_decode($response['body'], true);
        if (!is_array($decoded)) {
            throw new \RuntimeException('Ungueltiges JSON von: ' . $url);
        }

        return $decoded;
    }

    private function flattenClaims(array $source, string $prefix, array &$target): void
    {
        foreach ($source as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix . '.' . (string) $key;
            if (is_array($value)) {
                if ($value === []) {
                    $target[$path] = '';
                    continue;
                }
                $this->flattenClaims($value, $path, $target);
                continue;
            }
            $target[$path] = $value;
        }
    }

    private function httpRequest(string $url, string $method, array $headers = [], ?string $body = null): array
    {
        if (strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https') {
            throw new \RuntimeException('OIDC-Endpunkte muessen HTTPS verwenden.');
        }
        $ch = curl_init($url);
        if ($ch === false) {
            throw new \RuntimeException('cURL konnte nicht initialisiert werden.');
        }

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $bodyOut = curl_exec($ch);
        if ($bodyOut === false) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new \RuntimeException('HTTP-Request fehlgeschlagen: ' . $error);
        }

        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return ['status' => $status, 'body' => (string) $bodyOut];
    }

    private function randomToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
    }

}
