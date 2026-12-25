<?php

/*
 * @copyright (C) 2026 Robert Banniza
 * @license GNU General Public License version 3 or later; see LICENSE.txt
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Ilarp\Component\EasyvereinOidc\Site\Service;

defined('_JEXEC') or die;

final class TokenRequest
{
    public static function build(string $method, string $clientId, string $secret, string $code, string $redirectUri, string $verifier): array
    {
        $headers = ['Accept: application/json', 'Content-Type: application/x-www-form-urlencoded'];
        $payload = [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $verifier,
        ];

        if ($method === 'client_secret_post') {
            $payload['client_id'] = $clientId;
            $payload['client_secret'] = $secret;
        } elseif ($method === 'client_secret_basic') {
            // RFC 6749 section 2.3.1 requires form-encoding each credential before Base64.
            $headers[] = 'Authorization: Basic ' . base64_encode(urlencode($clientId) . ':' . urlencode($secret));
        } else {
            throw new \RuntimeException('Unbekannte Tokenendpoint-Authentifizierungsmethode.');
        }

        return ['headers' => $headers, 'body' => http_build_query($payload, '', '&', PHP_QUERY_RFC1738)];
    }
}