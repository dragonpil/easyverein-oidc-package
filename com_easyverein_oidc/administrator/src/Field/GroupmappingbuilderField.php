<?php

/*
 * @copyright (C) 2026 Robert Banniza
 * @license GNU General Public License version 3 or later; see LICENSE.txt
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Ilarp\Component\EasyvereinOidc\Administrator\Field;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\TextField;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;

\defined('_JEXEC') or die;

final class GroupmappingbuilderField extends TextField
{
    protected $type = 'Groupmappingbuilder';

    protected function getInput(): string
    {
        $escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $text = static fn(string $key): string => Text::_('COM_EASYVEREIN_OIDC_GROUP_BUILDER_' . $key);
        $value = is_string($this->value) ? $this->value : '';
        $id = (string) $this->id;
        $containerId = 'groupmap-builder-' . preg_replace('/[^a-zA-Z0-9_-]/', '-', $id);
        $groups = [];
        $groupError = false;

        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->getQuery(true)
                ->select([$db->quoteName('id'), $db->quoteName('title')])
                ->from($db->quoteName('#__usergroups'))
                ->order($db->quoteName('title') . ' ASC, ' . $db->quoteName('id') . ' ASC');
            foreach ($db->setQuery($query)->loadAssocList() as $group) {
                // Keep IDs as strings until a new selection is made, avoiding JS integer rounding.
                $groups[] = ['id' => (string) $group['id'], 'title' => (string) $group['title']];
            }
        } catch (\Throwable $e) {
            $groupError = true;
        }

        $labels = [];
        foreach (['HELP', 'SAMPLE_HINT', 'REMOTE', 'JOOMLA', 'DELETE', 'ADD', 'REFRESH', 'SELECT', 'UNKNOWN', 'INVALID', 'TRY_BUILDER', 'LOADING', 'LOADED', 'NO_CLAIMS', 'ERROR', 'GROUPS_ERROR'] as $key) {
            $labels[$key] = $text($key);
        }

        $config = [
            'containerId' => $containerId,
            'groups' => $groups,
            'groupError' => $groupError,
            'claimsUrl' => Route::_('index.php?option=com_easyverein_oidc&task=mapping.cachedclaims&format=json&' . Session::getFormToken() . '=1', false),
            'labels' => $labels,
        ];
        $json = json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === false) {
            // Leave the raw textarea usable if the builder configuration cannot be encoded.
            $json = 'null';
        }

        $html = [];
        $html[] = '<div id="' . $escape($containerId) . '" class="easyverein-groupmap-builder">';
        $html[] = '<p>' . $escape($labels['HELP']) . '</p>';
        $html[] = '<div data-role="fallback">';
        $html[] = '<p data-role="invalid" hidden>' . $escape($labels['INVALID']) . '</p>';
        // HTML ignores the first literal newline after a textarea's opening tag.
        $html[] = '<textarea id="' . $escape($id) . '-raw" name="' . $escape((string) $this->name) . '" aria-label="' . $escape(Text::_('COM_EASYVEREIN_OIDC_GROUP_MAP_JSON')) . '" rows="8" class="form-control">' . "\n" . $escape($value) . '</textarea>';
        $html[] = '<button type="button" class="btn btn-secondary" data-role="retry" hidden>' . $escape($labels['TRY_BUILDER']) . '</button>';
        $html[] = '</div>';
        $html[] = '<input type="hidden" id="' . $escape($id) . '" name="' . $escape((string) $this->name) . '" value="' . $escape($value) . '" disabled>';
        $html[] = '<div data-role="builder" hidden>';
        $html[] = '<p>' . $escape($labels['SAMPLE_HINT']) . '</p>';
        $html[] = '<button type="button" class="btn btn-secondary" data-role="refresh">' . $escape($labels['REFRESH']) . '</button> ';
        $html[] = '<span data-role="status" role="status" aria-live="polite"></span>';
        $html[] = '<p data-role="group-error" role="alert" hidden>' . $escape($labels['GROUPS_ERROR']) . '</p>';
        $html[] = '<datalist id="' . $escape($containerId . '-suggestions') . '" data-role="suggestions"></datalist>';
        $html[] = '<table class="table"><thead><tr><th scope="col">' . $escape($labels['REMOTE']) . '</th><th scope="col">' . $escape($labels['JOOMLA']) . '</th><th scope="col"><span class="visually-hidden">' . $escape($labels['DELETE']) . '</span></th></tr></thead><tbody data-role="rows"></tbody></table>';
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
    const rowsEl = get('rows');
    const suggestions = get('suggestions');
    const status = get('status');
    const form = raw.form;
    let rows = [];
    let claims = [];

    // Accept old single-target mappings and normalize them to arrays on save.
    function parseMap(value) {
        let map;
        try { map = JSON.parse(value); } catch (error) { return null; }
        if (!map || typeof map !== 'object' || Array.isArray(map)) return null;
        for (const key of Object.keys(map)) {
            if (typeof map[key] === 'string' || (typeof map[key] === 'number' && Number.isSafeInteger(map[key]))) {
                map[key] = [map[key]];
            }
            if (!Array.isArray(map[key]) || !map[key].every(target =>
                typeof target === 'string' || (typeof target === 'number' && Number.isSafeInteger(target)))) return null;
        }
        return map;
    }

    function sync() {
        const map = Object.create(null);
        for (const row of rows) {
            // An incomplete row must not manage a Joomla group without a remote name.
            if (row.remote.trim() === '') continue;
            if (!Object.prototype.hasOwnProperty.call(map, row.remote)) map[row.remote] = [];
            if (row.target !== null) map[row.remote].push(row.target);
        }
        hidden.value = JSON.stringify(map);
        hidden.dispatchEvent(new Event('change', {bubbles: true}));
    }

    function matchedGroup(target) {
        if (target === null) return -1;
        const value = String(target);
        if (typeof target === 'number' || /^\d+$/.test(value)) {
            return config.groups.findIndex(group => group.id === value);
        }
        return config.groups.findIndex(group => group.title === value.trim());
    }

    function render() {
        rowsEl.replaceChildren();
        rows.forEach(function (row, index) {
            const tr = document.createElement('tr');
            const remoteCell = document.createElement('td');
            const targetCell = document.createElement('td');
            const deleteCell = document.createElement('td');
            const remote = document.createElement('input');
            remote.type = 'text';
            remote.className = 'form-control';
            remote.setAttribute('list', config.containerId + '-suggestions');
            remote.setAttribute('aria-label', config.labels.REMOTE);
            remote.value = row.remote;
            remote.addEventListener('input', function () { row.remote = remote.value; row.draft = false; sync(); });
            remoteCell.appendChild(remote);

            const select = document.createElement('select');
            select.className = 'form-select';
            select.setAttribute('aria-label', config.labels.JOOMLA);
            const placeholder = document.createElement('option');
            placeholder.value = '';
            placeholder.textContent = config.labels.SELECT;
            select.appendChild(placeholder);
            const match = matchedGroup(row.target);
            if (row.target !== null && match < 0) {
                const unknown = document.createElement('option');
                unknown.value = 'old';
                unknown.textContent = config.labels.UNKNOWN + ': ' + String(row.target);
                select.appendChild(unknown);
            }
            config.groups.forEach(function (group, i) {
                const option = document.createElement('option');
                option.value = 'g' + i;
                option.textContent = group.title + ' (' + group.id + ')';
                select.appendChild(option);
            });
            select.value = row.target === null ? '' : (match < 0 ? 'old' : 'g' + match);
            select.addEventListener('change', function () {
                if (select.value === 'old') return;
                if (select.value === '') {
                    row.target = null;
                } else {
                    const id = config.groups[Number(select.value.slice(1))].id;
                    const number = Number(id);
                    row.target = Number.isSafeInteger(number) ? number : id;
                }
                if (row.remote.trim() !== '') row.draft = false;
                sync();
            });
            targetCell.appendChild(select);
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'btn btn-secondary';
            remove.textContent = config.labels.DELETE;
            remove.addEventListener('click', function () { rows.splice(index, 1); sync(); render(); });
            deleteCell.appendChild(remove);
            tr.append(remoteCell, targetCell, deleteCell);
            rowsEl.appendChild(tr);
        });
    }

    function activate() {
        const map = parseMap(raw.value);
        if (map === null) {
            get('invalid').hidden = false;
            get('retry').hidden = false;
            return false;
        }
        rows = [];
        Object.keys(map).forEach(function (remote) {
            if (map[remote].length === 0) rows.push({remote: remote, target: null, draft: false});
            else map[remote].forEach(target => rows.push({remote: remote, target: target, draft: false}));
        });
        hidden.value = JSON.stringify(map);
        raw.disabled = true;
        hidden.disabled = false;
        get('fallback').hidden = true;
        get('builder').hidden = false;
        get('group-error').hidden = !config.groupError;
        render();
        return true;
    }

    // The paths field is independent; read its actual submitted control, not its visual widgets.
    function selectedPaths() {
        if (!form) return [];
        const controls = Array.from(form.elements).filter(el => !el.disabled &&
            (el.name === 'groups_claim_paths' || /\[groups_claim_paths\]$/.test(el.name || '')));
        const control = controls.find(el => el.type === 'hidden') || controls[0];
        return control ? String(control.value).split(/[\r\n,]+/).map(path => path.trim()).filter(Boolean) : [];
    }

    function updateSuggestions() {
        const paths = selectedPaths();
        const values = new Set();
        paths.forEach(function (base) {
            const entries = Object.create(null);
            claims.forEach(function (item) {
                if (!item || typeof item.path !== 'string' || typeof item.value !== 'string') return;
                const value = item.value.trim();
                if (item.path === base) { if (value) values.add(value); return; }
                if (!item.path.startsWith(base + '.')) return;
                const suffix = item.path.slice(base.length + 1);
                if (/^\d+$/.test(suffix)) { if (value) values.add(value); return; }
                const match = /^(\d+)\.(name|title)$/.exec(suffix);
                if (match) {
                    if (!entries[match[1]]) entries[match[1]] = Object.create(null);
                    entries[match[1]][match[2]] = value;
                }
            });
            Object.keys(entries).forEach(function (index) {
                const entry = entries[index];
                const value = Object.prototype.hasOwnProperty.call(entry, 'name') ? entry.name : entry.title;
                if (value) values.add(value);
            });
        });
        suggestions.replaceChildren();
        Array.from(values).sort().forEach(function (value) {
            const option = document.createElement('option');
            option.value = value;
            suggestions.appendChild(option);
        });
    }

    async function loadClaims() {
        get('refresh').disabled = true;
        status.textContent = config.labels.LOADING;
        try {
            const response = await fetch(config.claimsUrl, {credentials: 'same-origin', cache: 'no-store', headers: {'Accept': 'application/json'}});
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const data = await response.json();
            if (!data.ok || !Array.isArray(data.claims)) throw new Error(data.message || config.labels.ERROR);
            claims = data.claims;
            updateSuggestions();
            status.textContent = claims.length ? config.labels.LOADED : config.labels.NO_CLAIMS;
        } catch (error) {
            claims = [];
            updateSuggestions();
            status.textContent = config.labels.ERROR + ': ' + error.message;
        } finally {
            get('refresh').disabled = false;
        }
    }

    get('retry').addEventListener('click', function () { if (activate()) loadClaims(); });
    get('add').addEventListener('click', function () {
        rows.push({remote: '', target: null, draft: true});
        render();
        rowsEl.lastElementChild.querySelector('input').focus();
    });
    get('refresh').addEventListener('click', loadClaims);
    if (form) {
        form.addEventListener('input', updateSuggestions);
        form.addEventListener('change', updateSuggestions);
        form.addEventListener('reset', function () {
            setTimeout(function () {
                if (activate()) updateSuggestions();
            }, 0);
        });
    }
    if (activate()) loadClaims();
})(__CONFIG__);
</script>
JS;
        $html[] = str_replace('__CONFIG__', $json, $script);

        return implode("\n", $html);
    }
}