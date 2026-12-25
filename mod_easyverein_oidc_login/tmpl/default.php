<?php

/*
 * @copyright (C) 2026 Robert Banniza
 * @license GNU General Public License version 3 or later; see LICENSE.txt
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$loginHref = html_entity_decode((string) ($displayData['loginUrl'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
$logoutHref = html_entity_decode((string) ($displayData['logoutUrl'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
$buttonStyle = [
    'color:' . htmlspecialchars((string) ($displayData['buttonTextColor'] ?? '#ffffff'), ENT_QUOTES, 'UTF-8') . ';',
    'background-color:' . htmlspecialchars((string) ($displayData['buttonColor'] ?? '#0d6efd'), ENT_QUOTES, 'UTF-8') . ';',
    'font-family:' . htmlspecialchars((string) ($displayData['buttonFont'] ?? 'system'), ENT_QUOTES, 'UTF-8') . ';',
    'font-size:' . htmlspecialchars((string) ($displayData['buttonFontSize'] ?? '14px'), ENT_QUOTES, 'UTF-8') . ';',
];

$shapeClass = 'rounded';
$shape = strtolower((string) ($displayData['buttonShape'] ?? 'rounded'));
if (in_array($shape, ['square', 'rounded', 'pill'], true)) {
    $shapeClass = $shape;
}

$buttonClass = 'mod-easyverein-oidc-login-btn ' . $shapeClass;
if ($shape === 'square') {
    $buttonStyle[] = 'border-radius:0;';
} elseif ($shape === 'rounded') {
    $buttonStyle[] = 'border-radius:6px;';
} elseif ($shape === 'pill') {
    $buttonStyle[] = 'border-radius:999px;';
}

$buttonStyle[] = 'border:1px solid transparent;';
$buttonStyle[] = 'padding:0.5rem 1rem;';
$buttonStyle[] = 'text-decoration:none;';
$buttonStyle[] = 'display:inline-block;';
$buttonStyle[] = 'line-height:1.4;';
$buttonStyle[] = 'cursor:pointer;';
$buttonStyle = implode(' ', $buttonStyle);
$hoverColor = htmlspecialchars((string) ($displayData['buttonHoverColor'] ?? '#0b5ed7'), ENT_QUOTES, 'UTF-8');
?>
<!-- mod_easyverein_oidc_login v1.0.8 -->
<div class="mod-easyverein-oidc-login" style="display:flex;justify-content:center;align-items:center;flex-wrap:wrap;gap:8px;text-align:center;">
    <style>
        .mod-easyverein-oidc-login-btn:hover {
            background-color: <?php echo $hoverColor; ?> !important;
        }
    </style>
<?php if ($displayData['guest']): ?>
    <a class="<?php echo htmlspecialchars($buttonClass, ENT_QUOTES, 'UTF-8'); ?>" href="<?php echo $loginHref; ?>" style="<?php echo $buttonStyle; ?>">
        <?php echo htmlspecialchars($displayData['loginLabel'], ENT_QUOTES, 'UTF-8'); ?>
    </a>
<?php else: ?>
    <?php if ($displayData['showAvatar'] && $displayData['avatar'] !== ''): ?>
        <img
            src="/<?php echo htmlspecialchars(ltrim((string) $displayData['avatar'], '/'), ENT_QUOTES, 'UTF-8'); ?>"
            alt="<?php echo Text::_('MOD_EASYVEREIN_OIDC_AVATAR_ALT'); ?>"
            style="width:32px;height:32px;border-radius:50%;object-fit:cover;vertical-align:middle;"
        >
    <?php endif; ?>

    <?php if ($displayData['showGreeting']): ?>
        <span style="margin-left:8px;margin-right:8px;">
            <?php echo Text::sprintf('MOD_EASYVEREIN_OIDC_HELLO_NAME', htmlspecialchars((string) $displayData['firstName'], ENT_QUOTES, 'UTF-8')); ?>
        </span>
    <?php endif; ?>

    <a class="<?php echo htmlspecialchars($buttonClass, ENT_QUOTES, 'UTF-8'); ?>" href="<?php echo $logoutHref; ?>" style="<?php echo $buttonStyle; ?>">
        <?php echo Text::_('MOD_EASYVEREIN_OIDC_LOGOUT'); ?>
    </a>
<?php endif; ?>
</div>
