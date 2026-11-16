<?php

declare(strict_types=1);

namespace Ilarp\Component\EasyvereinOidc\Site\Service;

use Joomla\CMS\Factory;
use Joomla\Registry\Registry;
use Joomla\CMS\Uri\Uri;

final class OidcService
{
    private Registry $params;
    private ?string $redirectUri;

    public function __construct(Registry $params, ?string $redirectUri = null)
    {
        $this->params = $params;
        $this->redirectUri = $redirectUri;
    }

    public function buildAuthorizationUrl(): string
    {
        $discovery = $this->discover();
        $session = Factory::getApplication()->getSession();
        $clientId = $this->getRequiredParam(['client_id', 'oidc_client_id', 'oidcClientId'], 'client_id');
        $state = $this->randomToken();
        $nonce = $this->randomToken();
        $verifier = Pkce::verifier();

        $session->set('easyverein_oidc_state', $state);
        $session->set('easyverein_oidc_nonce', $nonce);
        $session->set('easyverein_oidc_pkce_verifier', $verifier);

        $query = [
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => $this->getRedirectUri(),
            'scope' => trim((string) $this->params->get('scopes', 'openid profile myself custom')),
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => Pkce::challenge($verifier),
            'code_challenge_method' => 'S256',
        ];

        $prompt = trim((string) $this->params->get('auth_prompt', ''));
        if ($prompt !== '') {
            $query['prompt'] = $prompt;
        }

        return (string) $discovery['authorization_endpoint'] . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    public function handleCallback(): array
    {
        $app = Factory::getApplication();
        $session = $app->getSession();
        $input = $app->input;

        $state = trim((string) $input->getString('state', ''));
        $expectedState = trim((string) $session->get('easyverein_oidc_state', ''));
        if ($state === '' || $expectedState === '' || !hash_equals($expectedState, $state)) {
            throw new \RuntimeException('Ungueltiger state.');
        }

        // Consume the transaction once, including on provider or token errors.
        $nonce = (string) $session->get('easyverein_oidc_nonce', '');
        $verifier = (string) $session->get('easyverein_oidc_pkce_verifier', '');
        $session->set('easyverein_oidc_state', null);
        $session->set('easyverein_oidc_nonce', null);
        $session->set('easyverein_oidc_pkce_verifier', null);
        if ($verifier === '') {
            throw new \RuntimeException('PKCE-Verifier fehlt. Bitte Anmeldung erneut starten.');
        }

        $code = trim((string) $input->getString('code', ''));
        if ($code === '') {
            $error = trim((string) $input->getString('error', 'authorization_failed'));
            $description = trim((string) $input->getString('error_description', ''));
            throw new \RuntimeException($error . ($description !== '' ? ': ' . $description : ''));
        }

        $discovery = $this->discover();
        $tokenData = $this->exchangeCode($code, (string) $discovery['token_endpoint'], $verifier);

        $idToken = (string) ($tokenData['id_token'] ?? '');
        if ($idToken === '') {
            throw new \RuntimeException('Kein id_token erhalten.');
        }

        $claims = $this->validatedIdTokenClaims($idToken, $discovery, $nonce);
        $accessToken = (string) ($tokenData['access_token'] ?? '');
        if ($accessToken !== '' && isset($discovery['userinfo_endpoint']) && is_string($discovery['userinfo_endpoint'])) {
            try {
                $userinfo = $this->fetchJson((string) $discovery['userinfo_endpoint'], ['Authorization: Bearer ' . $accessToken]);
                if (is_array($userinfo) && isset($userinfo['sub']) && is_string($userinfo['sub']) && hash_equals($claims['sub'], $userinfo['sub'])) {
                    $claims = ClaimMerger::merge($claims, $userinfo);
                }
            } catch (\Throwable $e) {
                // Best effort, ID token claims remain authoritative.
            }
        }

        return [
            'id_token' => $idToken,
            'access_token' => $accessToken,
            'claims' => $claims,
        ];
    }

    public function buildLogoutUrl(string $idTokenHint = ''): string
    {
        $logoutEndpoint = trim((string) $this->params->get('logout_uri', ''));

        if ($logoutEndpoint === '') {
            $discovery = $this->discover();
            $logoutEndpoint = trim((string) ($discovery['end_session_endpoint'] ?? ''));
        }

        if ($logoutEndpoint === '') {
            return '';
        }

        $query = [];
        $postLogoutRedirect = trim((string) $this->params->get('post_logout_redirect_uri', ''));
        if ($postLogoutRedirect !== '') {
            $query['post_logout_redirect_uri'] = $postLogoutRedirect;
        }
        if ($idTokenHint !== '') {
            $query['id_token_hint'] = $idTokenHint;
        }

        if ($query === []) {
            return $logoutEndpoint;
        }

        $separator = str_contains($logoutEndpoint, '?') ? '&' : '?';
        return $logoutEndpoint . $separator . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    private function discover(): array
    {
        $configUrl = trim((string) $this->params->get('openid_configuration_url', ''));
        if ($configUrl === '') {
            $configUrl = 'https://easyverein.com/oauth2/.well-known/openid-configuration';
        }

        $discovery = $this->fetchJson($configUrl);
        foreach (['authorization_endpoint', 'token_endpoint', 'jwks_uri', 'issuer'] as $requiredKey) {
            if (!isset($discovery[$requiredKey]) || !is_string($discovery[$requiredKey]) || trim($discovery[$requiredKey]) === '') {
                throw new \RuntimeException('Discovery-Parameter fehlt: ' . $requiredKey);
            }
        }

        return $discovery;
    }

    private function exchangeCode(string $code, string $tokenEndpoint, string $verifier): array
    {
        $clientId = $this->getRequiredParam(['client_id', 'oidc_client_id', 'oidcClientId'], 'client_id');
        $clientSecret = $this->getRequiredParam(['client_secret', 'oidc_client_secret', 'oidcClientSecret'], 'client_secret');
        $redirectUri = $this->getRedirectUri();
        $method = (string) $this->params->get('token_auth_method', 'client_secret_post');
        $request = TokenRequest::build($method, $clientId, $clientSecret, $code, $redirectUri, $verifier);

        $response = $this->httpRequest(
            $tokenEndpoint,
            'POST',
            $request['headers'],
            $request['body']
        );

        if ($response['status'] < 200 || $response['status'] >= 300) {
            $error = json_decode($response['body'], true);
            $providerError = is_array($error) && is_string($error['error'] ?? null) ? $error['error'] : '';
            $detail = preg_match('/^[a-zA-Z0-9_]{1,80}$/', $providerError) ? ' - ' . $providerError : '';
            throw new \RuntimeException('Tokenendpoint Fehler: HTTP ' . $response['status'] . $detail . ' (' . $method . '; PKCE S256)');
        }

        $decoded = json_decode($response['body'], true);
        if (!is_array($decoded)) {
            throw new \RuntimeException('Tokenendpoint lieferte ungultiges JSON.');
        }

        return $decoded;
    }

    private function getRedirectUri(): string
    {
        if ($this->redirectUri !== null) {
            return $this->redirectUri;
        }

        $configured = trim((string) $this->params->get('redirect_uri', ''));
        if ($configured !== '') {
            return $configured;
        }

        $root = rtrim(Uri::root(), '/');
        $root = preg_replace('#/administrator$#', '', $root);
        if (!is_string($root) || $root === '') {
            throw new \RuntimeException('Redirect-URI konnte nicht automatisch berechnet werden.');
        }

        return $root . '/index.php?option=com_easyverein_oidc&task=auth.callback';
    }

    private function getRequiredParam(array $keys, string $label): string
    {
        foreach ($keys as $key) {
            $value = (string) $this->params->get($key, '');
            if ($label !== 'client_secret') {
                $value = trim($value);
            }
            if ($value !== '') {
                return $value;
            }
        }

        throw new \RuntimeException($label . ' fehlt. Bitte in den Komponenten-Optionen speichern.');
    }

    public function validatedIdTokenClaims(string $idToken, array $discovery, string $nonceExpected): array
    {
        $decoded = $this->decodeJwt($idToken);
        $this->verifyIdToken($decoded, $discovery, $nonceExpected);

        return $decoded['payload'];
    }

    private function verifyIdToken(array $decoded, array $discovery, string $nonceExpected): void
    {
        $header = $decoded['header'];
        $payload = $decoded['payload'];

        if ((string) ($header['alg'] ?? '') !== 'RS256') {
            throw new \RuntimeException('Nur RS256 wird unterstuetzt.');
        }

        $kid = (string) ($header['kid'] ?? '');
        if ($kid === '') {
            throw new \RuntimeException('ID-Token enthaelt kein kid.');
        }

        $jwks = $this->fetchJson((string) $discovery['jwks_uri']);
        $keys = is_array($jwks['keys'] ?? null) ? $jwks['keys'] : [];
        $jwk = null;
        foreach ($keys as $key) {
            if (is_array($key) && (string) ($key['kid'] ?? '') === $kid) {
                $jwk = $key;
                break;
            }
        }

        if ($jwk === null) {
            throw new \RuntimeException('Kein passender JWKS-Key gefunden.');
        }

        $pem = $this->rsaJwkToPem($jwk);
        $result = openssl_verify((string) $decoded['signingInput'], (string) $decoded['signature'], $pem, OPENSSL_ALGO_SHA256);
        if ($result !== 1) {
            throw new \RuntimeException('ID-Token Signatur ist ungueltig.');
        }

        if ((string) ($payload['iss'] ?? '') !== (string) $discovery['issuer']) {
            throw new \RuntimeException('Issuer passt nicht.');
        }

        if (!isset($payload['sub']) || !is_string($payload['sub']) || $payload['sub'] === '') {
            throw new \RuntimeException('ID-Token enthaelt keinen gueltigen Subject.');
        }

        $audience = $payload['aud'] ?? null;
        $audiences = is_array($audience) ? $audience : [$audience];
        $clientId = $this->getRequiredParam(['client_id', 'oidc_client_id', 'oidcClientId'], 'client_id');
        if (!in_array($clientId, array_map(static fn($v): string => (string) $v, $audiences), true)) {
            throw new \RuntimeException('Audience passt nicht.');
        }
        if ((count($audiences) > 1 || isset($payload['azp'])) && ($payload['azp'] ?? null) !== $clientId) {
            throw new \RuntimeException('Authorized party passt nicht.');
        }

        $now = time();
        $exp = (int) ($payload['exp'] ?? 0);
        if ($exp <= 0 || $exp < ($now - 60)) {
            throw new \RuntimeException('ID-Token ist abgelaufen.');
        }

        $nonceGot = (string) ($payload['nonce'] ?? '');
        if ($nonceExpected === '' || $nonceGot === '' || !hash_equals($nonceExpected, $nonceGot)) {
            throw new \RuntimeException('Nonce passt nicht.');
        }
    }

    private function decodeJwt(string $jwt): array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            throw new \RuntimeException('Ungueltiges JWT-Format.');
        }

        $header = json_decode($this->base64UrlDecode($parts[0]), true);
        $payload = json_decode($this->base64UrlDecode($parts[1]), true);
        if (!is_array($header) || !is_array($payload)) {
            throw new \RuntimeException('JWT kann nicht dekodiert werden.');
        }

        return [
            'header' => $header,
            'payload' => $payload,
            'signingInput' => $parts[0] . '.' . $parts[1],
            'signature' => $this->base64UrlDecode($parts[2]),
        ];
    }

