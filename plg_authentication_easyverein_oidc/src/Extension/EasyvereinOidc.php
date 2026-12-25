<?php

/*
 * @copyright (C) 2026 Robert Banniza
 * @license GNU General Public License version 3 or later; see LICENSE.txt
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Ilarp\Plugin\Authentication\EasyvereinOidc\Extension;

use Joomla\CMS\Authentication\Authentication;
use Joomla\CMS\Event\User\AuthenticationEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\User\UserFactoryAwareTrait;
use Joomla\Event\SubscriberInterface;

defined('_JEXEC') or die;

final class EasyvereinOidc extends CMSPlugin implements SubscriberInterface
{
    use UserFactoryAwareTrait;

    public static function getSubscribedEvents(): array
    {
        return ['onUserAuthenticate' => 'onUserAuthenticate'];
    }

    public function onUserAuthenticate(AuthenticationEvent $event): void
    {
        $credentials = $event->getCredentials();
        if ((!$this->getApplication()->isClient('site') && !$this->getApplication()->isClient('administrator'))
            || !isset($credentials['easyverein_oidc_ticket']) || !is_string($credentials['easyverein_oidc_ticket'])) {
            return;
        }

        $session = $this->getApplication()->getSession();
        $ticket = $session->get('easyverein_oidc_login_ticket');
        // Consume before examining the ticket; it must never authenticate twice.
        $session->set('easyverein_oidc_login_ticket', null);
        if (!is_array($ticket) || !isset($ticket['token'], $ticket['user_id'], $ticket['expires'])
            || !is_string($ticket['token']) || !hash_equals($ticket['token'], $credentials['easyverein_oidc_ticket'])
            || (int) $ticket['expires'] < time()) {
            return;
        }

        $user = $this->getUserFactory()->loadUserById((int) $ticket['user_id']);
        if ((int) $user->id <= 0 || (int) $user->block !== 0 || $user->username !== ($credentials['username'] ?? null)) {
            return;
        }
        if ($this->getApplication()->isClient('site') && $this->getApplication()->get('offline') && !$user->authorise('core.login.offline')) {
            return;
        }

        $response = $event->getAuthenticationResponse();
        $response->type = 'EasyvereinOidc';
        $response->username = $user->username;
        $response->fullname = $user->name;
        $response->email = $user->email;
        $response->language = $user->getParam('language');
        $response->status = Authentication::STATUS_SUCCESS;
        $response->error_message = '';
        $event->stopPropagation();
    }
}