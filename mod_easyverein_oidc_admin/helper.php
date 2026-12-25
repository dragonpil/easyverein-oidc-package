<?php

/*
 * @copyright (C) 2026 Robert Banniza
 * @license GNU General Public License version 3 or later; see LICENSE.txt
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

defined('_JEXEC') or die;

use Ilarp\Component\EasyvereinOidc\Site\Service\OidcService;
use Ilarp\Component\EasyvereinOidc\Site\Service\RedirectUri;
use Ilarp\Component\EasyvereinOidc\Site\Service\UserSyncService;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\Attribute\AllowUnauthorizedAdministratorAccess;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;

final class ModEasyvereinOidcAdminHelper
{
    #[AllowUnauthorizedAdministratorAccess]
    public static function getAjax(): void
    {
        $app = Factory::getApplication();
        $app->getLanguage()->load('mod_easyverein_oidc_admin', JPATH_ADMINISTRATOR);
        $loginPage = rtrim(Uri::base(), '/') . '/index.php';

        try {
            if (!$app->isClient('administrator') || !$app->getIdentity()->guest) {
                throw new RuntimeException(Text::_('MOD_EASYVEREIN_OIDC_ADMIN_GUEST_ONLY'));
            }

            $params = ComponentHelper::getParams('com_easyverein_oidc');
            $callback = RedirectUri::administrator();
            $oidc = new OidcService($params, $callback);
            $flow = $app->input->getCmd('flow', '');

            if ($flow === 'login') {
                if (!Session::checkToken('get')) {
                    throw new RuntimeException(Text::_('JINVALID_TOKEN'));
                }
                $app->redirect($oidc->buildAuthorizationUrl());
                return;
            }
            if ($flow !== 'callback') {
                throw new RuntimeException(Text::_('MOD_EASYVEREIN_OIDC_ADMIN_INVALID_REQUEST'));
            }

            $tokenData = $oidc->handleCallback();
            if (!PluginHelper::isEnabled('authentication', 'easyverein_oidc') || !PluginHelper::isEnabled('user', 'joomla')) {
                throw new RuntimeException(Text::_('MOD_EASYVEREIN_OIDC_ADMIN_PLUGINS_REQUIRED'));
            }

            $sync = new UserSyncService($params);
            $allowed = false;
            foreach ($sync->mappedGroupIds($tokenData['claims']) as $groupId) {
                if (Access::checkGroup($groupId, 'core.login.admin') || Access::checkGroup($groupId, 'core.admin')) {
                    $allowed = true;
                    break;
                }
            }
            if (!$allowed) {
                throw new RuntimeException(Text::_('MOD_EASYVEREIN_OIDC_ADMIN_NO_GROUP'));
            }

            $user = $sync->sync($tokenData['claims'], (string) ($tokenData['access_token'] ?? ''));
            $session = $app->getSession();
            $ticket = bin2hex(random_bytes(32));
            $session->set('easyverein_oidc_login_ticket', ['token' => $ticket, 'user_id' => (int) $user->id, 'expires' => time() + 60]);
            try {
                $success = $app->login(
                    ['username' => $user->username, 'easyverein_oidc_ticket' => $ticket],
                    ['action' => 'core.login.admin', 'entry_url' => $loginPage]
                );
            } finally {
                $session->set('easyverein_oidc_login_ticket', null);
            }
            if ($success !== true || (int) $app->getIdentity()->id !== (int) $user->id) {
                throw new RuntimeException(Text::_('MOD_EASYVEREIN_OIDC_ADMIN_LOGIN_FAILED'));
            }

            $app->redirect($loginPage);
        } catch (Throwable $e) {
            error_log('com_easyverein_oidc administrator login failed: ' . $e->getMessage());
            $app->enqueueMessage(Text::sprintf('MOD_EASYVEREIN_OIDC_ADMIN_ERROR', $e->getMessage()), 'error');
            $app->redirect($loginPage);
        }
    }
}
