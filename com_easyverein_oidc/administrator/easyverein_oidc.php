<?php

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
