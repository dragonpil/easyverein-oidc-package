<?php

/*
 * @copyright (C) 2026 Robert Banniza
 * @license GNU General Public License version 3 or later; see LICENSE.txt
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Ilarp\Component\EasyvereinOidc\Site\Service;

defined('_JEXEC') or die;

use Joomla\CMS\Uri\Uri;

final class ReturnUrl
{
    /** Return an absolute, same-site URL, or null if the destination is unsafe. */
    public static function validate(string $url): ?string
    {
        if ($url === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $url) || str_starts_with($url, '//')) {
            return null;
        }

        // Check encoded controls and backslashes too, including nested encoding.
        $decoded = $url;
        for ($i = 0; $i < 4; $i++) {
            $next = rawurldecode($decoded);
            if (preg_match('/[\x00-\x1f\x7f\\\\]/', $next)) {
                return null;
            }
            if ($next === $decoded) {
                break;
            }
            $decoded = $next;
        }
        if (rawurldecode($decoded) !== $decoded) {
            return null;
        }

        $root = Uri::root();
        $rootParts = parse_url($root);
        if (!is_array($rootParts) || !isset($rootParts['scheme'], $rootParts['host'])) {
            return null;
        }
        $origin = $rootParts['scheme'] . '://' . $rootParts['host']
            . (isset($rootParts['port']) ? ':' . $rootParts['port'] : '');

        if (str_starts_with($url, '/')) {
            $candidate = $origin . $url;
        } elseif (preg_match('/^[a-z][a-z0-9+.-]*:/i', $url)) {
            $candidate = $url;
        } else {
            $candidate = $root . $url;
        }

        $parts = parse_url($candidate);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])
            || isset($parts['user']) || isset($parts['pass'])
            || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || strcasecmp($parts['scheme'], $rootParts['scheme']) !== 0
            || strcasecmp($parts['host'], $rootParts['host']) !== 0
            || ($parts['port'] ?? (strtolower($parts['scheme']) === 'https' ? 443 : 80))
                !== ($rootParts['port'] ?? (strtolower($rootParts['scheme']) === 'https' ? 443 : 80))) {
            return null;
        }

        $path = (string) ($parts['path'] ?? '/');
        $rootPath = rtrim(rawurldecode((string) ($rootParts['path'] ?? '/')), '/');
        $decodedPath = $path;
        for ($i = 0; $i < 4; $i++) {
            $decodedPath = rawurldecode($decodedPath);
        }
        // Do not allow traversal or encoded separators to escape the site root.
        if (str_contains($decodedPath, '//') || preg_match('#(?:^|/)\.{1,2}(?:/|$)#', $decodedPath)
            || ($rootPath !== '' && $decodedPath !== $rootPath && !str_starts_with($decodedPath, $rootPath . '/'))) {
            return null;
        }

        // Block component SEF URLs and auth task routes even without query parameters.
        if (preg_match('#(?:^|/)component/easyverein[-_]oidc(?:/|\.[a-z0-9]+$|$)#i', $decodedPath)
            || preg_match('#(?:^|/)auth(?:[.\-/])(?:login|callback|logout)(?:/|\.[a-z0-9]+$|$)#i', $decodedPath)) {
            return null;
        }

        $hasComponent = false;
        $hasAuthController = false;
        $hasTask = false;
        foreach (preg_split('/[&;]/', (string) ($parts['query'] ?? '')) as $pair) {
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
            for ($i = 0; $i < 4; $i++) {
                $key = urldecode($key);
                $value = urldecode($value);
            }
            $key = strtolower($key);
            [$key, $arrayKey] = array_pad(explode('[', $key, 2), 2, '');
            $key = str_replace(['.', ' '], '_', $key);
            $value = strtolower(trim($value));
            // Joomla's CMD input filter removes characters outside this set.
            $command = preg_replace('/[^a-z0-9_.-]/', '', $value);
            if ($key === 'code' || $key === 'state'
                || ($key === 'task' && (preg_match('/^auth\.(?:login|callback|logout)$/', $command)
                    || preg_match('/^auth\.(?:login|callback|logout)\]/', $arrayKey)))) {
                return null;
            }
            $hasComponent = $hasComponent || ($key === 'option' && $command === 'com_easyverein_oidc');
            $hasAuthController = $hasAuthController || ($key === 'controller' && $command === 'auth');
            $hasTask = $hasTask || $key === 'task';
        }
        if (($hasComponent || $hasAuthController) && $hasTask) {
            return null;
        }

        // Joomla's check is required, but by itself does not enforce the site path
        // or reject every browser URL ambiguity covered above.
        if (!Uri::isInternal($candidate)) {
            return null;
        }

        return $candidate;
    }
}