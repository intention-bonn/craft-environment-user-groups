<?php

// Craft 5.11's upstream console signatures emit PHP 8.4 deprecations. The
// supported project runtime is PHP 8.2; keep other runtime errors enabled.
error_reporting(E_ALL & ~E_DEPRECATED);

// Uses installed Craft code, without booting this project's application,
// loading .env, connecting to a database, or changing config/project.
$vendor = getenv('CRAFT_TEST_VENDOR_PATH') ?: dirname(__DIR__, 3) . '/vendor';
require $vendor . '/autoload.php';
require $vendor . '/yiisoft/yii2/Yii.php';
require $vendor . '/craftcms/cms/src/Craft.php';
spl_autoload_register(function(string $class): void {
    $prefix = 'intention\\environmentusergroups\\';
    if (str_starts_with($class, $prefix)) {
        require dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    }
}, true, true);

use craft\models\ReadOnlyProjectConfigData;
use craft\services\ProjectConfig;
use intention\environmentusergroups\services\EnvironmentProjectConfig;
use intention\environmentusergroups\services\GroupConfigOverlay;
use Symfony\Component\Yaml\Yaml;

final class FixtureApplication extends yii\console\Application
{
    public bool $installed = true;
    public craft\enums\CmsEdition $edition = craft\enums\CmsEdition::Pro;
    public bool $grantedManagement = false;
    public bool $safeMode = false;
    public array|string $disabledPlugins = [];
    public ?yii\db\Connection $assignmentDb = null;
    public function getDb(): yii\db\Connection
    {
        return $this->assignmentDb ?? throw new RuntimeException("No fixture database configured.");
    }
    public string $fixturePath;

    public function getIsInstalled(): bool
    {
        return $this->installed;
    }

    public function getPath(): object
    {
        return new class($this->fixturePath) {
            public function __construct(private string $path) {}
            public function getProjectConfigPath(bool $create = true): string { return $this->path; }
            public function getProjectConfigFilePath(): string { return $this->path . '/project.yaml'; }
        };
    }

    public function getProjectConfig(): ProjectConfig
    {
        return $this->get('projectConfig');
    }

    public function getConfig(): object
    {
        return new class($this) {
            public function __construct(private FixtureApplication $app) {}
            public function getGeneral(): object
            {
                return (object)['allowAdminChanges' => false, 'safeMode' => $this->app->safeMode, 'disabledPlugins' => $this->app->disabledPlugins];
            }
        };
    }

    public function getMutex(): object
    {
        return new class {
            public function acquire(string $name): bool { return true; }
            public function release(string $name): bool { return true; }
        };
    }

    public function getUser(): object
    {
        return new class($this) {
            public function __construct(private FixtureApplication $app) {}
            public function checkPermission(string $permission): bool
            {
                return $this->app->grantedManagement && $permission === intention\environmentusergroups\Plugin::MANAGE_GROUPS;
            }
        };
    }
}

// Only the DB source and persistence are replaced. YAML loading, overlay,
// config diffing, event dispatch and working-state updates use actual Craft.
final class FixtureProjectConfig extends EnvironmentProjectConfig
{
    public array $environment = [];

    public function init(): void
    {
        parent::init();
        Craft::$app->set('projectConfig', $this);
    }

    protected function getInternalConfig(): ReadOnlyProjectConfigData
    {
        return new ReadOnlyProjectConfigData($this->environment, $this);
    }

    public function updateParsedConfigTimesAfterRequest(): void {}
    public function flush(): void {}
}

class FixtureCreatorUser extends craft\elements\User
{
    public array $testPermissions = [];
    public function can(string $permission): bool
    {
        return in_array(strtolower($permission), array_map('strtolower', $this->testPermissions), true);
    }
}

function assignmentFixture(): array
{
    $db = new yii\db\Connection(['dsn' => 'sqlite::memory:']);
    Craft::$app->assignmentDb = $db;
    $db->createCommand()->createTable(craft\db\Table::USERPERMISSIONS, ['id' => 'pk', 'name' => 'string NOT NULL'])->execute();
    $db->createCommand()->createTable(craft\db\Table::USERPERMISSIONS_USERS, ['id' => 'pk', 'userId' => 'integer NOT NULL', 'permissionId' => 'integer NOT NULL'])->execute();
    $db->createCommand()->batchInsert(craft\db\Table::USERPERMISSIONS, ['id', 'name'], [[1, 'accesssitewhensystemisoff'], [2, 'assignusergroup:another-group']])->execute();
    $db->createCommand()->batchInsert(craft\db\Table::USERPERMISSIONS_USERS, ['userId', 'permissionId'], [[10, 1], [20, 2]])->execute();
    // Avoid booting a real Craft element/application; only identity properties
    // and can() are required by this unit. DB reads use actual SQLite fixtures.
    $creator = (new ReflectionClass(FixtureCreatorUser::class))->newInstanceWithoutConstructor();
    $creator->id = 10;
    $creator->admin = false;
    $creator->testPermissions = ['viewUsers', 'editUsers', 'administrateUsers', 'environmentUserGroups:manage'];
    $group = new craft\models\UserGroup(['id' => 3, 'uid' => '3912130e-00d1-4d30-b7ab-495546c9e80b']);
    $permissions = new craft\services\UserPermissions();
    return [$db, $creator, $group, $permissions, new intention\environmentusergroups\services\CreatorAssignment($permissions, $db)];
}

