<?php

namespace intention\environmentusergroups;

use Craft;
use craft\enums\CmsEdition;
use craft\events\RegisterUrlRulesEvent;
use craft\events\RegisterUserPermissionsEvent;
use craft\services\UserPermissions;
use craft\web\UrlManager;
use intention\environmentusergroups\services\GroupPermissionPolicy;
use yii\base\Event;

/**
 * The Project Config component must be configured at application bootstrap,
 * before Craft registers its config listeners. Plugin init() is too late.
 */
class Plugin extends \craft\base\Plugin
{
    public const MANAGE_GROUPS = GroupPermissionPolicy::MANAGE_PERMISSION;

    public bool $hasCpSection = true;

    public function init(): void
    {
        parent::init();

        Event::on(UserPermissions::class, UserPermissions::EVENT_REGISTER_PERMISSIONS, [self::class, 'registerPermissions']);

        Event::on(UrlManager::class, UrlManager::EVENT_REGISTER_CP_URL_RULES, static function(RegisterUrlRulesEvent $event): void {
            $event->rules['environment-user-groups'] = 'environment-user-groups/groups/index';
            $event->rules['environment-user-groups/new'] = 'environment-user-groups/groups/edit';
            $event->rules['environment-user-groups/<groupId:\\d+>/delete'] = 'environment-user-groups/groups/confirm-delete';
            $event->rules['environment-user-groups/<groupId:\\d+>'] = 'environment-user-groups/groups/edit';
        });
    }

    public static function registerPermissions(RegisterUserPermissionsEvent $event): void
    {
        $event->permissions[] = [
            'heading' => 'Environment User Groups',
            'permissions' => [
                self::MANAGE_GROUPS => [
                    'label' => 'Manage environment user groups',
                    'info' => 'Create, edit and delete groups within your own permissions. Delegated managers cannot grant management through this screen.',
                ],
            ],
        ];
    }

    public function getCpNavItem(): ?array
    {
        if (!Craft::$app->getUser()->checkPermission(self::MANAGE_GROUPS) || Craft::$app->edition !== CmsEdition::Pro) {
            return null;
        }

        $item = parent::getCpNavItem();
        $item['label'] = Craft::t('app', 'User Groups');
        return $item;
    }
}
