<?php

declare(strict_types=1);

namespace Ilarp\Component\EasyvereinOidc\Administrator\Controller;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;

\defined('_JEXEC') or die;

final class DisplayController extends BaseController
{
    public function display($cachable = false, $urlparams = []): static
    {
        $app = Factory::getApplication();
        $app->redirect(
            Route::_('index.php?option=com_config&view=component&component=com_easyverein_oidc', false)
        );

        return $this;
    }
}