function same(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . "\nExpected: " . var_export($expected, true)
            . "\nActual: " . var_export($actual, true));
    }
}

function withoutGroups(array $config): array
{
    unset($config['users']['groups']);
    if (($config['users'] ?? null) === []) {
        unset($config['users']);
    }
    return $config;
}

$directory = sys_get_temp_dir() . '/craft-environment-groups-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
$app = new FixtureApplication([
    'id' => 'environment-groups-tests',
    'basePath' => $directory,
    'fixturePath' => $directory,
    'components' => ['cache' => ['class' => yii\caching\ArrayCache::class]],
]);

$localGroup = ['name' => 'Production editors', 'handle' => 'editors', 'permissions' => ['accesscp']];
$incoming = [
    'dateModified' => 200,
    'users' => [
        'groups' => ['staging-only' => ['name' => 'Staging', 'permissions' => ['editusers']]],
        'allowPublicRegistration' => false,
        'fieldLayouts' => ['profile' => ['tabs' => ['new']]],
        'defaultGroup' => null,
        'require2fa' => ['admins'],
    ],
    'fields' => ['title' => ['name' => 'New title'], 'new' => ['name' => 'New field']],
    'sections' => ['news' => ['name' => 'Updated news']],
    'plugins' => ['environment-user-groups' => ['enabled' => true, 'schemaVersion' => '1.0'], 'formie' => ['enabled' => true, 'schemaVersion' => '3.0']],
    'sites' => ['primary' => ['name' => 'Updated site']],
    'system' => ['schemaVersion' => '5.11.0', 'edition' => 'pro'],
    'meta' => ['__names__' => ['field-name' => 'Incoming name']],
];
$environment = [
    'dateModified' => 100,
    'users' => [
        'groups' => ['production-only' => $localGroup],
        'allowPublicRegistration' => true,
        'fieldLayouts' => ['profile' => ['tabs' => ['old']]],
        'defaultGroup' => null,
        'require2fa' => false,
    ],
    'fields' => ['title' => ['name' => 'Old title'], 'removed' => ['name' => 'Deleted field']],
    'sections' => ['news' => ['name' => 'Old news']],
    'plugins' => ['environment-user-groups' => ['enabled' => true, 'schemaVersion' => '1.0'], 'formie' => ['enabled' => false, 'schemaVersion' => '2.0']],
    'sites' => ['primary' => ['name' => 'Old site']],
    'system' => ['schemaVersion' => '5.10.0', 'edition' => 'pro'],
    'meta' => ['__names__' => ['field-name' => 'Previous name']],
];

