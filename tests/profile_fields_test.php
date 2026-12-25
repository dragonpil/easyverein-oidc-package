<?php

declare(strict_types=1);

// Standalone tests: these small stubs do not emulate Joomla's database or ACL.
namespace Joomla\CMS\Filter {
    final class InputFilter
    {
        public static function getInstance(): self { return new self(); }
        public function clean($value, $type)
        {
            if ($type === 'INTEGER') { return (int) $value; }
            if ($type === 'ALNUM') { return preg_replace('/[^a-z0-9]/i', '', $value); }
            return strip_tags($value);
        }
    }
}

// Models Registry's non-recursive merge: null and empty-string overrides inherit.
namespace Joomla\Registry {
    final class Registry
    {
        private array $data;
        public function __construct($data = null)
        {
            if (is_string($data)) { $data = $data === '' ? [] : json_decode($data, true, 512, JSON_THROW_ON_ERROR); }
            $this->data = (array) $data;
        }
        public function get($key, $default = null)
        {
            $value = $this->data[$key] ?? null;
            return $value === null || $value === '' ? $default : $value;
        }
        public function merge(Registry $other): void
        {
            foreach ($other->data as $key => $value) {
                if ($value !== null && $value !== '') { $this->data[$key] = $value; }
            }
        }
    }
}

namespace Joomla\CMS\Component {
    final class ComponentHelper
    {
        public static function filterText($value) { return strip_tags($value); }
    }
}

namespace Joomla\CMS\Form\Filter {
    final class TelFilter
    {
        public function filter(\SimpleXMLElement $element, $value) { return '.' . preg_replace('/\D/', '', $value); }
    }
    final class SafehtmlFilter
    {
        public function filter(\SimpleXMLElement $element, $value) { return strip_tags($value, '<b>'); }
    }
}

namespace Joomla\CMS\Form\Rule {
    // Not a replacement for the real Joomla rule; used only to exercise the call.
    final class UrlRule
    {
        public function test(\SimpleXMLElement $element, $value): bool
        {
            return !str_contains($value, 'blocked-by-rule') && parse_url($value, PHP_URL_PORT) !== 0;
        }
    }
}

namespace Joomla\CMS\Plugin {
    final class PluginHelper
    {
        public static bool $enabled = true;
        public static array $fieldPlugins = [];
        public static function isEnabled($type, $name): bool { return self::$enabled; }
        public static function getPlugin($type, $name) { return self::$fieldPlugins[$name] ?? false; }
    }
}

namespace Joomla\CMS\User {
    #[\AllowDynamicProperties]
    class User
    {
        public int $id = 17;
        public bool $saveResult = true;
        public array $savedProfiles = [];
        public function save(): bool
        {
            $this->savedProfiles[] = $this->profile ?? null;
            return $this->saveResult;
        }
        public function getError(): string { return 'stub save failed'; }
    }
}

namespace Joomla\CMS {
    final class Factory
    {
        public static $application;
        public static function getApplication() { return self::$application; }
    }
}

namespace {
    use Ilarp\Component\EasyvereinOidc\Site\Service\ProfileFieldSync;
    use Joomla\CMS\Factory;
    use Joomla\CMS\Plugin\PluginHelper;
    use Joomla\CMS\User\User;
    use Joomla\Registry\Registry;

    define('_JEXEC', 1);
    require __DIR__ . '/../com_easyverein_oidc/site/src/Service/ProfileSyncException.php';
    require __DIR__ . '/../com_easyverein_oidc/site/src/Service/ProfileFieldSync.php';

