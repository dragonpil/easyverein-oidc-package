<?php

declare(strict_types=1);

namespace Joomla\Registry {
    class Registry
    {
        public function __construct(private array $values = []) {}
        public function get($key, $default = null) { return $this->values[$key] ?? $default; }
    }
}

namespace Joomla\CMS\User {
    class User { public array $groups = []; }
}

namespace {
    define('_JEXEC', 1);
    require __DIR__ . '/../com_easyverein_oidc/site/src/Service/UserSyncService.php';

    function checkMapping(bool $value, string $message): void
    {
        if (!$value) {
            throw new \RuntimeException($message);
        }
    }

    $class = new \ReflectionClass(\Ilarp\Component\EasyvereinOidc\Site\Service\UserSyncService::class);
    $service = $class->newInstanceWithoutConstructor();
    $params = $class->getProperty('params');
    $params->setValue($service, new \Joomla\Registry\Registry([
        'groups_claim_paths' => "groups\nmyself.member_groups",
    ]));
    $resolve = $class->getMethod('resolveMapExpression');
    $loadMap = $class->getMethod('loadClaimMap');
    $groups = $class->getMethod('extractRemoteGroups');
    $buildGroups = $class->getMethod('buildFinalGroupIds');
    $claims = [
        'username' => 'example-user',
        'sub' => '123456',
        'name' => 'Example User',
        'given_name' => 'Example',
        'family_name' => 'User',
        'groups' => ['Hauptverein', 'Orga'],
        'myself' => ['id' => 999, 'primary_email' => 'user@example.test', 'member_groups' => ['Hauptverein', 'Kassenwart'], 'profile_picture' => 'https://example.test/avatar.png'],
        'profile' => ['picture' => 'https://example.test/profile.png'],
        'custom' => ['nickname' => 'Example nickname', 'nested' => ['id' => 42]],
    ];
    $defaults = $loadMap->invoke($service);
    checkMapping($resolve->invoke($service, $defaults['username'], $claims) === 'example-user', 'username');
    checkMapping($resolve->invoke($service, $defaults['name'], $claims) === 'Example User', 'name');
    checkMapping($resolve->invoke($service, $defaults['email'], $claims) === 'user@example.test', 'email fallback');
    checkMapping($resolve->invoke($service, $defaults['avatar'], $claims) === 'https://example.test/profile.png', 'avatar fallback');
    checkMapping($defaults['external_id'] === '' && $defaults['nickname'] === '', 'safe ID and display-name defaults');
    checkMapping($resolve->invoke($service, 'missing|given_name family_name', $claims) === 'Example User', 'compound and alternative');
    $formulaClaims = ['street' => 'Main Street', 'house_number' => '6B', 'zero' => 0];
    checkMapping($resolve->invoke($service, 'street & " " & house_number', $formulaClaims) === 'Main Street 6B', 'literal separator');
    checkMapping($resolve->invoke($service, 'street & house_number', $formulaClaims) === 'Main Street6B', 'no implicit separator');
    checkMapping($resolve->invoke($service, 'street & ", " & house_number', $formulaClaims) === 'Main Street, 6B', 'literal punctuation');
    checkMapping($resolve->invoke($service, 'street & " | & " & house_number', $formulaClaims) === 'Main Street | & 6B', 'operators within literal');
    checkMapping($resolve->invoke($service, 'missing & " - " & missing2 | street', $formulaClaims) === 'Main Street', 'missing claims do not mask fallback');
    checkMapping($resolve->invoke($service, 'street & " " & missing | house_number', $formulaClaims) === 'Main Street', 'partial values and trimmed edges');
    checkMapping($resolve->invoke($service, '"No value"', $formulaClaims) === 'No value', 'literal only');
    checkMapping($resolve->invoke($service, '"Unit " & zero', $formulaClaims) === 'Unit 0', 'zero is a value');
    checkMapping($resolve->invoke($service, '"A \\"quoted\\" \\\\ path"', $formulaClaims) === 'A "quoted" \\ path', 'JSON escape sequences');
    checkMapping($resolve->invoke($service, '|street|', $formulaClaims) === 'Main Street', 'legacy empty alternatives');
    checkMapping($resolve->invoke($service, 'street & "unclosed', $formulaClaims) === '', 'unterminated string rejected');
    checkMapping($resolve->invoke($service, 'street & & house_number', $formulaClaims) === '', 'missing concatenation operand rejected');
    checkMapping($resolve->invoke($service, 'street | "invalid\\q"', $formulaClaims) === '', 'invalid fallback rejected before evaluation');
    $substringClaims = [
        'myself' => ['address1' => 'Dr. Zuber-Strasse 6B'],
        'parts' => 'one two three four',
        'comma' => 'first,second,third',
        'operators' => 'first|&(second',
        'quotes' => 'first"second',
        'backslash' => 'first\\second',
        'unicode' => 'first→second',
        'repeated' => 'one  three',
        'zero' => 0,
    ];
    foreach ([
        ['(myself.address1, " ", 1, R)', '6B'],
        ['(myself.address1, " ", -1, L)', 'Dr. Zuber-Strasse'],
        ['(parts, " ", 2, L)', 'two'],
        ['(parts, " ", 2, R)', 'three'],
        ['(parts, " ", -2, L)', 'one two'],
        ['(parts, " ", -2, R)', 'three four'],
        ['(parts, " ", 4, L)', 'four'],
        ['(parts, " ", -4, R)', ''],
        ['(parts, " ", 5, R)', ''],
        ['(parts, " ", -5, L)', ''],
        ['(parts, " ", 9999999999999999999999999999999, L)', ''],
        ['(missing, " ", 1, L)', ''],
        ['(zero, " ", 1, L)', '0'],
        ['(repeated, " ", 2, L)', ''],
        ['(repeated, " ", -1, L)', 'one'],
        ['(comma, ",", 2, L)', 'second'],
        ['(operators, "|&(", 2, L)', 'second'],
        ['(quotes, "\\"", 2, L)', 'second'],
        ['(backslash, "\\\\", 2, L)', 'second'],
        ['(unicode, "\\u2192", 2, L)', 'second'],
        ['(parts, " ", 1, L) & ":" & (parts, " ", 1, R)', 'one:four'],
        ['(missing, " ", 1, L) | (parts, " ", 1, R)', 'four'],
        ['"(" & (parts, " ", 1, L) & ")"', '(one)'],
    ] as [$formula, $expected]) {
        checkMapping($resolve->invoke($service, $formula, $substringClaims) === $expected, 'substring formula: ' . $formula);
    }
    foreach ([
        '(parts, "", 1, L)', '(parts, " ", 0, L)', '(parts, " ", -0, L)',
        '(parts, " ", 1, X)', '(parts, " ", 1, l)', '(parts, " ", 1.5, L)',
        '(parts, " ", +1, L)', '(parts, " ", 1, L, extra)', '(parts, " ", 1)',
        '(parts, space, 1, L)', '(parts, "\\q", 1, L)', '(parts, " ", 1, L',
        'parts, " ", 1, L)', '((parts, " ", 1, L))',
        '(parts other, " ", 1, L)', '(parts, " ", 1, L) trailing',
        'parts | (parts, "", 1, L)', 'parts | (parts, " ", 0, R)',
        'parts | (parts, " ", 1, L) &',
    ] as $formula) {
        checkMapping($resolve->invoke($service, $formula, $substringClaims) === '', 'invalid substring formula: ' . $formula);
    }
    checkMapping($resolve->invoke($service, 'groups.0', $claims) === 'Hauptverein', 'indexed claim');
    checkMapping($resolve->invoke($service, 'custom.nickname', $claims) === 'Example nickname', 'custom claim');
    checkMapping($resolve->invoke($service, 'custom.nested.id', $claims) === '42', 'nested custom claim');
    checkMapping($groups->invoke($service, $claims) === ['Hauptverein', 'Orga', 'Kassenwart'], 'group array merge and deduplication');
    checkMapping($groups->invoke($service, ['groups' => [101, 'Orga', 0]]) === ['101', 'Orga', '0'], 'numeric group values');
    $userWithoutMapping = new \Joomla\CMS\User\User();
    $userWithoutMapping->groups = [2, 9];
    checkMapping($service->mappedGroupIds($claims) === [], 'no default EasyVerein group mapping');
    checkMapping($buildGroups->invoke($service, $userWithoutMapping, $claims) === [2, 9], 'unmapped Joomla groups retained by default');