$cases = [];
$cases['production group and permissions survive; staging group is excluded'] = function() use ($incoming, $environment): void {
    $effective = GroupConfigOverlay::merge($incoming, $environment);
    same($environment['users']['groups'], $effective['users']['groups'], 'Local groups changed');
    same(withoutGroups($incoming), withoutGroups($effective), 'Unrelated incoming config changed');
};
$cases['environment permissions win even for the same group UUID'] = function() use ($incoming, $environment): void {
    $incoming['users']['groups'] = ['production-only' => ['name' => 'Different', 'permissions' => ['editusers']]];
    same($environment['users']['groups'], GroupConfigOverlay::merge($incoming, $environment)['users']['groups'], 'Permissions overwritten');
};
$cases['intentional deletion is not resurrected, including zero groups'] = function() use ($incoming, $environment): void {
    foreach ([[], null] as $groups) {
        $environment['users']['groups'] = $groups;
        same($groups, GroupConfigOverlay::merge($incoming, $environment)['users']['groups'], 'Deleted group restored');
    }
    unset($environment['users']['groups']);
    $effective = GroupConfigOverlay::merge($incoming, $environment);
    same(false, array_key_exists('groups', $effective['users']), 'Absent groups restored');
    same(withoutGroups($incoming), withoutGroups($effective), 'Sibling settings changed');
};
$cases['missing incoming users subtree still preserves local groups'] = function() use ($incoming, $environment): void {
    unset($incoming['users']);
    $effective = GroupConfigOverlay::merge($incoming, $environment);
    same($environment['users']['groups'], $effective['users']['groups'], 'Local groups lost');
    same(withoutGroups($incoming), withoutGroups($effective), 'Other config changed');
};
$cases['repeated overlay is idempotent and inputs are not modified'] = function() use ($incoming, $environment): void {
    $originalIncoming = $incoming;
    $originalEnvironment = $environment;
    $effective = GroupConfigOverlay::merge($incoming, $environment);
    same($effective, GroupConfigOverlay::merge($effective, $environment), 'Repeated overlay differs');
    same($originalIncoming, $incoming, 'Incoming input mutated');
    same($originalEnvironment, $environment, 'Environment input mutated');
};
$cases['invalid config and dangling group references fail instead of changing other settings'] = function() use ($incoming, $environment): void {
    foreach ([
        ['users' => 'invalid'],
        ['users' => ['groups' => 'invalid']],
        ['users' => ['defaultGroup' => 'staging-only']],
        ['users' => ['require2fa' => ['staging-only']]],
    ] as $invalid) {
        try {
            GroupConfigOverlay::merge($invalid, $environment);
        } catch (UnexpectedValueException) {
            continue;
        }
        throw new RuntimeException('Unsafe config accepted');
    }
};
$cases['valid default group and group-specific 2FA settings remain unchanged'] = function() use ($incoming, $environment): void {
    $incoming['users']['defaultGroup'] = 'production-only';
    $incoming['users']['require2fa'] = ['production-only', 'admins'];
    $effective = GroupConfigOverlay::merge($incoming, $environment);
    same(withoutGroups($incoming), withoutGroups($effective), 'User security settings changed');
};
$cases['unrecognized future config paths pass through unchanged'] = function() use ($incoming, $environment): void {
    for ($i = 0; $i < 100; $i++) {
        $incoming['futureSetting' . $i] = ['enabled' => (bool)($i % 2), 'values' => [$i, null, 'value']];
        $incoming['users']['futureSetting' . $i] = ['nested' => [$i, false]];
    }
    same(withoutGroups($incoming), withoutGroups(GroupConfigOverlay::merge($incoming, $environment)), 'Unknown config changed');
};
$cases['real Craft YAML loader overlays groups without changing files or unlocking settings'] = function() use ($incoming, $environment, $directory): void {
    $yaml = Yaml::dump($incoming, 12);
    file_put_contents($directory . '/project.yaml', $yaml);
    $service = new FixtureProjectConfig(['environment' => $environment, 'readOnly' => true, 'writeYamlAutomatically' => false]);
    $effective = $service->get(null, true);
    same(GroupConfigOverlay::merge($incoming, $environment), $effective, 'YAML overlay differs');
    same($yaml, file_get_contents($directory . '/project.yaml'), 'YAML was rewritten');
    same(true, $service->readOnly, 'Other settings unlocked');
    try {
        $service->set('fields.title.name', 'Unauthorized');
    } catch (yii\base\NotSupportedException) {
        return;
    }
    throw new RuntimeException('Read-only protection was bypassed');
};
$cases['real Craft apply engine processes other additions, edits and deletions; no group events'] = function() use ($incoming, $environment, $directory): void {
    $service = new FixtureProjectConfig(['environment' => $environment, 'readOnly' => true, 'writeYamlAutomatically' => false]);
    $groupEvents = [];
    foreach ([ProjectConfig::EVENT_ADD_ITEM, ProjectConfig::EVENT_UPDATE_ITEM, ProjectConfig::EVENT_REMOVE_ITEM] as $event) {
        $service->on($event, function($e) use (&$groupEvents): void {
            if ($e->path === 'users.groups' || str_starts_with($e->path, 'users.groups.')) {
                $groupEvents[] = $e->path;
            }
        });
    }
    $yamlBefore = file_get_contents($directory . '/project.yaml');
    $service->applyConfigChanges($incoming);
    $actual = $service->get();
    same($environment['users']['groups'], $actual['users']['groups'], 'Craft changed groups');
    // Craft may normalize empty containers; all fixture subtrees here are nonempty.
    same(withoutGroups($incoming), withoutGroups($actual), 'Native apply did not apply unrelated changes exactly');
    same([], $groupEvents, 'Group handlers were triggered');
    same($yamlBefore, file_get_contents($directory . '/project.yaml'), 'Apply changed fixture YAML');
    same(true, $service->readOnly, 'Apply unlocked project config');
};
$cases['new installation uses incoming seed groups'] = function() use ($app, $incoming, $directory): void {
    $app->installed = false;
    try {
        file_put_contents($directory . '/project.yaml', Yaml::dump($incoming, 12));
        $service = new FixtureProjectConfig(['writeYamlAutomatically' => false]);
        same($incoming, $service->get(null, true), 'Initial install groups removed');
    } finally {
        $app->installed = true;
    }
};
$cases['bootstrap needs no environment flag and retains native settings'] = function(): void {
    $key = 'PRESERVE_ENVIRONMENT_USER_GROUPS';
    $previous = $_SERVER[$key] ?? null;
    try {
        foreach ([null, 'false', 'true'] as $obsoleteFlag) {
            unset($_SERVER[$key]);
            if ($obsoleteFlag !== null) {
                $_SERVER[$key] = $obsoleteFlag;
            }
            $definition = require dirname(__DIR__) . '/examples/app-component.php';
            $service = $definition['components']['projectConfig']();
            same(EnvironmentProjectConfig::class, $service::class, 'Bootstrap still depends on ENV');
            same(true, $service->readOnly, 'Bootstrap unlocked config');
        }
    } finally {
        if ($previous === null) {
            unset($_SERVER[$key]);
        } else {
            $_SERVER[$key] = $previous;
        }
    }
};
$cases['incoming plugin registration controls YAML loading and direct applies'] = function() use ($incoming, $environment, $directory): void {
    foreach (['enabled', 'disabled', 'uninstalled'] as $state) {
        $config = $incoming;
        if ($state === 'uninstalled') {
            unset($config['plugins']['environment-user-groups']);
        } else {
            $config['plugins']['environment-user-groups']['enabled'] = $state === 'enabled';
        }
        foreach (['enabled', 'disabled', 'uninstalled'] as $previousState) {
            $local = $environment;
            if ($previousState === 'uninstalled') {
                unset($local['plugins']['environment-user-groups']);
            } else {
                $local['plugins']['environment-user-groups']['enabled'] = $previousState === 'enabled';
            }
            file_put_contents($directory . '/project.yaml', Yaml::dump($config, 12));
            $service = new FixtureProjectConfig(['environment' => $local, 'readOnly' => true, 'writeYamlAutomatically' => false]);
            same($previousState === 'enabled', $service->isPreservationEnabled(), 'Current registration ignored');
            $expected = $state === 'enabled' ? GroupConfigOverlay::merge($config, $local) : $config;
            same($expected, $service->get(null, true), 'Incorrect YAML behavior: ' . $previousState . ' -> ' . $state);
            $service->applyConfigChanges($config);
            $actual = $service->get();
            // Native apply appends newly installed plugins; map order is immaterial.
            ksort($expected['plugins']);
            ksort($actual['plugins']);
            same($expected, $actual, 'Incorrect apply behavior: ' . $previousState . ' -> ' . $state);
            same($state === 'enabled', $service->isPreservationEnabled(), 'Working registration not refreshed');
            same(true, $service->readOnly, 'Transition unlocked settings');
        }
    }
};
$cases['uninstalled and disabled plugins cannot authorize scoped writes'] = function() use ($environment): void {
    foreach ([null, false] as $enabled) {
        $local = $environment;
        if ($enabled === null) {
            unset($local['plugins']['environment-user-groups']);
        } else {
            $local['plugins']['environment-user-groups']['enabled'] = $enabled;
        }
        $service = new FixtureProjectConfig(['environment' => $local, 'readOnly' => true, 'writeYamlAutomatically' => false]);
        $called = false;
        try {
            $service->withGroupChanges(function() use (&$called): void { $called = true; });
            throw new RuntimeException('Inactive plugin authorized group changes');
        } catch (yii\base\NotSupportedException) {
            same(false, $called, 'Inactive callback ran');
            same($local, $service->get(), 'Inactive scope changed config');
        }
    }
};
$cases['safe mode and disabledPlugins bypass preservation without loading plugins'] = function() use ($app, $incoming, $environment, $directory): void {
    try {
        foreach ([[true, []], [false, '*'], [false, ['environment-user-groups']]] as [$safeMode, $disabled]) {
            $app->safeMode = $safeMode;
            $app->disabledPlugins = $disabled;
            file_put_contents($directory . '/project.yaml', Yaml::dump($incoming, 12));
            $service = new FixtureProjectConfig(['environment' => $environment, 'writeYamlAutomatically' => false]);
            same(false, $service->isPreservationEnabled(), 'Forced disable ignored');
            same($incoming, $service->get(null, true), 'Forced disable still overlaid YAML');
            $service->applyConfigChanges($incoming);
            same($incoming, $service->get(), 'Forced disable still overlaid import');
        }
    } finally {
        $app->safeMode = false;
        $app->disabledPlugins = [];
    }
};