    private function fetchJson(string $url, array $headers = []): array
    {
        $response = $this->httpRequest($url, 'GET', array_merge(['Accept: application/json'], $headers));
        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw new \RuntimeException('HTTP ' . $response['status'] . ' fuer ' . $url);
        }

        $decoded = json_decode($response['body'], true);
        if (!is_array($decoded)) {
            throw new \RuntimeException('JSON von ' . $url . ' ist ungueltig.');
        }

        return $decoded;
    }

    private function httpRequest(string $url, string $method, array $headers = [], ?string $body = null): array
    {
        if (strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https') {
            throw new \RuntimeException('OIDC-Endpunkte muessen HTTPS verwenden.');
        }
        $ch = curl_init($url);
        if ($ch === false) {
            throw new \RuntimeException('cURL init fehlgeschlagen.');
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

    private function base64UrlDecode(string $value): string
    {
        $remainder = strlen($value) % 4;
        if ($remainder !== 0) {
            $value .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode(strtr($value, '-_', '+/'), true);
        if ($decoded === false) {
            throw new \RuntimeException('Base64Url-Decoding fehlgeschlagen.');
        }

        return $decoded;
    }

    private function encodeDerLength(int $length): string
    {
        if ($length < 128) {
            return chr($length);
        }

        $encoded = '';
        while ($length > 0) {
            $encoded = chr($length & 0xFF) . $encoded;
            $length >>= 8;
        }

        return chr(0x80 | strlen($encoded)) . $encoded;
    }

    private function encodeDerInteger(string $binary): string
    {
        $binary = ltrim($binary, "\x00");
        if ($binary === '') {
            $binary = "\x00";
        }
        if ((ord($binary[0]) & 0x80) !== 0) {
            $binary = "\x00" . $binary;
        }

        return "\x02" . $this->encodeDerLength(strlen($binary)) . $binary;
    }

    private function rsaJwkToPem(array $jwk): string
    {
        if (($jwk['kty'] ?? null) !== 'RSA' || !isset($jwk['n'], $jwk['e'])) {
            throw new \RuntimeException('Ungueltiger RSA-JWK.');
        }

        $modulus = $this->base64UrlDecode((string) $jwk['n']);
        $exponent = $this->base64UrlDecode((string) $jwk['e']);

        $modulusDer = $this->encodeDerInteger($modulus);
        $exponentDer = $this->encodeDerInteger($exponent);
        $rsaSequence = "\x30" . $this->encodeDerLength(strlen($modulusDer . $exponentDer)) . $modulusDer . $exponentDer;

        $algoId = hex2bin('300d06092a864886f70d0101010500');
        if ($algoId === false) {
            throw new \RuntimeException('Algorithm-Identifier konnte nicht erstellt werden.');
        }

        $bitString = "\x03" . $this->encodeDerLength(strlen($rsaSequence) + 1) . "\x00" . $rsaSequence;
        $spki = "\x30" . $this->encodeDerLength(strlen($algoId . $bitString)) . $algoId . $bitString;

        $pem = "-----BEGIN PUBLIC KEY-----\n";
        $pem .= chunk_split(base64_encode($spki), 64, "\n");
        $pem .= "-----END PUBLIC KEY-----\n";

        return $pem;
    }
}
