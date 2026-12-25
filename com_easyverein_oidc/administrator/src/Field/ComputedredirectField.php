<?php

/*
 * @copyright (C) 2026 Robert Banniza
 * @license GNU General Public License version 3 or later; see LICENSE.txt
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Ilarp\Component\EasyvereinOidc\Administrator\Field;

use Ilarp\Component\EasyvereinOidc\Site\Service\RedirectUri;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Form\Field\TextField;

defined('_JEXEC') or die;

final class ComputedredirectField extends TextField
{
    protected $type = 'Computedredirect';

    protected function getInput(): string
    {
        $value = match ((string) $this->element['client']) {
            'administrator' => RedirectUri::administrator(),
            'claim-test' => RedirectUri::claimTest(),
            default => RedirectUri::frontend(ComponentHelper::getParams('com_easyverein_oidc')),
        };
        return '<output id="' . htmlspecialchars($this->id, ENT_QUOTES, 'UTF-8')
            . '" class="d-block fs-5 text-break user-select-all" dir="ltr">'
            . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '</output>';
    }
}
