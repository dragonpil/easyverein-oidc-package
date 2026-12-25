<?php

/*
 * @copyright (C) 2026 Robert Banniza
 * @license GNU General Public License version 3 or later; see LICENSE.txt
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

defined('_JEXEC') or die;

use Ilarp\Module\EasyvereinOidcLogin\Site\Helper\EasyvereinOidcLoginHelper;
use Joomla\CMS\Helper\ModuleHelper;

$displayData = EasyvereinOidcLoginHelper::buildDisplayData($params);

require ModuleHelper::getLayoutPath('mod_easyverein_oidc_login', $params->get('layout', 'default'));