$cases['preview verifies active protection and rejects incoming plugin removal even with identical groups'] = function() use ($app, $incoming, $environment, $directory): void {
    $controller = new class('config', $app) extends intention\environmentusergroups\console\controllers\ConfigController {
        public string $output = '';
        public function stdout($string) { $this->output .= $string; }
        public function stderr($string) { $this->output .= $string; }
    };
    foreach (['enabled', 'disabled', 'uninstalled'] as $state) {
        $config = $incoming;
        // Identical groups must not mask an upcoming loss of protection.
        $config['users']['groups'] = $environment['users']['groups'];
        if ($state === 'uninstalled') {
            unset($config['plugins']['environment-user-groups']);
        } else {
            $config['plugins']['environment-user-groups']['enabled'] = $state === 'enabled';
        }
        $yaml = Yaml::dump($config, 12);
        file_put_contents($directory . '/project.yaml', $yaml);
        $service = new FixtureProjectConfig(['environment' => $environment, 'writeYamlAutomatically' => false]);
        $controller->output = '';
        same($state === 'enabled' ? yii\console\ExitCode::OK : yii\console\ExitCode::UNSPECIFIED_ERROR, $controller->actionPreview(), 'Preview misreported incoming lifecycle state');
        same($environment, $service->get(), 'Preview applied config');
        same($yaml, file_get_contents($directory . '/project.yaml'), 'Preview wrote YAML');
    }
    $local = $environment;
    unset($local['plugins']['environment-user-groups']);
    new FixtureProjectConfig(['environment' => $local, 'writeYamlAutomatically' => false]);
    same(yii\console\ExitCode::CONFIG, $controller->actionPreview(), 'Inactive preview passed');
};

