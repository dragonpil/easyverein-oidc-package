<?php

declare(strict_types=1);

use Ilarp\Component\EasyvereinOidc\Administrator\Extension\EasyvereinOidcComponent;
use Joomla\CMS\Dispatcher\ComponentDispatcherFactoryInterface;
use Joomla\CMS\Extension\ComponentInterface;
use Joomla\CMS\Extension\Service\Provider\ComponentDispatcherFactory;
use Joomla\CMS\Extension\Service\Provider\MVCFactory;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

return new class implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->registerServiceProvider(new MVCFactory('Ilarp\\Component\\EasyvereinOidc'));
        $container->registerServiceProvider(new ComponentDispatcherFactory('Ilarp\\Component\\EasyvereinOidc'));

        $container->set(
            ComponentInterface::class,
            function (Container $container) {
                $component = new EasyvereinOidcComponent($container->get(ComponentDispatcherFactoryInterface::class));
                $component->setMVCFactory($container->get(MVCFactoryInterface::class));

                return $component;
            }
        );
    }
};
