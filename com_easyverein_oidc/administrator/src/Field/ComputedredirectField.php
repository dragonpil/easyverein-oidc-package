<?php

declare(strict_types=1);

namespace Ilarp\Component\EasyvereinOidc\Administrator\Field;

use Joomla\CMS\Form\Field\TextField;
use Joomla\CMS\Uri\Uri;

defined('_JEXEC') or die;

final class ComputedredirectField extends TextField
{
    protected $type = 'Computedredirect';

    protected function getInput(): string
    {
        $root = rtrim(Uri::root(), '/');
        $root = preg_replace('#/administrator$#', '', $root);
        $path = (string) $this->element['client'] === 'administrator'
            ? '/administrator/index.php?option=com_ajax&module=easyverein_oidc_admin&format=raw&flow=callback'
            : '/index.php?option=com_easyverein_oidc&task=auth.callback';
        $value = is_string($root) && $root !== '' ? $root . $path : ltrim($path, '/');

        $this->value = $value;

        $attributes = [
            'readonly' => 'readonly',
            'disabled' => 'disabled',
            'class' => 'readonly',
        ];

        $htmlAttributes = '';
        foreach ($attributes as $key => $attributeValue) {
            $htmlAttributes .= ' ' . $key . '="' . htmlspecialchars($attributeValue, ENT_QUOTES, 'UTF-8') . '"';
        }

        return '<input type="text" value="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '"' . $htmlAttributes . ' />';
    }
}
