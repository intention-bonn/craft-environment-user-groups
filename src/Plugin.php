<?php

namespace intention\environmentusergroups;

use Craft;
use craft\enums\CmsEdition;
use craft\events\RegisterUrlRulesEvent;
use craft\web\UrlManager;
use yii\base\Event;

/**
 * The Project Config component must be configured at application bootstrap,
 * before Craft registers its config listeners. Plugin init() is too late.
 */
class Plugin extends \craft\base\Plugin
{
    public bool $hasCpSection = true;

    public function init(): void
    {
        parent::init();

        Event::on(UrlManager::class, UrlManager::EVENT_REGISTER_CP_URL_RULES, static function(RegisterUrlRulesEvent $event): void {
            $event->rules['environment-user-groups'] = 'environment-user-groups/groups/index';
            $event->rules['environment-user-groups/new'] = 'environment-user-groups/groups/edit';
            $event->rules['environment-user-groups/<groupId:\\d+>/delete'] = 'environment-user-groups/groups/confirm-delete';
            $event->rules['environment-user-groups/<groupId:\\d+>'] = 'environment-user-groups/groups/edit';
        });
    }

    public function getCpNavItem(): ?array
    {
        if (!Craft::$app->getUser()->getIsAdmin() || Craft::$app->edition !== CmsEdition::Pro) {
            return null;
        }

        $item = parent::getCpNavItem();
        $item['label'] = Craft::t('app', 'User Groups');
        return $item;
    }
}