$cases['scoped native group writes work without unlocking other settings'] = function() use ($environment): void {
    $service = new FixtureProjectConfig(['environment' => $environment, 'readOnly' => true, 'writeYamlAutomatically' => false]);
    $uid = '3912130e-00d1-4d30-b7ab-495546c9e80b';
    $path = 'users.groups.' . $uid;
    $service->withGroupChanges(function() use ($service, $path): void {
        same(true, $service->readOnly, 'Whole callback was unlocked');
        $service->set($path, ['name' => 'New group', 'handle' => 'newGroup', 'permissions' => []], updateTimestamp: false);
        same(true, $service->readOnly, 'Group write did not restore lock');
        $service->set($path . '.permissions', ['accesscp'], updateTimestamp: false);
    });
    same(['accesscp'], $service->get($path . '.permissions'), 'Group permissions not saved');
    same($environment['fields'], $service->get('fields'), 'Fields changed');
    same($environment['sections'], $service->get('sections'), 'Sections changed');
    same($environment['users']['allowPublicRegistration'], $service->get('users.allowPublicRegistration'), 'User settings changed');
    same(true, $service->readOnly, 'Read-only lock lost');
    $service->withGroupChanges(fn() => $service->remove($path));
    same(null, $service->get($path), 'Group not deleted');
    same($environment['users']['groups'], $service->get('users.groups'), 'Other groups changed');
};
$cases['group scope rejects parent, sibling and arbitrary child config writes'] = function() use ($environment): void {
    $service = new FixtureProjectConfig(['environment' => $environment, 'readOnly' => true, 'writeYamlAutomatically' => false]);
    foreach (['users', 'users.groups', 'users.defaultGroup', 'users.allowPublicRegistration', 'fields.title', 'sections.news', 'plugins.formie', 'users.groups.invalid', 'users.groups.3912130e-00d1-4d30-b7ab-495546c9e80b.name'] as $path) {
        try {
            $service->withGroupChanges(fn() => $service->set($path, ['unexpected']));
        } catch (yii\base\NotSupportedException) {
            same(true, $service->readOnly, 'Scope left config unlocked');
            continue;
        }
        throw new RuntimeException('Unexpected config write allowed: ' . $path);
    }
    same($environment, $service->get(), 'Rejected write changed config');
};
$cases['group authorization scope and read-only flag are restored after exceptions'] = function() use ($environment): void {
    $service = new FixtureProjectConfig(['environment' => $environment, 'readOnly' => true, 'writeYamlAutomatically' => false]);
    try {
        $service->withGroupChanges(static function(): void { throw new RuntimeException('expected'); });
    } catch (RuntimeException) {
        // A subsequent unscoped group write must still be blocked.
    }
    try {
        $service->set('users.groups.3912130e-00d1-4d30-b7ab-495546c9e80b', ['name' => 'Forbidden']);
    } catch (yii\base\NotSupportedException) {
        same(true, $service->readOnly, 'Exception changed read-only flag');
        return;
    }
    throw new RuntimeException('Scope leaked after exception');
};
$cases['group event callbacks cannot write unrelated config while a group is being saved'] = function() use ($environment): void {
    $service = new FixtureProjectConfig(['environment' => $environment, 'readOnly' => true, 'writeYamlAutomatically' => false]);
    $service->on(ProjectConfig::EVENT_ADD_ITEM, function($event) use ($service): void {
        if (str_starts_with($event->path, 'users.groups.')) {
            $service->set('fields.title.name', 'Forbidden nested write');
        }
    });
    try {
        $service->withGroupChanges(fn() => $service->set('users.groups.3912130e-00d1-4d30-b7ab-495546c9e80b', ['name' => 'Test'], updateTimestamp: false));
    } catch (yii\base\NotSupportedException) {
        same($environment['fields'], $service->get('fields'), 'Event changed fields');
        same(true, $service->readOnly, 'Event failure left config unlocked');
        return;
    }
    throw new RuntimeException('Event bypassed write boundary');
};
$cases['group templates compile with native Craft token parsers'] = function(): void {
    $twig = new Twig\Environment(new Twig\Loader\FilesystemLoader(dirname(__DIR__) . '/src/templates'));
    $twig->addTokenParser(new craft\web\twig\tokenparsers\RequirePermissionTokenParser());
    $twig->addTokenParser(new craft\web\twig\tokenparsers\RequireEditionTokenParser());
    $twig->addTokenParser(new craft\web\twig\tokenparsers\RegisterResourceTokenParser('js', craft\helpers\Template::class . '::js', ['allowTagPair' => true, 'allowPosition' => true, 'allowRuntimePosition' => true, 'allowOptions' => true]));
    $twig->addFilter(new Twig\TwigFilter('t', static fn(string $value): string => $value));
    foreach (['url', 'csrfInput', 'actionInput', 'hiddenInput'] as $function) {
        $twig->addFunction(new Twig\TwigFunction($function, static fn() => ''));
    }
    foreach (['groups/index.twig', 'groups/edit.twig', 'groups/delete.twig', 'groups/_fields.twig'] as $template) {
        $source = $twig->getLoader()->getSourceContext($template);
        $twig->compile($twig->parse($twig->tokenize($source)));
    }
};

