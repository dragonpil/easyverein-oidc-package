<?php

/*
 * @copyright (C) 2026 Robert Banniza
 * @license GNU General Public License version 3 or later; see LICENSE.txt
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Ilarp\Component\EasyvereinOidc\Site\Service;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Filter\InputFilter;
use Joomla\CMS\Form\Filter\SafehtmlFilter;
use Joomla\CMS\Form\Filter\TelFilter;
use Joomla\CMS\Form\Rule\UrlRule;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\User\User;
use Joomla\Registry\Registry;

/** Synchronize only explicitly mapped, non-empty profile and custom field values. */
final class ProfileFieldSync
{
    private const PROFILE_FIELDS = [
        'address1', 'address2', 'city', 'region', 'country', 'postal_code',
        'phone', 'website', 'favoritebook', 'aboutme', 'dob',
    ];

    /**
     * Call after the user has been saved. The resolver is called as
     * $resolve($expression, $claims), and should return a scalar or null.
     *
     * The profile plugin and com_fields perform separate saves: this operation
     * is not atomic with the preceding user save or across individual fields.
     * Invalid custom field definitions and save/authorization failures throw.
     */
    public function sync(User $user, array $mapping, array $claims, callable $resolve): void
    {
        if ((int) $user->id <= 0) {
            throw new \InvalidArgumentException('Profile fields require a saved user.');
        }

        $values = self::resolveMappings($mapping, $claims, $resolve);
        $profile = [];
        $custom = [];
        $filter = InputFilter::getInstance();

        foreach ($values as $target => $value) {
            if (str_starts_with($target, 'profile.')) {
                $value = trim((string) $filter->clean($value, 'STRING'));
                if ($value === '') {
                    continue;
                }
                $name = substr($target, 8);
                if ($name === 'website' && !self::isSafeWebsite($value)) {
                    continue;
                }
                if ($name === 'dob' && !self::isValidBirthDate($value)) {
                    continue;
                }
                $profile[$name] = $value;
            } else {
                $custom[(int) substr($target, 7)] = $value;
            }
        }

        if ($profile !== [] && !PluginHelper::isEnabled('user', 'profile')) {
            throw new ProfileSyncException('plugin', 'The Joomla user profile plugin must be enabled to synchronize profile fields.');
        }

        $model = null;
        if ($custom !== []) {
            $model = Factory::getApplication()->bootComponent('com_fields')
                ->getMVCFactory()->createModel('Field', 'Administrator', ['ignore_request' => true]);
            if (!$model) {
                throw new ProfileSyncException('fields', 'Unable to create the Joomla custom field model.');
            }

            // Validate every definition before making any changes. setFieldValue
            // itself checks the current application's identity, not $user.
            foreach ($custom as $id => $value) {
                $field = $model->getItem($id);
                if (!self::isSupportedField($field, $id)) {
                    throw new ProfileSyncException('field_definition', 'Unsupported or unpublished Joomla user custom field: ' . $id);
                }
                $normalized = self::customValue($field, $value, $filter);
                if ($normalized === null) {
                    unset($custom[$id]);
                } else {
                    $custom[$id] = $normalized;
                }
            }
        }

        if ($profile !== []) {
            // User::save dispatches both profile plugin events; the plugin encodes
            // values as JSON and replaces only the keys supplied in profile.
            $properties = get_object_vars($user);
            $hadProfile = array_key_exists('profile', $properties);
            $oldProfile = $properties['profile'] ?? null;
            try {
                $user->profile = $profile;
                if (!$user->save()) {
                    throw new ProfileSyncException('profile_save', 'Unable to save Joomla profile fields: ' . (string) $user->getError());
                }
            } finally {
                if ($hadProfile) {
                    $user->profile = $oldProfile;
                } else {
                    unset($user->profile);
                }
            }
        }

        foreach ($custom as $id => $value) {
            if (!$model->setFieldValue($id, (string) $user->id, $value)) {
                throw new ProfileSyncException('field_save', 'Unable to save Joomla custom field ' . $id . ' (possibly not authorized).');
            }
        }
    }

    /** Resolve only exact, whitelisted targets; preserve "0" and skip empty values. */
    public static function resolveMappings(array $mapping, array $claims, callable $resolve): array
    {
        $result = [];
        foreach ($mapping as $target => $expression) {
            if (!is_string($target) || !is_string($expression) || trim($expression) === '') {
                continue;
            }
            $isProfile = str_starts_with($target, 'profile.')
                && in_array(substr($target, 8), self::PROFILE_FIELDS, true);
            // Canonical positive decimal IDs avoid overflow and aliases such as 01.
            $isField = preg_match('/\Afields\.([1-9][0-9]*)\z/D', $target, $matches) === 1
                && (string) (int) $matches[1] === $matches[1];
            if (!$isProfile && !$isField) {
                continue;
            }

            $value = $resolve(trim($expression), $claims);
            if (!is_string($value) && !is_int($value) && !is_float($value)) {
                continue;
            }
            $value = trim((string) $value);
            if ($value !== '') {
                $result[$target] = $value;
            }
        }
        return $result;
    }

    /** Supported types are deliberately restricted to core scalar fields. */
    public static function isSupportedField($field, int $id): bool
    {
        return is_object($field)
            && (int) ($field->id ?? 0) === $id
            && ($field->context ?? null) === 'com_users.user'
            && (int) ($field->state ?? 0) === 1
            && in_array($field->type ?? null, ['text', 'textarea', 'url', 'integer', 'list', 'radio', 'calendar'], true)
            && empty($field->only_use_in_subform);
    }