    function checkProfileFields(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    function expectProfileFailure(callable $callback, string $message, ?string $reason = null): void
    {
        try {
            $callback();
        } catch (\RuntimeException | \InvalidArgumentException $exception) {
            if ($reason !== null) {
                checkProfileFields($exception instanceof \Ilarp\Component\EasyvereinOidc\Site\Service\ProfileSyncException && $exception->reason === $reason, 'correct safe failure category');
            }
            return;
        }
        throw new \RuntimeException($message);
    }

    final class FieldModelStub
    {
        public array $fields = [];
        public array $writes = [];
        public bool $authorized = true;
        public function getItem($id) { return $this->fields[$id] ?? false; }
        public function setFieldValue($id, $userId, $value): bool
        {
            if (!$this->authorized) {
                return false;
            }
            $this->writes[] = [$id, $userId, $value];
            return true;
        }
    }

    final class FactoryStub
    {
        public function __construct(public FieldModelStub $model) {}
        public function bootComponent($name): self { return $this; }
        public function getMVCFactory(): self { return $this; }
        public function createModel($name, $client, $options) { return $this->model; }
    }

    $claims = ['city' => ' Berlin ', 'zero' => '0', 'empty' => '   ', 'nested' => ['x'], 'html' => '<b>Hi</b>'];
    $resolver = static fn(string $expression, array $data) => $data[$expression] ?? null;
    $mapping = [
        'profile.city' => 'city', 'profile.phone' => 'zero', 'profile.region' => 'empty',
        'profile.address1' => 'missing', 'profile.address2' => 'nested',
        'profile.tos' => 'zero', 'profile.groups' => 'city', 'groups' => 'city',
        'fields.1' => 'html', 'fields.0' => 'city', 'fields.01' => 'city',
        'fields.-1' => 'city', 'fields.1.extra' => 'city',
        'fields.999999999999999999999999999999999' => 'city',
        'fields.2' => '', 'fields.3' => ['city'],
    ];
    $values = ProfileFieldSync::resolveMappings($mapping, $claims, $resolver);
    checkProfileFields($values === ['profile.city' => 'Berlin', 'profile.phone' => '0', 'fields.1' => '<b>Hi</b>'], 'exact targets, empty/array claims, zero and ID validation');

    $valid = (object) ['id' => 1, 'context' => 'com_users.user', 'state' => 1, 'type' => 'text'];
    checkProfileFields(ProfileFieldSync::isSupportedField($valid, 1), 'text field supported');
    foreach ([
        ['context', 'com_users.profile'], ['state', 0], ['state', -2],
        ['type', 'sql'], ['type', 'user'], ['type', 'usergrouplist'], ['type', 'media'],
        ['type', 'subform'], ['type', 'email'], ['id', 2], ['only_use_in_subform', 1],
    ] as [$property, $badValue]) {
        $invalid = clone $valid;
        $invalid->$property = $badValue;
        checkProfileFields(!ProfileFieldSync::isSupportedField($invalid, 1), 'invalid field definition: ' . $property);
    }
    checkProfileFields(!ProfileFieldSync::isSupportedField(false, 1), 'missing field rejected');
    $textarea = clone $valid;
    $textarea->type = 'textarea';
    checkProfileFields(ProfileFieldSync::isSupportedField($textarea, 1), 'textarea field supported');
    $calendar = clone $valid;
    $calendar->type = 'calendar';
    checkProfileFields(ProfileFieldSync::isSupportedField($calendar, 1), 'calendar field supported');
    $model = new FieldModelStub();
    $model->fields[1] = $valid;
    foreach (['text', 'textarea', 'url', 'integer', 'list', 'radio', 'calendar'] as $type) {
        PluginHelper::$fieldPlugins[$type] = (object) ['params' => '{}'];
    }
    Factory::$application = new FactoryStub($model);
    $service = new ProfileFieldSync();
    $user = new User();
    $user->profile = ['tos' => 'preserve'];
    $service->sync($user, $mapping, $claims, $resolver);
    checkProfileFields($user->savedProfiles === [['city' => 'Berlin', 'phone' => '0']], 'only mapped profile keys reach user save');
    checkProfileFields($user->profile === ['tos' => 'preserve'], 'in-memory profile restored');
    checkProfileFields($model->writes === [[1, '17', 'Hi']], 'custom field saved as filtered scalar for correct user');

    // FieldModel::getItem returns fieldparams as an array; field helper callers
    // may also have a Registry. Repeatable options are keyed by subform row.
    $model->fields[2] = (object) ['id' => 2, 'context' => 'com_users.user', 'state' => 1, 'type' => 'list',
        'fieldparams' => ['multiple' => '0', 'options' => [
            'options0' => ['name' => 'Administrator (label only)', 'value' => 'member'],
            'options1' => ['name' => 'Zero', 'value' => '0'],
        ]]];
    $model->fields[3] = (object) ['id' => 3, 'context' => 'com_users.user', 'state' => 1, 'type' => 'radio',
        'fieldparams' => new Registry(['options' => ['options0' => (object) ['name' => 'Visible', 'value' => 'private']]])];
    $model->fields[4] = (object) ['id' => 4, 'context' => 'com_users.user', 'state' => 1, 'type' => 'integer',
        'fieldparams' => ['multiple' => '0', 'first' => '-2', 'last' => '4', 'step' => '2']];
    $model->fields[5] = (object) ['id' => 5, 'context' => 'com_users.user', 'state' => 1, 'type' => 'url',
        'fieldparams' => ['schemes' => ['https']]];
    $model->writes = [];
    $service->sync($user, ['fields.2' => 'a', 'fields.3' => 'b', 'fields.4' => 'c', 'fields.5' => 'd'],
        ['a' => '0', 'b' => 'private', 'c' => '0', 'd' => 'https://example.test/x'], $resolver);
    checkProfileFields($model->writes === [[2, '17', '0'], [3, '17', 'private'], [4, '17', '0'], [5, '17', 'https://example.test/x']], 'valid stored option values, zero, integer progression and configured URL');

    foreach ([
        [2, 'Administrator (label only)'], [2, 'admin'], [2, '<b>member</b>'], [2, ''],
        [3, 'Visible'], [3, 'other'], [4, '1'], [4, '6'], [4, '1e0'], [4, '00'],
        [4, '9999999999999999999999999999'], [5, 'http://example.test/'],
        [5, 'javascript:alert(1)'], [5, 'https://user:pass@example.test/'], [5, '/relative'],
        [5, 'https://example.test/blocked-by-rule'], [5, 'https://example.test:0/'],
    ] as [$id, $bad]) {
        $before = $model->writes;
        $service->sync($user, ['fields.' . $id => 'v'], ['v' => $bad], $resolver);
        checkProfileFields($model->writes === $before, 'invalid value must not write: ' . $id . ' ' . $bad);
    }

    // Global plugin settings are inherited, including a globally multiple list.
    PluginHelper::$fieldPlugins['list']->params = json_encode(['multiple' => '1', 'options' => [['name' => 'Global', 'value' => 'global']]]);
    $model->fields[2]->fieldparams = ['multiple' => '', 'options' => [['name' => 'Local', 'value' => 'local']]];
    $before = $model->writes;
    $service->sync($user, ['fields.2' => 'v'], ['v' => 'local'], $resolver);
    checkProfileFields($model->writes === $before, 'inherited multiple list must not be overwritten');
    $model->fields[2]->fieldparams = ['multiple' => '0', 'options' => ''];
    $service->sync($user, ['fields.2' => 'v'], ['v' => 'global'], $resolver);
    checkProfileFields(end($model->writes) === [2, '17', 'global'], 'empty options override inherits plugin options');
    $model->fields[2]->fieldparams = ['multiple' => '0', 'options' => []];
    $before = $model->writes;
    $service->sync($user, ['fields.2' => 'v'], ['v' => 'global'], $resolver);
    checkProfileFields($model->writes === $before, 'empty options array overrides global options');

    PluginHelper::$fieldPlugins['integer']->params = json_encode(['multiple' => 1, 'first' => 10, 'last' => 2, 'step' => -2]);
    $model->fields[4]->fieldparams = ['multiple' => '0', 'first' => '', 'last' => '', 'step' => ''];
    $service->sync($user, ['fields.4' => 'v'], ['v' => '6'], $resolver);
    checkProfileFields(end($model->writes) === [4, '17', '6'], 'descending integer progression and inherited bounds');
    foreach ([['step' => '0'], ['step' => '2'], ['first' => 'broken'], ['multiple' => '1']] as $override) {
        $model->fields[4]->fieldparams = $override + ['multiple' => '0'];
        $before = $model->writes;
        $service->sync($user, ['fields.4' => 'v'], ['v' => '6'], $resolver);
        checkProfileFields($model->writes === $before, 'invalid or multiple integer definition skips writes');
    }
    $model->fields[5]->fieldparams = ['schemes' => ['http']];
    $before = $model->writes;
    $service->sync($user, ['fields.5' => 'v'], ['v' => 'https://example.test'], $resolver);
    checkProfileFields($model->writes === $before, 'URL respects scheme restriction');
    $model->fields[5]->fieldparams = ['schemes' => ['https'], 'filter' => 'alnum'];
    $service->sync($user, ['fields.5' => 'v'], ['v' => 'https://example.test'], $resolver);
    checkProfileFields($model->writes === $before, 'configured filter cannot silently transform constrained value');
    $model->fields[1]->fieldparams = ['filter' => 'alnum'];
    $service->sync($user, ['fields.1' => 'v'], ['v' => 'Hello!'], $resolver);
    checkProfileFields(end($model->writes) === [1, '17', 'Hello'], 'configured text filter applied');
    $model->fields[1]->fieldparams = ['filter' => 'tel'];
    $service->sync($user, ['fields.1' => 'v'], ['v' => '123-456'], $resolver);
    checkProfileFields(end($model->writes) === [1, '17', '.123456'], 'Joomla telephone form filter used');
    $model->fields[1]->fieldparams = ['filter' => 'safehtml'];
    $service->sync($user, ['fields.1' => 'v'], ['v' => '<b>Hi</b>'], $resolver);
    checkProfileFields(end($model->writes) === [1, '17', 'Hi'], 'safe HTML filter followed by plain-text policy');
    $model->fields[1]->fieldparams = ['filter' => 'integer'];
    $before = $model->writes;
    $service->sync($user, ['fields.1' => 'v'], ['v' => 'not-a-number'], $resolver);
    checkProfileFields($model->writes === $before, 'numeric filter coercion must not overwrite with zero');
    $model->fields[1]->fieldparams = ['filter' => 'not-a-safe-filter'];
    $before = $model->writes;
    $service->sync($user, ['fields.1' => 'v'], ['v' => 'test'], $resolver);
    checkProfileFields($model->writes === $before, 'unknown filter skipped');
    $model->fields[1]->fieldparams = [];
    $plugin = PluginHelper::$fieldPlugins['text'];
    unset(PluginHelper::$fieldPlugins['text']);
    $service->sync($user, ['fields.1' => 'v'], ['v' => 'test'], $resolver);
    checkProfileFields($model->writes === $before, 'disabled field plugin skipped');
    PluginHelper::$fieldPlugins['text'] = $plugin;

    $user2 = new User();
    $service->sync($user2, ['profile.website' => 'bad', 'profile.dob' => 'future'],
        ['bad' => 'javascript:alert(1)', 'future' => '2999-01-01'], $resolver);
    checkProfileFields($user2->savedProfiles === [] && !property_exists($user2, 'profile'), 'invalid URL and future date skipped');
    $service->sync($user2, ['profile.website' => 'url', 'profile.dob' => 'dob'],
        ['url' => 'https://example.test/', 'dob' => '2000-02-29'], $resolver);
    checkProfileFields($user2->savedProfiles === [['website' => 'https://example.test/', 'dob' => '2000-02-29']], 'safe website and date accepted');
    checkProfileFields(!property_exists($user2, 'profile'), 'temporary profile property removed');

    PluginHelper::$enabled = false;
    expectProfileFailure(fn() => $service->sync($user2, ['profile.city' => 'city'], $claims, $resolver), 'disabled profile plugin must fail', 'plugin');
    PluginHelper::$enabled = true;
    $user2->saveResult = false;
    expectProfileFailure(fn() => $service->sync($user2, ['profile.city' => 'city'], $claims, $resolver), 'user save failure must throw', 'profile_save');
    checkProfileFields(!property_exists($user2, 'profile'), 'temporary property removed after failure');
    $user2->saveResult = true;
    $model->authorized = false;
    expectProfileFailure(fn() => $service->sync($user2, ['fields.1' => 'city'], $claims, $resolver), 'field ACL failure must throw', 'field_save');
    $model->authorized = true;
    expectProfileFailure(fn() => $service->sync($user2, ['fields.99' => 'city'], $claims, $resolver), 'missing field definition must throw', 'field_definition');
    $user2->id = 0;
    expectProfileFailure(fn() => $service->sync($user2, [], $claims, $resolver), 'unsaved user must be rejected');

    echo "Profile field tests passed.\n";
}