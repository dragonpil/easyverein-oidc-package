<?php

/*
 * @copyright (C) 2026 Robert Banniza
 * @license GNU General Public License version 3 or later; see LICENSE.txt
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Dispatcher\ComponentDispatcherFactoryInterface;
use Joomla\CMS\Extension\ComponentInterface;
use Joomla\CMS\Factory;

$app = Factory::getApplication();
$container = Factory::getContainer();

$component = $container->get(ComponentInterface::class);
$component->boot($app->getName());

$dispatcher = $component->getDispatcher($app);
$dispatcher->dispatch();