    /** Validate against the same effective plugin/field parameters used by FieldsPlugin. */
    private static function customValue(object $field, string $value, InputFilter $filter): ?string
    {
        $plugin = PluginHelper::getPlugin('fields', $field->type);
        if (!$plugin || !is_object($plugin)) {
            return null;
        }
        $fieldParams = $field->fieldparams ?? [];
        if (!is_array($fieldParams) && !$fieldParams instanceof Registry) {
            return null;
        }
        try {
            $params = new Registry($plugin->params ?? '');
            $params->merge($fieldParams instanceof Registry ? $fieldParams : new Registry($fieldParams));
        } catch (\Throwable $e) {
            return null;
        }

        // Never execute a callable provided by a field definition. Respect only
        // Joomla's known text filters, then apply our existing plain-text policy.
        $original = $value;
        $configuredFilter = $params->get('filter', '');
        if (!is_string($configuredFilter) && !is_int($configuredFilter)) {
            return null;
        }
        $configuredFilter = (string) $configuredFilter;
        if ($configuredFilter === '\\Joomla\\CMS\\Component\\ComponentHelper::filterText') {
            $value = (string) ComponentHelper::filterText($value);
        } elseif (in_array(strtolower($configuredFilter), ['alnum', 'integer', 'float'], true)) {
            $value = (string) $filter->clean($value, strtoupper($configuredFilter));
            // Numeric filters can coerce malformed input into a valid zero.
            if (in_array(strtolower($configuredFilter), ['integer', 'float'], true) && $value !== $original) {
                return null;
            }
        } elseif (strtolower($configuredFilter) === 'tel' || strtolower($configuredFilter) === 'safehtml') {
            $formFilter = strtolower($configuredFilter) === 'tel' ? new TelFilter() : new SafehtmlFilter();
            $value = (string) $formFilter->filter(new \SimpleXMLElement('<field/>'), $value);
        } elseif (!in_array(strtolower($configuredFilter), ['', '0', 'raw'], true)) {
            return null;
        }
        $clean = trim((string) $filter->clean($value, 'STRING'));
        if ($clean === '') {
            return null;
        }

        if (in_array($field->type, ['text', 'textarea'], true)) {
            return $clean;
        }
        // For constrained fields, do not turn a different input into a valid option.
        if ($clean !== $original) {
            return null;
        }

        if ($field->type === 'calendar') {
            return self::customCalendarValue($clean) ?? null;
        }

        if ($field->type === 'url') {
            $schemes = $params->get('schemes', []);
            if (is_string($schemes)) {
                $schemes = explode(',', $schemes);
            }
            if (!is_array($schemes) || !self::isSafeWebsite($clean)) {
                return null;
            }
            $scheme = strtolower((string) parse_url($clean, PHP_URL_SCHEME));
            if ($schemes !== [] && !in_array($scheme, $schemes, true)) {
                return null;
            }
            try {
                $element = new \SimpleXMLElement('<field name="url" schemes="http,https"/>');
                return (new UrlRule())->test($element, $clean) === true ? $clean : null;
            } catch (\Throwable $e) {
                return null;
            }
        }

        if ($field->type === 'list' || $field->type === 'integer') {
            // An empty override inherits the plugin setting via Registry::merge.
            if (!in_array($params->get('multiple', 0), [0, '0', false], true)) {
                return null;
            }
        }
        if ($field->type === 'list' || $field->type === 'radio') {
            $options = $params->get('options', []);
            if (!is_array($options) && !is_object($options)) {
                return null;
            }
            foreach ($options as $option) {
                $option = (array) $option;
                if (isset($option['value']) && (is_string($option['value']) || is_int($option['value']))
                    && (string) $option['value'] === $clean) {
                    return $clean;
                }
            }
            return null;
        }

        // IntegerField renders a bounded arithmetic progression, not free input.
        // A conservative bound avoids overflow when computing the difference.
        $numbers = [$clean, $params->get('first'), $params->get('last'), $params->get('step')];
        foreach ($numbers as $number) {
            if ((!is_string($number) && !is_int($number))
                || !preg_match('/\A(?:0|-?[1-9][0-9]*)\z/D', (string) $number)
                || strlen((string) $number) > 11 || abs((float) $number) > 1000000000) {
                return null;
            }
        }
        [$number, $first, $last, $step] = array_map('intval', $numbers);
        if ($step === 0 || ($first < $last && $step < 0) || ($first > $last && $step > 0)
            || $number < min($first, $last) || $number > max($first, $last)
            || ($number - $first) % $step !== 0) {
            return null;
        }
        return $clean;
    }

    /** Validate calendar values against Joomla's date format semantics without allowing arbitrary strings. */
    private static function customCalendarValue(string $value): ?string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        $patterns = [
            'Y-m-d',
            'Y-m-d H:i:s',
            'Y-m-d H:i',
            'Y-m-d\TH:i:s',
            'Y-m-d\TH:i:sP',
            'Y-m-d\TH:i:s.uP',
            'Y-m-d\TH:i:s.u',
        ];

        foreach ($patterns as $format) {
            $date = \DateTimeImmutable::createFromFormat('!' . $format, $trimmed);
            $isValid = $date !== false && $date->format($format) === $trimmed;
            if ($isValid) {
                return $trimmed;
            }
        }

        try {
            $date = new \DateTimeImmutable($trimmed);
            return $date->format('Y-m-d') === $trimmed || $date->format('Y-m-d H:i:s') === $trimmed || $date->format('Y-m-d H:i') === $trimmed ? $trimmed : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function isSafeWebsite(string $value): bool
    {
        if (filter_var($value, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $parts = parse_url($value);
        return is_array($parts) && isset($parts['host'], $parts['scheme'])
            && in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            && !isset($parts['user']) && !isset($parts['pass']);
    }

    private static function isValidBirthDate(string $value): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));
        return $date !== false && $date->format('Y-m-d') === $value
            && $date <= new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
    }
}