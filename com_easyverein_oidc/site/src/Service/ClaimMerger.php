<?php

declare(strict_types=1);

namespace Ilarp\Component\EasyvereinOidc\Site\Service;

final class ClaimMerger
{
    /** Merge verified ID-token claims with UserInfo whose subject has already been checked. */
    public static function merge(array $idClaims, array $userinfo): array
    {
        // EasyVerein may return a populated custom object in the ID token and an
        // empty string for that same claim in UserInfo. Do not discard the object.
        if (($userinfo['custom'] ?? null) === '' && isset($idClaims['custom'])
            && is_array($idClaims['custom']) && $idClaims['custom'] !== []) {
            unset($userinfo['custom']);
        }

        return array_replace_recursive($idClaims, $userinfo);
    }
}
