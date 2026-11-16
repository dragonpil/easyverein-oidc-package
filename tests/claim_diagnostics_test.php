<?php

declare(strict_types=1);

namespace Joomla\CMS\MVC\Controller {
    class BaseController {}
}

namespace {
    define('_JEXEC', 1);
    require __DIR__ . '/../com_easyverein_oidc/site/src/Service/ClaimMerger.php';
    require __DIR__ . '/../com_easyverein_oidc/administrator/src/Controller/MappingController.php';

    function checkClaims(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    $merger = \Ilarp\Component\EasyvereinOidc\Site\Service\ClaimMerger::class;
    $idClaims = ['sub' => 'user', 'custom' => ['nickname' => 'Example', 'nested' => ['id' => 42]], 'name' => 'Original'];
    $merged = $merger::merge($idClaims, ['sub' => 'user', 'custom' => '', 'name' => 'Updated']);
    checkClaims($merged['custom'] === $idClaims['custom'] && $merged['name'] === 'Updated', 'empty UserInfo custom must not discard ID-token custom');
    checkClaims($merger::merge($idClaims, ['sub' => 'user'])['custom'] === $idClaims['custom'], 'missing UserInfo custom');
    $updated = $merger::merge($idClaims, ['custom' => ['nickname' => 'Changed']]);
    checkClaims($updated['custom'] === ['nickname' => 'Changed', 'nested' => ['id' => 42]], 'nonempty UserInfo custom keeps normal merge behavior');
    checkClaims($merger::merge(['custom' => 'old'], ['custom' => ''])['custom'] === '', 'scalar claim keeps normal merge behavior');

    $controller = new \Ilarp\Component\EasyvereinOidc\Administrator\Controller\MappingController();
    $flatten = new \ReflectionMethod($controller, 'flattenClaims');
    $flat = [];
    $input = ['custom' => ['nickname' => 'Example', 'nested' => ['id' => 42]], 'other' => []];
    $flatten->invokeArgs($controller, [$input, '', &$flat]);
    checkClaims($flat === ['custom.nickname' => 'Example', 'custom.nested.id' => 42, 'other' => ''], 'nested claims flattened');
    $flat = [];
    $flatten->invokeArgs($controller, [$merged, '', &$flat]);
    checkClaims($flat['custom.nickname'] === 'Example' && $flat['custom.nested.id'] === 42, 'preserved custom children displayed');
    echo "Claim diagnostics tests passed.\n";
}