    $params->setValue($service, new \Joomla\Registry\Registry([
        'groups_claim_paths' => 'groups',
        'group_map_json' => '{"101":5,"Orga":"6"}',
        'preserve_unmanaged_groups' => 0,
    ]));
    $loadGroups = $class->getMethod('loadGroupMap');
    checkMapping($loadGroups->invoke($service) === [101 => [5], 'Orga' => ['6']], 'single target mappings normalized');
    checkMapping($class->getMethod('buildFinalGroupIds')->invoke($service, new \Joomla\CMS\User\User(), ['groups' => [101, 'Orga']]) === [5, 6], 'numeric groups and scalar target mapping at login');
    checkMapping($service->mappedGroupIds(['groups' => [101, 'Orga', 'unmapped']]) === [5, 6], 'only matching mapping targets are returned');
    checkMapping($service->mappedGroupIds(['groups' => ['unmapped']]) === [], 'no matching groups has no mapped targets');
    foreach (['{"Orga":null}', '{"Orga":{"id":2}}', '{"Orga":[true]}'] as $invalidMap) {
        $params->setValue($service, new \Joomla\Registry\Registry(['group_map_json' => $invalidMap]));
        try {
            $loadGroups->invoke($service);
            throw new \RuntimeException('invalid group structure accepted');
        } catch (\RuntimeException $e) {
            checkMapping(str_contains($e->getMessage(), 'Gruppen-Mapping'), 'invalid group structure rejected');
        }
    }

