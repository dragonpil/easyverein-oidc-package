<?php

declare(strict_types=1);

namespace Ilarp\Component\EasyvereinOidc\Site\Service;

final class Pkce
{
    public static function verifier(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public static function challenge(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }
}