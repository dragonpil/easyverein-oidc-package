<?php

declare(strict_types=1);

namespace Joomla\Registry {
    class Registry {
        public function get($key, $default = null) {
            return match ($key) {
                'group_map_json' => '{"team":[6]}',
                'groups_claim_paths' => 'groups',
                'sync_avatar' => 0,
                default => $default,
            };
        }
    }
}
namespace Joomla\Database {
    interface DatabaseInterface {}
    class FakeDatabase implements DatabaseInterface {
        public function getQuery($new = true) { return $this; }
        public function select($value) { return $this; }
        public function from($value) { return $this; }
        public function where($value) { return $this; }
        public function bind($key, &$value) { return $this; }
        public function quoteName($value) { return $value; }
        public function setQuery($query) { return $this; }
        public function loadResult() { return 0; }
    }
}
namespace Joomla\CMS {
    class Factory {
        public static function getContainer() {
            return new class {
                public function get($name) { return new \Joomla\Database\FakeDatabase(); }
            };
        }
    }
}
namespace Joomla\CMS\User {
    class UserHelper {
        public static function getUserId($username) { return 0; }
        public static function genRandomPassword($length) { return 'generated'; }
        public static function hashPassword($value) { return 'hashed'; }
    }
    class User {
        public static array $record = [];
        public int $id = 0;
        public ?int $block = null;
        public string $name = '';
        public string $username = '';
        public string $email = '';
        public string $password = '';
        public array $groups = [];
        public function __construct($id = 0) {
            if ($id === 42) {
                foreach (self::$record as $key => $value) { $this->$key = $value; }
            }
        }
        public function save() {
            if ($this->id !== 0 && $this->block === null) { return false; }
            $this->id = 42;
            self::$record = [
                'id' => $this->id, 'block' => $this->block ?? 0, 'name' => $this->name,
                'username' => $this->username, 'email' => $this->email, 'groups' => $this->groups,
            ];
            return true;
        }
        public function getError() { return 'Missing persisted default'; }
        public function setParam($key, $value) {}
    }
}
namespace {
    define('_JEXEC', 1);
    require __DIR__ . '/../com_easyverein_oidc/site/src/Service/UserSyncService.php';
    $service = new \Ilarp\Component\EasyvereinOidc\Site\Service\UserSyncService(new \Joomla\Registry\Registry());
    $user = $service->sync(['username' => 'member', 'email' => 'member@example.invalid', 'groups' => ['team']]);
    if ($user->id !== 42 || $user->block !== 0 || !in_array(6, $user->groups, true)) {
        throw new \RuntimeException('New user defaults must be reloaded before group synchronization.');
    }
    echo "New user synchronization test passed.\n";
}
