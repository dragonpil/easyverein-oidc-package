<?php

/*
 * @copyright (C) 2026 Robert Banniza
 * @license GNU General Public License version 3 or later; see LICENSE.txt
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Ilarp\Module\EasyvereinOidcLogin\Site\Helper;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\Registry\Registry;

final class EasyvereinOidcLoginHelper
{
    public static function buildDisplayData(Registry $params): array
    {
        $app = Factory::getApplication();
        $identity = $app->getIdentity();
        $return = base64_encode((string) Uri::getInstance()->toString());

        $root = rtrim(Uri::root(), '/');
        $root = preg_replace('#/administrator$#', '', $root);
        $base = (is_string($root) && $root !== '' ? $root : '');

        $loginUrl = $base . '/index.php?option=com_easyverein_oidc&task=auth.login&return=' . rawurlencode($return);
        $logoutUrl = $base . '/index.php?option=com_easyverein_oidc&task=auth.logout';

        $userParams = new Registry((string) $identity->get('params', ''));
        $avatar = (string) $userParams->get('easyverein_avatar', '');
        $nickname = trim((string) $userParams->get('easyverein_nickname', ''));

        $name = $nickname !== '' ? $nickname : trim((string) $identity->name);
        $firstName = $name;
        if ($name !== '') {
            $parts = preg_split('/\s+/u', $name);
            if (is_array($parts) && isset($parts[0])) {
                $firstName = trim((string) $parts[0]);
            }
        }

        return [
            'guest' => (bool) $identity->guest,
            'loginUrl' => $loginUrl,
            'logoutUrl' => $logoutUrl,
            'name' => $name,
            'firstName' => $firstName,
            'avatar' => $avatar,
            'showAvatar' => (int) $params->get('show_avatar', 1) === 1,
            'showGreeting' => (int) $params->get('show_greeting', 1) === 1,
            'loginLabel' => (string) $params->get('login_label', 'Mit EasyVerein anmelden'),
            'buttonColor' => (string) $params->get('button_color', '#0d6efd'),
            'buttonTextColor' => (string) $params->get('button_text_color', '#ffffff'),
            'buttonHoverColor' => (string) $params->get('button_hover_color', '#0b5ed7'),
            'buttonShape' => (string) $params->get('button_shape', 'rounded'),
            'buttonFont' => (string) $params->get('button_font', 'system'),
            'buttonFontSize' => (string) $params->get('button_font_size', '14px'),
        ];
    }
}
