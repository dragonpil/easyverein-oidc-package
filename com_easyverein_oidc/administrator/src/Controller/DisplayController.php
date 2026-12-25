<?php

/*
 * @copyright (C) 2026 Robert Banniza
 * @license GNU General Public License version 3 or later; see LICENSE.txt
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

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