$cases['rendered group forms contain visible submit controls, CSRF and correct POST actions'] = function() use ($app): void {
    $layout = <<<'TWIG'
{% if fullPageForm %}<form id="main-form" method="post">{{ csrfInput() }}{% endif %}
{% block content %}{% endblock %}
{% if fullPageForm %}</form>{% endif %}
TWIG;
    $loader = new Twig\Loader\ChainLoader([
        new Twig\Loader\ArrayLoader([
            '_layouts/cp' => $layout,
            'environment-user-groups/groups/_fields' => '<input name="name" value="{{ group.name }}">',
        ]),
        new Twig\Loader\FilesystemLoader(dirname(__DIR__) . '/src/templates'),
    ]);
    $twig = new Twig\Environment($loader, ['autoescape' => 'html']);
    $twig->addTokenParser(new craft\web\twig\tokenparsers\RequirePermissionTokenParser());
    $twig->addTokenParser(new craft\web\twig\tokenparsers\RequireEditionTokenParser());
    $twig->addTokenParser(new craft\web\twig\tokenparsers\RegisterResourceTokenParser('js', FixtureTemplateResources::class . '::js', ['allowTagPair' => true, 'allowPosition' => true, 'allowRuntimePosition' => true, 'allowOptions' => true]));
    $twig->addFilter(new Twig\TwigFilter('t', static fn(string $value): string => $value));
    $input = static fn(string $name, mixed $value): Twig\Markup => new Twig\Markup(
        '<input type="hidden" name="' . htmlspecialchars($name, ENT_QUOTES) . '" value="' . htmlspecialchars((string)$value, ENT_QUOTES) . '">',
        'UTF-8',
    );
    $twig->addFunction(new Twig\TwigFunction('csrfInput', static fn() => $input('CSRF_TOKEN', 'fixture')));
    $twig->addFunction(new Twig\TwigFunction('actionInput', static fn($value) => $input('action', $value)));
    $twig->addFunction(new Twig\TwigFunction('hiddenInput', $input));
    $twig->addFunction(new Twig\TwigFunction('url', static fn($path) => '/admin/' . $path));
    $previousController = $app->controller;
    $app->controller = new class('fixture', $app) extends yii\console\Controller {
        public function requirePermission(string $permission): void
        {
            same(intention\environmentusergroups\Plugin::MANAGE_GROUPS, $permission, 'Wrong template permission guard');
        }
    };
    try {
        foreach (['delete' => 'Delete', 'edit' => 'Save'] as $action => $label) {
            $html = $twig->render('groups/' . $action . '.twig', [
                'group' => (object)['id' => 2, 'name' => '<script>Test</script>', 'handle' => 'testGroup'],
                'CraftPro' => craft\enums\CmsEdition::Pro->value,
            ]);
            $dom = new DOMDocument();
            @$dom->loadHTML($html);
            $xpath = new DOMXPath($dom);
            same(1, $xpath->query('//form[@id="main-form" and @method="post"]')->length, 'POST form missing');
            same(1, $xpath->query('//form//input[@name="CSRF_TOKEN"]')->length, 'CSRF input missing');
            $endpoint = $action === 'edit' ? 'save' : 'delete';
            same(1, $xpath->query('//form//input[@name="action" and @value="environment-user-groups/groups/' . $endpoint . '"]')->length, 'Incorrect form action');
            $buttons = $xpath->query('//form//button[@type="submit"]');
            same(1, $buttons->length, 'Submit button missing or duplicated');
            same($label, trim($buttons->item(0)->textContent), 'Incorrect submit label');
            same(1, $xpath->query('//form//a[normalize-space(.)="Cancel"]')->length, 'Cancel link missing');
            same(0, $xpath->query('//script')->length, 'Group name was not escaped');
            if ($action === 'delete') {
                same(1, $xpath->query('//form//input[@name="groupId" and @value="2"]')->length, 'Delete group ID missing');
            }
        }
    } finally {
        $app->controller = $previousController;
    }
};

final class FixtureTemplateResources
{
    public static function js(mixed ...$arguments): void {}
}

