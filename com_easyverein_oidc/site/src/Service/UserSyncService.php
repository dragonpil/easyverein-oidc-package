<?php

/*
 * @copyright (C) 2026 Robert Banniza
 * @license GNU General Public License version 3 or later; see LICENSE.txt
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Ilarp\Component\EasyvereinOidc\Site\Service;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;
use Joomla\Registry\Registry;

final class UserSyncService
{
    private Registry $params;
    private DatabaseInterface $db;

    public function __construct(Registry $params)
    {
        $this->params = $params;
        $this->db = Factory::getContainer()->get(DatabaseInterface::class);
    }

    public function sync(array $claims, string $accessToken = ''): User
    {
        $map = $this->loadClaimMap();

        $username = $this->resolveMapExpression((string) ($map['username'] ?? ''), $claims);
        $email = $this->resolveMapExpression((string) ($map['email'] ?? ''), $claims);
        $externalId = $this->resolveMapExpression((string) ($map['external_id'] ?? ''), $claims);
        $nickname = $this->resolveMapExpression((string) ($map['nickname'] ?? ''), $claims);
        $name = $nickname !== ''
            ? $nickname
            : $this->resolveMapExpression((string) ($map['name'] ?? ''), $claims);
        $avatarUrl = $this->resolveMapExpression((string) ($map['avatar'] ?? 'picture'), $claims);

        if ($username === '') {
            $username = $externalId !== '' ? $externalId : $this->resolveMapExpression('preferred_username|sub', $claims);
        }
        if ($username === '') {
            throw new \RuntimeException('Kein Benutzername im Claim-Mapping gefunden.');
        }

        if ($email === '') {
            $email = preg_replace('/[^a-zA-Z0-9._-]+/', '', strtolower($username)) . '@invalid.local';
        }

        if ($name === '') {
            $name = $username;
        }

        $user = $this->loadOrCreateUser($username, $email, $externalId);
        $isNew = (int) $user->id === 0;
        if (!$isNew && (int) $user->block !== 0) {
            throw new \RuntimeException('Der Joomla-Benutzer ist gesperrt.');
        }

        $user->name = $name;
        $user->username = $username;
        $user->email = $email;

        if ($isNew) {
            $user->password = UserHelper::hashPassword(UserHelper::genRandomPassword(32));
            $defaultGroups = $this->toIntArray($this->params->get('default_new_user_groups', [2]));
            $user->groups = $defaultGroups !== [] ? $defaultGroups : [2];
        }

        if ($externalId !== '') {
            $user->setParam('easyverein_external_id', $externalId);
        }
        if ($nickname !== '') {
            $user->setParam('easyverein_nickname', $nickname);
        }

        if (!$user->save()) {
            throw new \RuntimeException('Benutzer konnte nicht gespeichert werden: ' . $user->getError());
        }

        if ($isNew) {
            $user = new User((int) $user->id);
            if ((int) $user->id <= 0) {
                throw new \RuntimeException('Neu angelegter Benutzer konnte nicht geladen werden.');
            }
        }

        $groups = $this->buildFinalGroupIds($user, $claims);
        $user->groups = $groups;
        if (!$user->save()) {
            throw new \RuntimeException('Gruppensynchronisierung fehlgeschlagen: ' . $user->getError());
        }

        if ((int) $this->params->get('sync_avatar', 1) === 1 && $avatarUrl !== '') {
            $avatarPath = $this->downloadAvatar((int) $user->id, $avatarUrl, $accessToken);
            if ($avatarPath !== '') {
                $user->setParam('easyverein_avatar', $avatarPath);
                $user->save();
            }
        }

        return new User((int) $user->id);
    }

    private function loadOrCreateUser(string $username, string $email, string $externalId): User
    {
        if (ctype_digit($externalId)) {
            $candidate = new User((int) $externalId);
            if ((int) $candidate->id > 0) {
                return $candidate;
            }
        }

        $existingId = UserHelper::getUserId($username);
        if ($existingId > 0) {
            return new User($existingId);
        }

        $query = $this->db->getQuery(true)
            ->select($this->db->quoteName('id'))
            ->from($this->db->quoteName('#__users'))
            ->where($this->db->quoteName('email') . ' = :email')
            ->bind(':email', $email);
        $this->db->setQuery($query);
        $emailUserId = (int) $this->db->loadResult();

        return $emailUserId > 0 ? new User($emailUserId) : new User();
    }

    private function loadClaimMap(): array
    {
        $defaultMap = [
            'username' => 'username|preferred_username|sub',
            'name' => 'name|given_name family_name|myself.name',
            'email' => 'email|myself.primary_email',
            'external_id' => '',
            'avatar' => 'picture|profile.picture|myself.profile_picture',
            'nickname' => '',
        ];

        $raw = (string) $this->params->get('claim_map_json', '');
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? array_replace($defaultMap, $decoded) : $defaultMap;
    }

    /** Run after Joomla login so field permissions are checked for the authenticated user. */
    public function syncProfileFields(User $user, array $claims): void
    {
        (new ProfileFieldSync())->sync($user, $this->loadClaimMap(), $claims, [$this, 'resolveMapExpression']);
    }

    public function resolveMapExpression(string $expression, array $claims): string
    {
        $expression = trim($expression);
        if ($expression === '') {
            return '';
        }

        // Split operators only outside quoted literals and substring expressions.
        // Parse the entire expression first so a malformed fallback never partially applies.
        $branches = [[]];
        $token = '';
        $quoted = false;
        $escaped = false;
        $inSubstring = false;
        $length = strlen($expression);
        for ($i = 0; $i < $length; $i++) {
            $char = $expression[$i];
            if ($quoted) {
                $token .= $char;
                if ($escaped) {
                    $escaped = false;
                } elseif ($char === '\\') {
                    $escaped = true;
                } elseif ($char === '"') {
                    $quoted = false;
                }
            } elseif ($char === '"') {
                $quoted = true;
                $token .= $char;
            } elseif ($char === '(') {
                if ($inSubstring) {
                    return '';
                }
                $inSubstring = true;
                $token .= $char;
            } elseif ($char === ')') {
                if (!$inSubstring) {
                    return '';
                }
                $inSubstring = false;
                $token .= $char;
            } elseif (!$inSubstring && ($char === '|' || $char === '&')) {
                $branches[count($branches) - 1][] = trim($token);
                $token = '';
                if ($char === '|') {
                    $branches[] = [];
                }
            } else {
                $token .= $char;
            }
        }
        if ($quoted || $escaped || $inSubstring) {
            return '';
        }
        $branches[count($branches) - 1][] = trim($token);

        $parsed = [];
        foreach ($branches as $branch) {
            // Older versions ignored empty alternatives (e.g. "|name|").
            if (count($branch) === 1 && $branch[0] === '') {
                continue;
            }
            $parts = [];
            foreach ($branch as $part) {
                if ($part === '') {
                    return '';
                }
                if ($part[0] === '"') {
                    $literal = json_decode($part);
                    if (json_last_error() !== JSON_ERROR_NONE || !is_string($literal)) {
                        return '';
                    }
                    $parts[] = ['literal' => true, 'value' => $literal];
                } elseif (str_contains($part, '(') || str_contains($part, ')')) {
                    $substring = $this->parseSubstringMapping($part);
                    if ($substring === null) {
                        return '';
                    }
                    $parts[] = ['literal' => false, 'substring' => $substring];
                } else {
                    if (str_contains($part, '"')) {
                        return '';
                    }
                    $parts[] = ['literal' => false, 'value' => $part];
                }
            }
            $parsed[] = $parts;
        }

        foreach ($parsed as $branch) {
            $value = '';
            $hasClaim = false;
            $hasClaimValue = false;
            foreach ($branch as $part) {
                if ($part['literal']) {
                    $value .= $part['value'];
                } else {
                    $hasClaim = true;
                    $claimValue = isset($part['substring'])
                        ? $this->resolveSubstringMapping($part['substring'], $claims)
                        : $this->resolveCandidate($part['value'], $claims);
                    $hasClaimValue = $hasClaimValue || $claimValue !== '';
                    $value .= $claimValue;
                }
            }
            $value = trim($value);
            // A literal prefix alone must not mask a missing claim or its fallback.
            if ($hasClaim && !$hasClaimValue) {
                continue;
            }
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    /** Parse (claim.path, "delimiter", non-zero integer, L|R) without evaluating it. */
    private function parseSubstringMapping(string $expression): ?array
    {
        if ($expression[0] !== '(' || substr($expression, -1) !== ')') {
            return null;
        }

        $arguments = [];
        $token = '';
        $quoted = false;
        $escaped = false;
        $body = substr($expression, 1, -1);
        for ($i = 0, $length = strlen($body); $i < $length; $i++) {
            $char = $body[$i];
            if ($quoted) {
                $token .= $char;
                if ($escaped) {
                    $escaped = false;
                } elseif ($char === '\\') {
                    $escaped = true;
                } elseif ($char === '"') {
                    $quoted = false;
                }
            } elseif ($char === '"') {
                $quoted = true;
                $token .= $char;
            } elseif ($char === ',') {
                $arguments[] = trim($token);
                $token = '';
            } else {
                $token .= $char;
            }
        }
        $arguments[] = trim($token);

        if ($quoted || $escaped || count($arguments) !== 4
            || !preg_match('/^[^\s,()"&|]+$/D', $arguments[0])
            || !preg_match('/^-?[0-9]+$/D', $arguments[2])
            || preg_match('/^-?0+$/D', $arguments[2])
            || !in_array($arguments[3], ['L', 'R'], true)) {
            return null;
        }

        $delimiter = json_decode($arguments[1]);
        if (json_last_error() !== JSON_ERROR_NONE || !is_string($delimiter) || $delimiter === '') {
            return null;
        }

        return ['path' => $arguments[0], 'delimiter' => $delimiter, 'index' => $arguments[2], 'direction' => $arguments[3]];
    }

    private function resolveSubstringMapping(array $substring, array $claims): string
    {
        $value = $this->resolveClaimPath($claims, $substring['path']);
        if ($value === '') {
            return '';
        }

        $segments = explode($substring['delimiter'], $value);
        // Compare before converting to int to avoid overflow on arbitrarily large indices.
        $magnitude = (float) ltrim($substring['index'], '-');
        if ($magnitude > count($segments)) {
            return '';
        }
        $count = (int) $magnitude;
        $fromLeft = $substring['direction'] === 'L';
        if ($substring['index'][0] !== '-') {
            return $segments[$fromLeft ? $count - 1 : count($segments) - $count];
        }

        // Negative indices discard segments from the opposite side, retaining the rest.
        return implode($substring['delimiter'], $fromLeft
            ? array_slice($segments, 0, count($segments) - $count)
            : array_slice($segments, $count));
    }

    private function resolveCandidate(string $candidate, array $claims): string
    {
        if (str_contains($candidate, ' ')) {
            $parts = preg_split('/\s+/', $candidate);
            $values = [];
            if (is_array($parts)) {
                foreach ($parts as $part) {
                    $v = $this->resolveClaimPath($claims, trim($part));
                    if ($v !== '') {
                        $values[] = $v;
                    }
                }
            }
            return trim(implode(' ', $values));
        }

        return $this->resolveClaimPath($claims, $candidate);
    }

    private function resolveClaimPath(array $claims, string $path): string
    {
        $path = trim($path);
        if ($path === '') {
            return '';
        }

        $current = $claims;
        foreach (explode('.', $path) as $segment) {
            if (!is_array($current) || !array_key_exists($segment, $current)) {
                return '';
            }
            $current = $current[$segment];
        }

        if (is_string($current) || is_numeric($current)) {
            return trim((string) $current);
        }

        return '';
    }

    private function extractRemoteGroups(array $claims): array
    {
        $rawPaths = (string) $this->params->get('groups_claim_paths', 'groups');
        $paths = preg_split('/[\r\n,]+/', $rawPaths) ?: [];
        $groups = [];

        foreach ($paths as $path) {
            $path = trim($path);
            if ($path === '') {
                continue;
            }

            $value = $this->extractRawPath($claims, $path);
            $groups = array_merge($groups, $this->normalizeGroupsValue($value));
        }

        $groups = array_values(array_unique(array_filter(array_map('trim', $groups), static fn(string $v): bool => $v !== '')));
        return $groups;
    }

    private function extractRawPath(array $claims, string $path)
    {
        $current = $claims;
        foreach (explode('.', $path) as $segment) {
            if (!is_array($current) || !array_key_exists($segment, $current)) {
                return null;
            }
            $current = $current[$segment];
        }

        return $current;
    }

    private function normalizeGroupsValue($value): array
    {
        if (is_string($value) || is_int($value)) {
            return [trim((string) $value)];
        }

        if (!is_array($value)) {
            return [];
        }

        $result = [];
        foreach ($value as $entry) {
            if (is_string($entry) || is_int($entry)) {
                $result[] = trim((string) $entry);
                continue;
            }

            if (is_array($entry)) {
                $groupName = trim((string) ($entry['name'] ?? $entry['title'] ?? ''));
                if ($groupName !== '') {
                    $result[] = $groupName;
                }
            }
        }

        return $result;
    }

    public function mappedGroupIds(array $claims): array
    {
        $remoteGroups = $this->extractRemoteGroups($claims);
        $groupMap = $this->loadGroupMap();

        $mappedGroupIds = [];
        foreach ($remoteGroups as $remoteGroup) {
            if (!isset($groupMap[$remoteGroup]) || !is_array($groupMap[$remoteGroup])) {
                continue;
            }
            foreach ($groupMap[$remoteGroup] as $target) {
                $resolvedId = $this->resolveJoomlaGroupId($target);
                if ($resolvedId > 0) {
                    $mappedGroupIds[] = $resolvedId;
                }
            }
        }

        return array_values(array_unique($mappedGroupIds));
    }

    private function buildFinalGroupIds(User $user, array $claims): array
    {
        $mappedGroupIds = $this->mappedGroupIds($claims);
        $groupMap = $this->loadGroupMap();

        // A group is managed exactly when it is a target of any mapping.
        $managedIds = [];
        foreach ($groupMap as $targets) {
            if (!is_array($targets)) {
                continue;
            }
            foreach ($targets as $target) {
                $resolvedId = $this->resolveJoomlaGroupId($target);
                if ($resolvedId > 0) {
                    $managedIds[] = $resolvedId;
                }
            }
        }
        $managedIds = array_values(array_unique($managedIds));

        $final = $mappedGroupIds;
        $preserve = (int) $this->params->get('preserve_unmanaged_groups', 1) === 1;
        if ($preserve) {
            $existingGroups = array_values(array_map('intval', (array) $user->groups));
            foreach ($existingGroups as $existingGroup) {
                if (!in_array($existingGroup, $managedIds, true)) {
                    $final[] = $existingGroup;
                }
            }
        }

        $final = array_values(array_unique(array_map('intval', $final)));
        if ($final === []) {
            $final = [2];
        }

        return $final;
    }

    private function loadGroupMap(): array
    {
        $raw = (string) $this->params->get('group_map_json', '{}');
        $object = json_decode($raw);
        if (!is_object($object)) {
            throw new \RuntimeException('Gruppen-Mapping ist kein gueltiges JSON-Objekt.');
        }
        $decoded = [];
        foreach ($object as $group => $targets) {
            // Older configurations can specify one target without an enclosing list.
            if (is_int($targets) || is_string($targets)) {
                $targets = [$targets];
            }
            if (!is_array($targets)) {
                throw new \RuntimeException('Gruppen-Mapping: Jede Gruppe muss eine Liste von Joomla-Gruppen oder ein einzelnes Ziel enthalten. Bitte Zuordnung in der Konfiguration korrigieren.');
            }
            foreach ($targets as $target) {
                if (!is_int($target) && !is_string($target)) {
                    throw new \RuntimeException('Ungueltiges Ziel im Gruppen-Mapping.');
                }
            }
            $decoded[$group] = $targets;
        }
        return $decoded;
    }

    private function resolveJoomlaGroupId($target): int
    {
        if (is_int($target) || ctype_digit((string) $target)) {
            return (int) $target;
        }

        $title = trim((string) $target);
        if ($title === '') {
            return 0;
        }

        $query = $this->db->getQuery(true)
            ->select($this->db->quoteName('id'))
            ->from($this->db->quoteName('#__usergroups'))
            ->where($this->db->quoteName('title') . ' = :title')
            ->bind(':title', $title);

        $this->db->setQuery($query);
        return (int) $this->db->loadResult();
    }

    private function downloadAvatar(int $userId, string $avatarUrl, string $accessToken = ''): string
    {
        $dir = trim((string) $this->params->get('avatar_directory', 'images/easyverein-avatars'), '/');
        if ($dir === '') {
            return '';
        }

        $absoluteDirectory = JPATH_ROOT . '/' . $dir;
        if (!Folder::exists($absoluteDirectory) && !Folder::create($absoluteDirectory)) {
            return '';
        }

        $urls = [$avatarUrl];
        if (preg_match('/\A(?:https?:)?\/\//i', $avatarUrl) !== 1 && str_starts_with($avatarUrl, '/')) {
            $urls[] = 'https://easyverein.com' . $avatarUrl;
        }

        $lastResponse = null;
        foreach ($urls as $url) {
            $response = $this->downloadRemoteResource($url, $accessToken);
            if ($response === null) {
                continue;
            }
            $lastResponse = $response;
            if ($response['status'] >= 200 && $response['status'] < 400 && $response['body'] !== '') {
                break;
            }
        }

        if ($lastResponse === null || $lastResponse['body'] === '' || $lastResponse['status'] === 0 || $lastResponse['status'] >= 400) {
            $reason = $lastResponse['status'] ?? 0;
            error_log('com_easyverein_oidc avatar download failed (HTTP ' . $reason . ') for ' . $avatarUrl);
            return '';
        }

        $contentType = strtolower((string) ($lastResponse['content_type'] ?? ''));
        if ($contentType !== '' && !str_starts_with($contentType, 'image/')) {
            error_log('com_easyverein_oidc avatar download rejected: unexpected content type ' . $contentType . ' for ' . $avatarUrl);
            return '';
        }

        $binary = $lastResponse['body'];
        if (!is_string($binary) || $binary === '') {
            error_log('com_easyverein_oidc avatar download failed: empty body for ' . $avatarUrl);
            return '';
        }

        $relativePath = $dir . '/user-' . $userId . '.jpg';
        $absolutePath = JPATH_ROOT . '/' . $relativePath;
        if (!File::write($absolutePath, $binary)) {
            error_log('com_easyverein_oidc avatar write failed: ' . $absolutePath);
            return '';
        }

        return $relativePath;
    }

    private function downloadRemoteResource(string $url, string $accessToken = ''): ?array
    {
        $url = trim($url);
        if ($url === '') {
            return null;
        }

        if (!function_exists('curl_init')) {
            return null;
        }

        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }

        $headers = [
            'Accept: image/avif,image/webp,image/apng,image/*,*/*;q=0.8',
            'User-Agent: Mozilla/5.0 (compatible; EasyVereinOidc/1.0; +https://example.test)',
        ];
        if ($accessToken !== '') {
            $headers[] = 'Authorization: Bearer ' . $accessToken;
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HEADER => false,
            CURLOPT_NOBODY => false,
            CURLOPT_HTTPHEADER => $headers,
        ]);

        $body = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);

        if ($body === false || $body === '') {
            return ['status' => $status ?: 0, 'content_type' => $contentType, 'body' => ''];
        }

        return ['status' => (int) $status, 'content_type' => $contentType, 'body' => $body];
    }

    private function toIntArray($value): array
    {
        $values = is_array($value) ? $value : [];
        $result = [];
        foreach ($values as $entry) {
            if (is_int($entry) || ctype_digit((string) $entry)) {
                $result[] = (int) $entry;
            }
        }

        return array_values(array_unique($result));
    }
}
