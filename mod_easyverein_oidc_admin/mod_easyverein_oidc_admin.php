<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;

$url = 'index.php?option=com_ajax&module=easyverein_oidc_admin&format=raw&flow=login&'
    . Session::getFormToken() . '=1';
?>
<div class="d-grid gap-2">
    <a class="btn btn-primary" href="<?php echo htmlspecialchars($url, ENT_QUOTES, 'UTF-8'); ?>">
        <?php echo Text::_('MOD_EASYVEREIN_OIDC_ADMIN_LOGIN'); ?>
    </a>
</div>