$cases['group management permission is registered as a native assignable permission'] = function(): void {
    $event = new craft\events\RegisterUserPermissionsEvent(['permissions' => [['heading' => 'Existing', 'permissions' => []]]]);
    intention\environmentusergroups\Plugin::registerPermissions($event);
    same('Existing', $event->permissions[0]['heading'], 'Existing registration changed');
    same('Manage environment user groups', $event->permissions[1]['permissions'][intention\environmentusergroups\Plugin::MANAGE_GROUPS]['label'], 'Management permission not registered');
};
$cases['native controller permission guard denies users without the management grant'] = function() use ($app): void {
    $controller = new intention\environmentusergroups\controllers\GroupsController('groups', $app);
    try {
        $app->grantedManagement = false;
        $denied = false;
        try {
            $controller->requirePermission(intention\environmentusergroups\Plugin::MANAGE_GROUPS);
        } catch (yii\web\ForbiddenHttpException) {
            $denied = true;
        }
        same(true, $denied, 'Missing management grant allowed');
        $app->grantedManagement = true;
        $controller->requirePermission(intention\environmentusergroups\Plugin::MANAGE_GROUPS);
    } finally {
        $app->grantedManagement = false;
    }
};
$cases['delegated managers can assign their existing permissions including management'] = function(): void {
    $hasPermission = static fn(string $name): bool => in_array(strtolower($name), ['accesscp', 'editentries:news', 'environmentusergroups:manage'], true);
    $policy = intention\environmentusergroups\services\GroupPermissionPolicy::class;
    same(true, $policy::canAssign('accessCp', false, $hasPermission), 'Own permission denied');
    same(false, $policy::canAssign('administrateUsers', false, $hasPermission), 'Higher permission allowed');
    same(true, $policy::canAssign('ENVIRONMENTUSERGROUPS:MANAGE', false, $hasPermission), 'Existing management permission hidden');
    same(false, $policy::canAssign('environmentUserGroups:manage', false, static fn() => false), 'Unheld management permission allowed');
    same(true, $policy::canAssign('environmentUserGroups:manage', true, static fn() => false), 'Admin delegation blocked');
};
$cases['groups with higher permissions remain protected while held management roles are editable'] = function(): void {
    $policy = intention\environmentusergroups\services\GroupPermissionPolicy::class;
    $hasPermission = static fn(string $name): bool => strtolower($name) === 'accesscp';
    same(true, $policy::canManageGroup(['accesscp'], false, $hasPermission), 'Peer group denied');
    same(true, $policy::canManageGroup([], false, $hasPermission), 'Empty group denied');
    same(false, $policy::canManageGroup(['accesscp', 'administrateusers'], false, $hasPermission), 'Privileged group allowed');
    same(true, $policy::canManageGroup(['environmentusergroups:manage'], false, static fn() => true), 'Held management role denied');
    same(false, $policy::canManageGroup(['environmentusergroups:manage'], false, $hasPermission), 'Unheld management role allowed');
    same(true, $policy::canManageGroup(['administrateusers', 'environmentusergroups:manage'], true, static fn() => false), 'Admin group management denied');
};
$cases['permission picker includes held management permission and excludes higher rights'] = function(): void {
    $groups = [
        ['heading' => 'Content', 'permissions' => [
            'accessCp' => ['label' => 'CP'],
            'editEntries:news' => ['label' => 'News', 'nested' => [
                'publishEntries:news' => ['label' => 'Publish'],
                'deleteEntries:news' => ['label' => 'Delete'],
            ]],
            'administrateUsers' => ['label' => 'Administer'],
        ]],
        ['heading' => 'Environment User Groups', 'permissions' => [
            'environmentUserGroups:manage' => ['label' => 'Manage'],
        ]],
    ];
    $policy = intention\environmentusergroups\services\GroupPermissionPolicy::class;
    $hasPermission = static fn(string $name): bool => in_array($name, ['accessCp', 'editEntries:news', 'publishEntries:news', 'environmentUserGroups:manage'], true);
    $filtered = $policy::filterPermissionGroups($groups, false, $hasPermission);
    same(2, count($filtered), 'Management section missing');
    same(['environmentUserGroups:manage'], array_keys($filtered[1]['permissions']), 'Management permission missing');
    same(['accessCp', 'editEntries:news'], array_keys($filtered[0]['permissions']), 'Higher permission visible');
    same(['publishEntries:news'], array_keys($filtered[0]['permissions']['editEntries:news']['nested']), 'Higher nested permission visible');
    same($groups, $policy::filterPermissionGroups($groups, true, static fn() => false), 'Admin permissions changed');
};
$cases['membership-inherited management role stays visible and editable without higher privileges'] = function(): void {
    $policy = intention\environmentusergroups\services\GroupPermissionPolicy::class;
    $ownRolePermissions = ['accesscp', 'accessplugin-environment-user-groups', 'environmentusergroups:manage'];
    $effective = array_merge($ownRolePermissions, ['editentries:news']);
    $hasPermission = static fn(string $permission): bool => in_array(strtolower($permission), $effective, true);
    same(true, $policy::canManageGroup($ownRolePermissions, false, $hasPermission), 'Own inherited role hidden');
    same(true, $policy::canAssign('environmentUserGroups:manage', false, $hasPermission), 'Delegation from own role denied');
    same(false, $policy::canManageGroup(array_merge($ownRolePermissions, ['administrateusers']), false, $hasPermission), 'Higher role editable');
    same(false, $policy::canAssign('administrateusers', false, $hasPermission), 'Higher permission assignable');
};

