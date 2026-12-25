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
use Joomla\Registry\Registry;

final class RedirectUri
{
    public static function frontend(Registry $params): string
    {
        $configured = trim((string) $params->get('redirect_uri', ''));
        if ($configured !== '') {
            return $configured;
        }

        $root = preg_replace('#/administrator$#', '', rtrim(Uri::root(), '/'));
        if (!is_string($root) || $root === '') {
            throw new \RuntimeException('Redirect-URI konnte nicht automatisch berechnet werden.');
        }
        return $root . '/index.php?option=com_easyverein_oidc&task=auth.callback';
    }

    public static function administrator(): string
    {
        return rtrim(Uri::base(), '/') . '/index.php?option=com_ajax&module=easyverein_oidc_admin&format=raw&flow=callback';
    }

    public static function claimTest(): string
    {
        $root = rtrim(Uri::root(), '/');
        if (!str_ends_with($root, '/administrator')) {
            $root .= '/administrator';
        }
        return $root . '/index.php?option=com_easyverein_oidc&task=mapping.callback';
    }
}
