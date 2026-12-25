<?php

/*
 * @copyright (C) 2026 Robert Banniza
 * @license GNU General Public License version 3 or later; see LICENSE.txt
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Ilarp\Component\EasyvereinOidc\Administrator\Field;

use Joomla\CMS\Form\Field\TextField;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;

\defined('_JEXEC') or die;

final class ClaimmappingbuilderField extends TextField
{
    protected $type = 'Claimmappingbuilder';

    protected function getInput(): string
    {
        $value = is_string($this->value) && trim($this->value) !== ''
            ? trim($this->value)
            : '{"username":"username|preferred_username|sub","name":"name|given_name family_name|myself.name","nickname":"","email":"email|myself.primary_email","external_id":"","avatar":"picture|profile.picture|myself.profile_picture"}';

        $token = Session::getFormToken();
        $authorizeUrl = Route::_('index.php?option=com_easyverein_oidc&task=mapping.authorize&' . $token . '=1', false);
        $claimsUrl = Route::_('index.php?option=com_easyverein_oidc&task=mapping.cachedclaims&format=json&' . $token . '=1', false);

        $joomlaFields = [
            'username' => Text::_('COM_EASYVEREIN_OIDC_FIELD_USERNAME'),
            'name' => Text::_('COM_EASYVEREIN_OIDC_FIELD_NAME'),
            'nickname' => Text::_('COM_EASYVEREIN_OIDC_FIELD_NICKNAME'),
            'email' => Text::_('COM_EASYVEREIN_OIDC_FIELD_EMAIL'),
            'external_id' => Text::_('COM_EASYVEREIN_OIDC_FIELD_EXTERNAL_ID'),
            'avatar' => Text::_('COM_EASYVEREIN_OIDC_FIELD_AVATAR'),
        ];
        if (PluginHelper::isEnabled('user', 'profile')) {
            foreach (['address1', 'address2', 'city', 'region', 'country', 'postal_code', 'phone', 'website', 'favoritebook', 'aboutme', 'dob'] as $profileField) {
                $joomlaFields['profile.' . $profileField] = Text::_('COM_EASYVEREIN_OIDC_PROFILE_' . strtoupper($profileField));
            }
        }
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select([$db->quoteName('id'), $db->quoteName('title'), $db->quoteName('type')])
            ->from($db->quoteName('#__fields'))
            ->where($db->quoteName('context') . ' = ' . $db->quote('com_users.user'))
            ->where($db->quoteName('state') . ' = 1')
            ->where($db->quoteName('only_use_in_subform') . ' = 0')
            ->order($db->quoteName('title') . ' ASC');
        foreach ($db->setQuery($query)->loadAssocList() as $field) {
            if (in_array($field['type'], ['text', 'textarea', 'url', 'integer', 'list', 'radio', 'calendar'], true)) {
                $joomlaFields['fields.' . (int) $field['id']] = Text::_('COM_EASYVEREIN_OIDC_CUSTOM_FIELD') . ': ' . $field['title'] . ' (' . $field['type'] . ')';
            }
        }

        $containerId = 'claimmap-builder-' . preg_replace('/[^a-zA-Z0-9_\-]/', '-', (string) $this->id);
        $fieldInputName = htmlspecialchars((string) $this->name, ENT_QUOTES, 'UTF-8');
        $fieldInputId = htmlspecialchars((string) $this->id, ENT_QUOTES, 'UTF-8');

        $jsonFields = json_encode($joomlaFields, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
        if (!is_string($jsonFields)) {
            $jsonFields = '{}';
        }

        $html = [];
        $html[] = '<div id="' . htmlspecialchars($containerId, ENT_QUOTES, 'UTF-8') . '" class="easyverein-claimmap-builder">';
        $html[] = '<p><strong>' . Text::_('COM_EASYVEREIN_OIDC_MAPPING_HELP_TITLE') . '</strong><br>' . Text::_('COM_EASYVEREIN_OIDC_MAPPING_HELP_TEXT') . '</p>';
        $html[] = '<p>' . Text::_('COM_EASYVEREIN_OIDC_MAPPING_SAVED_SETTINGS') . '</p>';
        $html[] = '<p>' . Text::_('COM_EASYVEREIN_OIDC_MAPPING_ID_WARNING') . '</p>';
        $html[] = '<p>' . Text::_('COM_EASYVEREIN_OIDC_PROFILE_MAPPING_HINT') . '</p>';

        $html[] = '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:12px;">';
        $html[] = '<a class="btn btn-primary" href="' . htmlspecialchars($authorizeUrl, ENT_QUOTES, 'UTF-8') . '">' . Text::_('COM_EASYVEREIN_OIDC_TEST_AUTH_BUTTON') . '</a>';
        $html[] = '<button type="button" class="btn btn-secondary" id="' . $fieldInputId . '-refreshclaims">' . Text::_('COM_EASYVEREIN_OIDC_LOAD_CACHED_CLAIMS') . '</button>';
        $html[] = '<span id="' . $fieldInputId . '-status' . '" style="font-size:0.95em;color:#555;"></span>';
        $html[] = '</div>';

        $html[] = '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px;align-items:start;">';
        $html[] = '<div>';
        $html[] = '<strong>' . Text::_('COM_EASYVEREIN_OIDC_AVAILABLE_CLAIMS') . '</strong>';
        $html[] = '<select id="' . $fieldInputId . '-claims" size="12" style="width:100%;margin-top:6px;"></select>';
        $html[] = '<small>' . Text::_('COM_EASYVEREIN_OIDC_AVAILABLE_CLAIMS_HINT') . '</small>';
        $html[] = '</div>';

        $html[] = '<div>';
        $html[] = '<strong>' . Text::_('COM_EASYVEREIN_OIDC_JOOMLA_TARGETS') . '</strong>';
        $html[] = '<select id="' . $fieldInputId . '-targets" size="8" style="width:100%;margin-top:6px;"></select>';
        $html[] = '<div style="display:flex;gap:8px;margin-top:8px;flex-wrap:wrap;">';
        $html[] = '<button type="button" class="btn" id="' . $fieldInputId . '-setformula">' . Text::_('COM_EASYVEREIN_OIDC_SET_FORMULA') . '</button>';
        $html[] = '<button type="button" class="btn" id="' . $fieldInputId . '-appendalt">' . Text::_('COM_EASYVEREIN_OIDC_APPEND_ALTERNATIVE') . '</button>';
        $html[] = '<button type="button" class="btn" id="' . $fieldInputId . '-appendconcat">' . Text::_('COM_EASYVEREIN_OIDC_APPEND_CONCAT') . '</button>';
        $html[] = '</div>';
        $html[] = '</div>';
        $html[] = '</div>';

        $html[] = '<hr>';
        $html[] = '<table class="table" style="max-width:100%;">';
        $html[] = '<thead><tr><th>' . Text::_('COM_EASYVEREIN_OIDC_TARGET_FIELD') . '</th><th>' . Text::_('COM_EASYVEREIN_OIDC_FORMULA') . '</th></tr></thead>';
        $html[] = '<tbody id="' . $fieldInputId . '-rows"></tbody>';
        $html[] = '</table>';

        $html[] = '<input type="hidden" id="' . $fieldInputId . '" name="' . $fieldInputName . '" value="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '">';
        $html[] = '</div>';

        $html[] = '<script>';
        $html[] = '(function(){';
        $html[] = 'const container=document.getElementById(' . json_encode($containerId) . '); if(!container){return;}';
        $html[] = 'const fields=' . $jsonFields . ';';
        $html[] = 'const claimsUrl=' . json_encode($claimsUrl) . ';';
        $html[] = 'const hidden=document.getElementById(' . json_encode((string) $this->id) . ');';
        $html[] = 'const rowsEl=document.getElementById(' . json_encode((string) $this->id . '-rows') . ');';
        $html[] = 'const claimsEl=document.getElementById(' . json_encode((string) $this->id . '-claims') . ');';
        $html[] = 'const targetsEl=document.getElementById(' . json_encode((string) $this->id . '-targets') . ');';
        $html[] = 'const statusEl=document.getElementById(' . json_encode((string) $this->id . '-status') . ');';
        $html[] = 'const refreshBtn=document.getElementById(' . json_encode((string) $this->id . '-refreshclaims') . ');';
        $html[] = 'const setFormulaBtn=document.getElementById(' . json_encode((string) $this->id . '-setformula') . ');';
        $html[] = 'const appendAltBtn=document.getElementById(' . json_encode((string) $this->id . '-appendalt') . ');';
        $html[] = 'const appendConcatBtn=document.getElementById(' . json_encode((string) $this->id . '-appendconcat') . ');';

        $html[] = 'let mapping={};';
        $html[] = 'try{mapping=JSON.parse(hidden.value||"{}");}catch(e){mapping={};}';
        $html[] = 'if(typeof mapping!=="object"||mapping===null){mapping={};}';

        $html[] = 'Object.keys(fields).forEach(function(key){const opt=document.createElement("option");opt.value=key;opt.textContent=fields[key]+" ("+key+")";targetsEl.appendChild(opt);});';

        $html[] = 'function renderRows(){rowsEl.innerHTML="";Object.keys(fields).forEach(function(key){const tr=document.createElement("tr");const td1=document.createElement("td");td1.textContent=fields[key]+" ("+key+")";const td2=document.createElement("td");const input=document.createElement("input");input.type="text";input.style.width="100%";input.dataset.fieldKey=key;input.value=(mapping[key]||"");input.placeholder="claim.path|alternative.path";input.addEventListener("input",function(){mapping[key]=input.value;syncHidden();});td2.appendChild(input);tr.appendChild(td1);tr.appendChild(td2);rowsEl.appendChild(tr);});}';

        $html[] = 'function syncHidden(){hidden.value=JSON.stringify(mapping);}';
        $html[] = 'renderRows();';

        $html[] = 'function selectedClaim(){return claimsEl && claimsEl.value ? claimsEl.value : "";}';
        $html[] = 'function selectedTarget(){return targetsEl && targetsEl.value ? targetsEl.value : "";}';

        $html[] = 'setFormulaBtn.addEventListener("click",function(){const claim=selectedClaim();const target=selectedTarget();if(!claim||!target){return;}mapping[target]=claim;syncHidden();renderRows();statusEl.textContent=' . json_encode(Text::_('COM_EASYVEREIN_OIDC_STATUS_MAPPING_SET')) . ';});';
        $html[] = 'appendAltBtn.addEventListener("click",function(){const claim=selectedClaim();const target=selectedTarget();if(!claim||!target){return;}const current=(mapping[target]||"").trim();if(current===""){mapping[target]=claim;}else if(!current.split("|").map(s=>s.trim()).includes(claim)){mapping[target]=current+"|"+claim;}syncHidden();renderRows();statusEl.textContent=' . json_encode(Text::_('COM_EASYVEREIN_OIDC_STATUS_ALTERNATIVE_ADDED')) . ';});';
        $html[] = 'appendConcatBtn.addEventListener("click",function(){const claim=selectedClaim();const target=selectedTarget();if(!claim||!target){return;}const current=(mapping[target]||"").trim();mapping[target]=current?current+" & "+claim:claim;syncHidden();renderRows();statusEl.textContent=' . json_encode(Text::_('COM_EASYVEREIN_OIDC_STATUS_MAPPING_SET')) . ';});';

        $html[] = 'function loadClaims(){statusEl.textContent=' . json_encode(Text::_('COM_EASYVEREIN_OIDC_STATUS_LOADING')) . ';fetch(claimsUrl,{method:"GET",credentials:"same-origin",headers:{"Accept":"application/json"}}).then(r=>r.json()).then(data=>{if(!data.ok){throw new Error(data.message||"Claim-Abruf fehlgeschlagen");}claimsEl.innerHTML="";(data.claims||[]).forEach(function(item){const opt=document.createElement("option");opt.value=item.path;opt.textContent=item.path+(item.value?" = "+String(item.value).slice(0,120):"");claimsEl.appendChild(opt);});if((data.sampleCount||0)===0){statusEl.textContent="Keine Claims geladen. Bitte zuerst bei EasyVerein anmelden.";return;}statusEl.textContent=' . json_encode(Text::_('COM_EASYVEREIN_OIDC_STATUS_LOADED')) . ' + " (" + (data.sampleCount||0) + ")";}).catch(err=>{statusEl.textContent=' . json_encode(Text::_('COM_EASYVEREIN_OIDC_STATUS_ERROR')) . ' + ": " + err.message;});}';
        $html[] = 'if(refreshBtn){refreshBtn.addEventListener("click",loadClaims);}';
        $html[] = 'loadClaims();';

        $html[] = 'const adminForm=document.getElementById("adminForm");if(adminForm){adminForm.addEventListener("submit",syncHidden);}';
        $html[] = '})();';
        $html[] = '</script>';

        return implode("\n", $html);
    }
}