$cases['creator receives assignment for exactly the new group without copying inherited permissions'] = function(): void {
    [$db, $creator, $group, $permissions, $assignment] = assignmentFixture();
    same(true, $assignment->grant($creator, $group), 'Creator grant failed');
    $direct = (new yii\db\Query())->select(['p.name'])->from(['p' => craft\db\Table::USERPERMISSIONS])->innerJoin(['pu' => craft\db\Table::USERPERMISSIONS_USERS], '[[pu.permissionId]] = [[p.id]]')->where(['pu.userId' => 10])->orderBy('p.name')->column($db);
    same(['accesssitewhensystemisoff', 'assignusergroup:' . $group->uid], $direct, 'Wrong direct rights granted or inherited rights copied');
    same(1, (int)(new yii\db\Query())->from(craft\db\Table::USERPERMISSIONS_USERS)->where(['userId' => 20])->count('*', $db), 'Other user changed');
    same(true, $assignment->grant($creator, $group), 'Repeated grant failed');
    same(2, (int)(new yii\db\Query())->from(craft\db\Table::USERPERMISSIONS_USERS)->where(['userId' => 10])->count('*', $db), 'Repeated grant duplicated rights');
};
$cases['existing creator assignment is not saved a second time'] = function(): void {
    [$db, $creator, $group, $permissions, $assignment] = assignmentFixture();
    $db->createCommand()->insert(craft\db\Table::USERPERMISSIONS, ['id' => 3, 'name' => 'assignusergroup:' . $group->uid])->execute();
    $db->createCommand()->insert(craft\db\Table::USERPERMISSIONS_USERS, ['userId' => 10, 'permissionId' => 3])->execute();
    same(true, $assignment->grant($creator, $group), 'Existing grant rejected');
    same(2, (int)(new yii\db\Query())->from(craft\db\Table::USERPERMISSIONS_USERS)->where(['userId' => 10])->count('*', $db), 'Existing grant duplicated');
};
$cases['creator grant does not implicitly add native user editing permissions'] = function(): void {
    [$db, $creator, $group, $permissions, $assignment] = assignmentFixture();
    foreach ([[], ['viewUsers'], ['editUsers']] as $rights) {
        $creator->testPermissions = $rights;
        same(false, $assignment->grant($creator, $group), 'Missing native prerequisite accepted');
    }
    same(1, (int)(new yii\db\Query())->from(craft\db\Table::USERPERMISSIONS_USERS)->where(['userId' => 10])->count('*', $db), 'Extra user permissions were granted');
};
$cases['admin creation requires no direct permission rewrite'] = function(): void {
    [$db, $creator, $group, $permissions, $assignment] = assignmentFixture();
    $creator->admin = true;
    same(true, $assignment->grant($creator, $group), 'Admin creation failed');
    same(1, (int)(new yii\db\Query())->from(craft\db\Table::USERPERMISSIONS_USERS)->where(['userId' => 10])->count('*', $db), 'Admin permissions rewritten');
};
$cases['failed native permission save rolls back the creator direct permissions'] = function(): void {
    [$db, $creator, $group, $permissions, $assignment] = assignmentFixture();
    $cancelInsert = static function($event): void { $event->isValid = false; };
    yii\base\Event::on(craft\records\UserPermission_User::class, yii\db\BaseActiveRecord::EVENT_BEFORE_INSERT, $cancelInsert);
    try {
        $assignment->grant($creator, $group);
    } catch (RuntimeException) {
        same(1, (int)(new yii\db\Query())->from(craft\db\Table::USERPERMISSIONS_USERS)->where(['userId' => 10, 'permissionId' => 1])->count('*', $db), 'Existing direct permission lost');
        return;
    } finally {
        yii\base\Event::off(craft\records\UserPermission_User::class, yii\db\BaseActiveRecord::EVENT_BEFORE_INSERT, $cancelInsert);
    }
    throw new RuntimeException('Failed permission save was ignored');
};
$cases['creator assignment sends the native permission-save event with direct rights only'] = function(): void {
    [$db, $creator, $group, $permissions, $assignment] = assignmentFixture();
    $events = [];
    $permissions->on(craft\services\UserPermissions::EVENT_AFTER_SAVE_USER_PERMISSIONS, function($event) use (&$events): void {
        $events[] = [$event->userId, $event->permissions];
    });
    $assignment->grant($creator, $group);
    same([[10, ['accesssitewhensystemisoff', 'assignusergroup:' . $group->uid]]], $events, 'Native event payload missing or contains inherited rights');
    $assignment->grant($creator, $group);
    same(1, count($events), 'Unchanged assignment emitted an extra event');
};

try {
    foreach ($cases as $name => $test) {
        $test();
        echo "PASS $name\n";
    }
    echo count($cases) . " tests passed. No project database or config files were used.\n";
} finally {
    @unlink($directory . '/project.yaml');
    @rmdir($directory);
}
