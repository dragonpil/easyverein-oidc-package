<?php

/*
 * @copyright (C) 2026 Robert Banniza
 * @license GNU General Public License version 3 or later; see LICENSE.txt
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Ilarp\Component\EasyvereinOidc\Site\Controller;

defined('_JEXEC') or die;

use Ilarp\Component\EasyvereinOidc\Site\Service\OidcService;
use Ilarp\Component\EasyvereinOidc\Site\Service\ProfileSyncException;
use Ilarp\Component\EasyvereinOidc\Site\Service\ReturnUrl;
use Ilarp\Component\EasyvereinOidc\Site\Service\UserSyncService;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;

final class AuthController extends BaseController
{
    public function login(): void
    {
        $app = Factory::getApplication();
        $session = $app->getSession();
        $session->set('easyverein_oidc_return_url', null);
        $params = ComponentHelper::getParams('com_easyverein_oidc');

        $return = (string) $app->input->getBase64('return', '');
        $returnUrl = $return !== '' ? base64_decode($return, true) : '';
        $returnUrl = is_string($returnUrl) ? ReturnUrl::validate($returnUrl) : null;
        if ($returnUrl !== null) {
            $session->set('easyverein_oidc_return_url', $returnUrl);
        }

        try {
            $oidc = new OidcService($params);
            $this->setRedirect($oidc->buildAuthorizationUrl());
        } catch (\Throwable $e) {
            $session->set('easyverein_oidc_return_url', null);
            error_log('com_easyverein_oidc login failed: ' . $e->getMessage());
            $app->enqueueMessage(Text::sprintf('COM_EASYVEREIN_OIDC_LOGIN_ERROR', $e->getMessage()), 'error');
            $this->setRedirect(Uri::root());
        }
    }

    public function callback(): void
    {
        $app = Factory::getApplication();
        $params = ComponentHelper::getParams('com_easyverein_oidc');

        try {
            $oidc = new OidcService($params);
            $tokenData = $oidc->handleCallback();

            // Only consume the return after state validation; an unsolicited callback
            // must not erase the return for an ongoing login transaction.
            $session = $app->getSession();
            $returnUrl = $session->get('easyverein_oidc_return_url', '');
            $session->set('easyverein_oidc_return_url', null);
            $returnUrl = is_string($returnUrl) ? ReturnUrl::validate($returnUrl) : null;

            if (!PluginHelper::isEnabled('authentication', 'easyverein_oidc') || !PluginHelper::isEnabled('user', 'joomla')) {
                throw new \RuntimeException('Bitte die Plugins Authentifizierung - EasyVerein OIDC und Benutzer - Joomla aktivieren.');
            }

            $syncService = new UserSyncService($params);
            $user = $syncService->sync($tokenData['claims'], (string) ($tokenData['access_token'] ?? ''));

            $ticket = bin2hex(random_bytes(32));
            $session->set('easyverein_oidc_login_ticket', ['token' => $ticket, 'user_id' => (int) $user->id, 'expires' => time() + 60]);
            try {
                $success = $app->login(['username' => $user->username, 'easyverein_oidc_ticket' => $ticket]);
            } finally {
                $session->set('easyverein_oidc_login_ticket', null);
            }
            if ($success !== true || (int) $app->getIdentity()->id !== (int) $user->id) {
                throw new \RuntimeException('Joomla-Anmeldung abgelehnt. Bitte Benutzerstatus und Anmeldeberechtigungen pruefen.');
            }
            // Reload the component-local file too, including installations with stale global files.
            $app->getLanguage()->load('com_easyverein_oidc', JPATH_SITE . '/components/com_easyverein_oidc', null, true);
            $app->getLanguage()->load('com_easyverein_oidc', JPATH_SITE, null, true);
            try {
                // Reload after Joomla login updated the last-visit date in the database.
                $syncService->syncProfileFields(new User((int) $user->id), $tokenData['claims']);
            } catch (\Throwable $e) {
                error_log('com_easyverein_oidc profile sync failed: ' . $e->getMessage());
                $message = Text::_('COM_EASYVEREIN_OIDC_PROFILE_SYNC_ERROR');
                $detail = trim($e->getMessage());
                $category = 'generic';
                $fieldId = null;
                if (preg_match('/custom field\s+(\d+)/i', $detail, $matches) === 1) {
                    $fieldId = (int) $matches[1];
                }
                if ($e instanceof ProfileSyncException) {
                    $category = $e->reason;
                    $keys = [
                        'plugin' => 'COM_EASYVEREIN_OIDC_PROFILE_SYNC_PLUGIN',
                        'fields' => 'COM_EASYVEREIN_OIDC_PROFILE_SYNC_FIELDS',
                        'field_definition' => 'COM_EASYVEREIN_OIDC_PROFILE_SYNC_FIELD_DEFINITION',
                        'profile_save' => 'COM_EASYVEREIN_OIDC_PROFILE_SYNC_PROFILE_SAVE',
                        'field_save' => 'COM_EASYVEREIN_OIDC_PROFILE_SYNC_FIELD_SAVE',
                    ];
                    if (isset($keys[$e->reason])) {
                        $message = Text::sprintf('COM_EASYVEREIN_OIDC_PROFILE_SYNC_ERROR_WITH_DETAIL', Text::_($keys[$e->reason]));
                        if ($fieldId !== null) {
                            $message .= ' (field_id=' . $fieldId . ')';
                        }
                    }
                }
                if ($detail !== '' && $category === 'generic') {
                    $message = Text::sprintf('COM_EASYVEREIN_OIDC_PROFILE_SYNC_ERROR_WITH_DETAIL', $detail);
                }
                $app->enqueueMessage($message, 'warning');
            }
            $session->set('easyverein_oidc_id_token', (string) ($tokenData['id_token'] ?? ''));

            // Routing here would merge the callback's code/state into the target.
            $this->setRedirect($returnUrl ?? Uri::root(), Text::_('COM_EASYVEREIN_OIDC_LOGIN_SUCCESS'));
        } catch (\Throwable $e) {
            error_log('com_easyverein_oidc callback failed: ' . $e->getMessage());
            $app->enqueueMessage(Text::sprintf('COM_EASYVEREIN_OIDC_LOGIN_ERROR', $e->getMessage()), 'error');
            $this->setRedirect(Uri::root());
        }
    }

    public function logout(): void
    {
        $app = Factory::getApplication();
        $params = ComponentHelper::getParams('com_easyverein_oidc');

        $logoutUrl = '';
        try {
            $oidc = new OidcService($params);
            $logoutUrl = $oidc->buildLogoutUrl((string) $app->getSession()->get('easyverein_oidc_id_token', ''));
        } catch (\Throwable $e) {
            error_log('com_easyverein_oidc logout url build failed: ' . $e->getMessage());
            $logoutUrl = '';
        }

        try {
            $app->logout((int) $app->getIdentity()->id);
        } catch (\Throwable $e) {
            $session = $app->getSession();
            $session->destroy();
        }

        $this->setRedirect($logoutUrl !== '' ? $logoutUrl : Uri::root(), Text::_('COM_EASYVEREIN_OIDC_LOGOUT_SUCCESS'));
    }
}
