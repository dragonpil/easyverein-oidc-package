<?php

/*
 * @copyright (C) 2026 Robert Banniza
 * @license GNU General Public License version 3 or later; see LICENSE.txt
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

defined('_JEXEC') or die;

use Ilarp\Plugin\Authentication\EasyvereinOidc\Extension\EasyvereinOidc;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

return new class implements ServiceProviderInterface {
    public function register(Container $container)
    {
        $container->set(PluginInterface::class, function (Container $container) {
            $plugin = new EasyvereinOidc((array) PluginHelper::getPlugin('authentication', 'easyverein_oidc'));
            $plugin->setApplication(Factory::getApplication());
            $plugin->setUserFactory($container->get(UserFactoryInterface::class));

            return $plugin;
        });
    }
};