<?php

/*
 * @copyright (C) 2026 Robert Banniza
 * @license GNU General Public License version 3 or later; see LICENSE.txt
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

\defined('_JEXEC') or die;

class com_easyverein_oidcInstallerScript
{
    public function update($installer): bool
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName('params'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('com_easyverein_oidc'));
        $raw = $db->setQuery($query)->loadResult();
        $params = json_decode((string) $raw, true);
        if (!is_array($params)) {
            throw new \RuntimeException('EasyVerein OIDC: gespeicherte Einstellungen sind kein gueltiges JSON; Migration abgebrochen.');
        }

        // Keep the original nested data as a backup, including conflicting values.
        foreach (is_array($params['params'] ?? null) ? $params['params'] : [] as $key => $value) {
            if (!array_key_exists($key, $params) || $params[$key] === null || $params[$key] === '') {
                $params[$key] = $value;
            }
        }

        // XML normalizes literal line breaks in old defaults to spaces. Repair only
        // known unmodified defaults; preserve all manually configured path lists.
        $paths = $params['groups_claim_paths'] ?? null;
        if (is_string($paths)) {
            $normalized = preg_replace('/\s+/', ' ', trim($paths));
            $oldDefaults = [
                'mitgliedschaftsgruppen groups myself.mitgliedschaftsgruppen myself.groups',
                'mitgliedschaftsgruppen groups myself.member_groups myself.mitgliedschaftsgruppen myself.groups',
            ];
            if (in_array($normalized, $oldDefaults, true) && !str_contains($paths, "\n") && !str_contains($paths, "\r")) {
                $params['groups_claim_paths'] = str_replace(' ', ',', $normalized);
            }
        }

        $json = json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $query = $db->getQuery(true)
            ->update($db->quoteName('#__extensions'))
            ->set($db->quoteName('params') . ' = ' . $db->quote($json))
            ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('com_easyverein_oidc'));
        $db->setQuery($query)->execute();

        return true;
    }
}