    $user = new \Joomla\CMS\User\User();
    $user->groups = [2, 5, 6, 9];
    $params->setValue($service, new \Joomla\Registry\Registry([
        'groups_claim_paths' => 'groups',
        'group_map_json' => '{"Hauptverein":[5],"Orga":[5],"Other":[6]}',
        'managed_group_ids' => [9],
        'preserve_unmanaged_groups' => 1,
    ]));
    checkMapping($buildGroups->invoke($service, $user, ['groups' => ['Orga']]) === [5, 2, 9], 'mapped targets alone managed, any matching remote group assigns shared target');
    checkMapping($buildGroups->invoke($service, $user, ['groups' => []]) === [2, 9], 'managed groups removed when no corresponding remote group remains');
    $params->setValue($service, new \Joomla\Registry\Registry([
        'groups_claim_paths' => 'groups', 'group_map_json' => '{"Hauptverein":[5],"Orga":[5]}', 'preserve_unmanaged_groups' => 0,
    ]));
    checkMapping($buildGroups->invoke($service, $user, $claims) === [5], 'unmanaged groups removed when preservation disabled');
    $params->setValue($service, new \Joomla\Registry\Registry(['group_map_json' => '{invalid']));
    try {
        $class->getMethod('loadGroupMap')->invoke($service);
        throw new \RuntimeException('invalid mapping accepted');
    } catch (\RuntimeException $e) {
        checkMapping(str_contains($e->getMessage(), 'gueltiges JSON'), 'invalid mapping rejected');
    }

    $params->setValue($service, new \Joomla\Registry\Registry([
        'claim_map_json' => '{"username":"custom.username","external_id":"custom.idm"}',
    ]));
    $custom = $loadMap->invoke($service);
    checkMapping($custom['username'] === 'custom.username' && $custom['external_id'] === 'custom.idm', 'saved mappings remain unchanged');

    foreach (['/../com_easyverein_oidc/administrator/config.xml', '/../com_easyverein_oidc/easyverein_oidc.xml'] as $path) {
        $xml = simplexml_load_file(__DIR__ . $path);
        $mapField = $xml->xpath('//field[@name="claim_map_json"]');
        $groupField = $xml->xpath('//field[@name="groups_claim_paths"]');
        $groupMapField = $xml->xpath('//field[@name="group_map_json"]');
        checkMapping(count($mapField) === 1 && json_decode((string) $mapField[0]['default'], true) == $defaults, 'XML and service mapping defaults agree');
        checkMapping(count($groupField) === 1 && str_contains((string) $groupField[0]['default'], 'myself.member_groups'), 'member groups path configured');
        checkMapping(count($groupMapField) === 1 && (string) $groupMapField[0]['default'] === '{}', 'group mapping starts empty');
    }
    echo "Mapping tests passed.\n";
}
