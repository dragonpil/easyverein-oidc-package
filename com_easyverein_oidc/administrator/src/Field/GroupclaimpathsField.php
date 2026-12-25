<?php

/*
 * @copyright (C) 2026 Robert Banniza
 * @license GNU General Public License version 3 or later; see LICENSE.txt
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Ilarp\Component\EasyvereinOidc\Administrator\Field;

use Joomla\CMS\Form\Field\TextField;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;

\defined('_JEXEC') or die;

final class GroupclaimpathsField extends TextField
{
    protected $type = 'Groupclaimpaths';

    protected function getInput(): string
    {
        $escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $value = is_string($this->value) ? $this->value : '';
        $id = (string) $this->id;
        $containerId = 'group-claim-paths-' . preg_replace('/[^a-zA-Z0-9_-]/', '-', $id);
        $labels = [];
        foreach (['HELP', 'SELECT', 'ADD', 'REFRESH', 'LOADING', 'LOADED', 'NO_CLAIMS', 'ERROR', 'EMPTY', 'REMOVE', 'SAVED'] as $key) {
            $labels[$key] = Text::_('COM_EASYVEREIN_OIDC_GROUP_PATHS_' . $key);
        }

        $config = [
            'containerId' => $containerId,
            'claimsUrl' => Route::_('index.php?option=com_easyverein_oidc&task=mapping.cachedclaims&format=json&' . Session::getFormToken() . '=1', false),
            'labels' => $labels,
            // Preserve the original value, including CRLFs normalized by the HTML parser.
            'value' => $value,
        ];
        $json = json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === false) {
            $json = 'null';
        }

        $html = [];
        $html[] = '<div id="' . $escape($containerId) . '" class="easyverein-group-claim-paths">';
        $html[] = '<p>' . $escape($labels['HELP']) . '</p>';
        $html[] = '<div data-role="fallback">';
        // HTML ignores the first literal newline immediately after the opening tag.
        $html[] = '<textarea id="' . $escape($id) . '-raw" name="' . $escape((string) $this->name) . '" aria-label="' . $escape(Text::_('COM_EASYVEREIN_OIDC_GROUPS_CLAIM_PATHS')) . '" rows="4" class="form-control">' . "\n" . $escape($value) . '</textarea>';
        $html[] = '</div>';
        $html[] = '<input type="hidden" id="' . $escape($id) . '" name="' . $escape((string) $this->name) . '" value="' . $escape($value) . '" disabled>';
        $html[] = '<div data-role="builder" hidden>';
        $html[] = '<button type="button" class="btn btn-secondary" data-role="refresh">' . $escape($labels['REFRESH']) . '</button> ';
        $html[] = '<span data-role="status" role="status" aria-live="polite"></span>';
        $html[] = '<fieldset><legend>' . $escape($labels['SELECT']) . '</legend>';
        $html[] = '<p data-role="empty" hidden>' . $escape($labels['EMPTY']) . '</p>';
        $html[] = '<div data-role="paths"></div></fieldset>';
        $html[] = '<button type="button" class="btn btn-secondary" data-role="add">' . $escape($labels['ADD']) . '</button>';
        $html[] = '</div></div>';

        $script = <<<'JS'
<script>
(function (config) {
    if (!config) return;
    const root = document.getElementById(config.containerId);
    if (!root) return;
    const get = role => root.querySelector('[data-role="' + role + '"]');
    const raw = get('fallback').querySelector('textarea');
    const hidden = root.querySelector('input[type="hidden"]');
    const pathsEl = get('paths');
    const form = raw.form;
    const parse = value => value.split(/[\r\n,]+/).map(path => path.trim()).filter(Boolean);
    let selected = Array.from(new Set(parse(config.value)));
    let discovered = new Set();

    function sync() {
        hidden.value = selected.filter(Boolean).join('\n');
        hidden.dispatchEvent(new Event('change', {bubbles: true}));
    }

    function render() {
        pathsEl.replaceChildren();
        get('empty').hidden = discovered.size !== 0;
        selected.forEach(function (path, index) {
            const row = document.createElement('div');
            const select = document.createElement('select');
            select.className = 'form-select';
            select.setAttribute('aria-label', config.labels.SELECT);
            const placeholder = document.createElement('option');
            placeholder.value = '';
            placeholder.textContent = config.labels.SELECT;
            select.appendChild(placeholder);
            // Existing paths remain visible and unchanged until explicitly removed.
            const paths = Array.from(discovered);
            if (path && !discovered.has(path)) paths.unshift(path);
            paths.forEach(function (candidate) {
                const option = document.createElement('option');
                option.value = candidate;
                option.textContent = candidate + (discovered.has(candidate) ? '' : ' (' + config.labels.SAVED + ')');
                select.appendChild(option);
            });
            select.value = path;
            select.addEventListener('change', function () {
                selected[index] = select.value;
                sync();
            });
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'btn btn-secondary';
            remove.textContent = config.labels.REMOVE;
            remove.addEventListener('click', function () { selected.splice(index, 1); sync(); render(); });
            row.append(select, remove);
            pathsEl.appendChild(row);
        });
    }

    function claimPaths(claims) {
        const paths = new Set();
        const add = path => {
            if (path && path === path.trim() && !/[\r\n,]/.test(path)) paths.add(path);
        };
        claims.forEach(function (item) {
            if (!item || typeof item.path !== 'string' || item.path === '') return;
            const parts = item.path.split('.');
            // An integer child identifies an array, even when its entries are objects.
            parts.forEach(function (part, index) {
                if (index > 0 && /^\d+$/.test(part)) add(parts.slice(0, index).join('.'));
            });
        });
        return paths;
    }

    async function loadClaims() {
        get('refresh').disabled = true;
        get('status').textContent = config.labels.LOADING;
        try {
            const response = await fetch(config.claimsUrl, {credentials: 'same-origin', cache: 'no-store', headers: {'Accept': 'application/json'}});
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const data = await response.json();
            if (!data.ok || !Array.isArray(data.claims)) throw new Error(data.message || config.labels.ERROR);
            discovered = claimPaths(data.claims);
            render();
            get('status').textContent = data.claims.length ? config.labels.LOADED : config.labels.NO_CLAIMS;
        } catch (error) {
            get('status').textContent = config.labels.ERROR + ': ' + (error && error.message ? error.message : '');
        } finally {
            get('refresh').disabled = false;
        }
    }

    get('add').addEventListener('click', function () { selected.push(''); render(); });
    get('refresh').addEventListener('click', loadClaims);
    if (form) {
        form.addEventListener('reset', function () {
            setTimeout(function () {
                hidden.value = config.value;
                selected = Array.from(new Set(parse(config.value)));
                render();
            }, 0);
        });
    }
    render();
    hidden.value = config.value;
    raw.disabled = true;
    hidden.disabled = false;
    get('fallback').hidden = true;
    get('builder').hidden = false;
    loadClaims();
})(__CONFIG__);
</script>
JS;
        $html[] = str_replace('__CONFIG__', $json, $script);

        return implode("\n", $html);
    }
}