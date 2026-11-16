<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Ilarp\Module\EasyvereinOidcLogin\Site\Helper\EasyvereinOidcLoginHelper;
use Joomla\CMS\Helper\ModuleHelper;

$displayData = EasyvereinOidcLoginHelper::buildDisplayData($params);

require ModuleHelper::getLayoutPath('mod_easyverein_oidc_login', $params->get('layout', 'default'));
