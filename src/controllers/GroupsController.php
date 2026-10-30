<?php

namespace intention\environmentusergroups\controllers;

use Craft;
use craft\enums\CmsEdition;
use craft\helpers\UrlHelper;
use craft\models\UserGroup;
use craft\web\Controller;
use intention\environmentusergroups\services\EnvironmentProjectConfig;
use yii\web\BadRequestHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/** Admin-only native group management, independently of allowAdminChanges. */
class GroupsController extends Controller
{
    public function beforeAction($action): bool
    {
        if (!parent::beforeAction($action)) {
            return false;
        }

        $this->requireCpRequest();
        $this->requireAdmin(false);
        Craft::$app->requireEdition(CmsEdition::Pro);
        if (!Craft::$app->getProjectConfig() instanceof EnvironmentProjectConfig) {
            throw new BadRequestHttpException('Configure EnvironmentProjectConfig and enable PRESERVE_ENVIRONMENT_USER_GROUPS for web and CLI before managing groups here.');
        }

        return true;
    }

    public function actionIndex(): Response
    {
        return $this->renderTemplate('environment-user-groups/groups/index', [
            'groups' => Craft::$app->getUserGroups()->getAllGroups(),
        ]);
    }

    public function actionEdit(?int $groupId = null): Response
    {
        return $this->editResponse($groupId === null ? new UserGroup() : $this->findGroup($groupId));
    }

    public function actionConfirmDelete(int $groupId): Response
    {
        return $this->renderTemplate('environment-user-groups/groups/delete', ['group' => $this->findGroup($groupId)]);
    }

    public function actionSave(): Response
    {
        $this->requirePostRequest();
        $this->requireElevatedSession();

        $groupId = $this->request->getBodyParam('groupId');
        $group = $groupId === null ? new UserGroup() : $this->findGroup($this->positiveId($groupId));
        foreach (['name', 'handle', 'description'] as $attribute) {
            $value = $this->request->getBodyParam($attribute, '');
            if (!is_string($value)) {
                throw new BadRequestHttpException("Invalid $attribute.");
            }
            $group->$attribute = $value;
        }

        $permissions = $this->request->getBodyParam('permissions', []);
        if (!is_array($permissions)) {
            throw new BadRequestHttpException('Invalid permissions.');
        }
        $permissionService = Craft::$app->getUserPermissions();
        foreach ($permissions as $permission) {
            if ($group->id === null && $permission === 'assignNewUserGroup') {
                continue;
            }
            if (!is_string($permission) || !$permissionService->validatePermission($permission)) {
                throw new BadRequestHttpException('Unrecognized permission.');
            }
        }

        if (!$group->validate()) {
            Craft::$app->getSession()->setError(Craft::t('app', 'Couldn’t save group.'));
            return $this->editResponse($group);
        }

        /** @var EnvironmentProjectConfig $config */
        $config = Craft::$app->getProjectConfig();
        $saved = $config->withGroupChanges(static function() use ($group, $permissions, $permissionService): bool {
            if (!Craft::$app->getUserGroups()->saveGroup($group, false)) {
                return false;
            }
            $permissions = array_map(
                static fn(string $permission): string => $permission === 'assignNewUserGroup'
                    ? "assignUserGroup:$group->uid" : $permission,
                $permissions,
            );
            return $permissionService->saveGroupPermissions($group->id, $permissions);
        });

        if (!$saved) {
            Craft::$app->getSession()->setError(Craft::t('app', 'Couldn’t save group.'));
            return $this->editResponse($group);
        }

        $permissionService->reset();
        Craft::$app->getSession()->setNotice(Craft::t('app', 'Group saved.'));
        return $this->redirect(UrlHelper::cpUrl('environment-user-groups'));
    }

    public function actionDelete(): Response
    {
        $this->requirePostRequest();
        $this->requireElevatedSession();
        $group = $this->findGroup($this->positiveId($this->request->getRequiredBodyParam('groupId')));

        /** @var EnvironmentProjectConfig $config */
        $config = Craft::$app->getProjectConfig();
        $requiredGroups = $config->get('users.require2fa');
        if ($config->get('users.defaultGroup') === $group->uid
            || (is_array($requiredGroups) && in_array($group->uid, $requiredGroups, true))) {
            throw new BadRequestHttpException('This group is referenced by the default group or two-step verification settings. Resolve that reference before deleting it.');
        }

        $config->withGroupChanges(static fn() => Craft::$app->getUserGroups()->deleteGroup($group));
        Craft::$app->getUserPermissions()->reset();
        Craft::$app->getSession()->setNotice(Craft::t('app', 'Group deleted.'));
        return $this->redirect(UrlHelper::cpUrl('environment-user-groups'));
    }

    private function editResponse(UserGroup $group): Response
    {
        return $this->renderTemplate('environment-user-groups/groups/edit', ['group' => $group]);
    }

    private function findGroup(int $id): UserGroup
    {
        $group = Craft::$app->getUserGroups()->getGroupById($id);
        if ($group === null) {
            throw new NotFoundHttpException('User group not found.');
        }
        return $group;
    }

    private function positiveId(mixed $id): int
    {
        $value = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($value === false) {
            throw new BadRequestHttpException('Invalid group ID.');
        }
        return $value;
    }
}
