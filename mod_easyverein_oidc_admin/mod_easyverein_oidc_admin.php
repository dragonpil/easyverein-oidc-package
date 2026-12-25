<?php

/*
 * @copyright (C) 2026 Robert Banniza
 * @license GNU General Public License version 3 or later; see LICENSE.txt
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;

$url = 'index.php?option=com_ajax&module=easyverein_oidc_admin&format=raw&flow=login&'
    . Session::getFormToken() . '=1';
$label = trim((string) $params->get('login_label', ''));
$label = $label !== '' ? $label : Text::_('MOD_EASYVEREIN_OIDC_ADMIN_LOGIN');

$color = static function (string $name, string $default) use ($params): string {
    $value = trim((string) $params->get($name, $default));
    if (!preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i', $value)) {
        error_log('mod_easyverein_oidc_admin: invalid ' . $name);
        return $default;
    }
    return $value;
};
$shape = (string) $params->get('button_shape', 'rounded');
$shapes = ['square' => '0', 'rounded' => '6px', 'pill' => '999px'];
if (!isset($shapes[$shape])) {
    error_log('mod_easyverein_oidc_admin: invalid button_shape');
    $shape = 'rounded';
}
$font = (string) $params->get('button_font', 'system');
$fonts = ['system' => 'inherit', 'sans-serif' => 'sans-serif', 'serif' => 'serif', 'monospace' => 'monospace'];
if (!isset($fonts[$font])) {
    error_log('mod_easyverein_oidc_admin: invalid button_font');
    $font = 'system';
}
$fontSize = trim((string) $params->get('button_font_size', '1rem'));
if (!preg_match('/^(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)(?:px|em|rem|%)$/', $fontSize)) {
    error_log('mod_easyverein_oidc_admin: invalid button_font_size');
    $fontSize = '1rem';
}
$background = $color('button_color', '#0d6efd');
$style = 'background-color:' . $background
    . ';border-color:' . $background
    . ';color:' . $color('button_text_color', '#ffffff')
    . ';--easyverein-admin-hover:' . $color('button_hover_color', '#0b5ed7')
    . ';border-radius:' . $shapes[$shape]
    . ';font-family:' . $fonts[$font]
    . ';font-size:' . $fontSize;
?>
<div class="d-grid gap-2">
    <style>
        .mod-easyverein-oidc-admin-btn:hover {
            background-color: var(--easyverein-admin-hover) !important;
            border-color: var(--easyverein-admin-hover) !important;
        }
    </style>
    <a class="btn btn-primary mod-easyverein-oidc-admin-btn" href="<?php echo htmlspecialchars($url, ENT_QUOTES, 'UTF-8'); ?>" style="<?php echo htmlspecialchars($style, ENT_QUOTES, 'UTF-8'); ?>">
        <?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?>
    </a>
</div>
