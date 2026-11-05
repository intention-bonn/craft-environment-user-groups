<?php

namespace intention\environmentusergroups\controllers;

use Craft;
use craft\enums\CmsEdition;
use craft\helpers\UrlHelper;
use craft\models\UserGroup;
use craft\web\Controller;
use intention\environmentusergroups\Plugin;
use intention\environmentusergroups\services\EnvironmentProjectConfig;
use intention\environmentusergroups\services\GroupPermissionPolicy;
use intention\environmentusergroups\services\CreatorAssignment;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/** Permission-controlled native group management, independently of allowAdminChanges. */
class GroupsController extends Controller
{
    public function beforeAction($action): bool
    {
        if (!parent::beforeAction($action)) {
            return false;
        }

        $this->requireCpRequest();
        $this->requirePermission(Plugin::MANAGE_GROUPS);
        Craft::$app->requireEdition(CmsEdition::Pro);
        $config = Craft::$app->getProjectConfig();
        if (!$config instanceof EnvironmentProjectConfig) {
            throw new BadRequestHttpException('Configure EnvironmentProjectConfig in config/app.php for web and CLI before managing groups here.');
        }
        if (!$config->isPreservationEnabled()) {
            throw new ForbiddenHttpException('Environment User Groups must be installed and enabled.');
        }

        return true;
    }

    public function actionIndex(): Response
    {
        return $this->renderTemplate('environment-user-groups/groups/index', [
            'groups' => array_filter(Craft::$app->getUserGroups()->getAllGroups(), fn(UserGroup $group): bool => $this->canManageGroup($group)),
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
        $isNewGroup = $group->id === null;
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
            if ($group->id === null && $permission === 'assignNewUserGroup' && Craft::$app->getUser()->getIsAdmin()) {
                continue;
            }
            if (!is_string($permission) || !$permissionService->validatePermission($permission)) {
                throw new BadRequestHttpException('Unrecognized permission.');
            }
            if (!GroupPermissionPolicy::canAssign($permission, Craft::$app->getUser()->getIsAdmin(), $this->permissionChecker())) {
                throw new ForbiddenHttpException('You cannot assign this permission to a group.');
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
            // Register the newly created group's assignment handle before
            // saving permissions, including the native new-group placeholder.
            $permissionService->reset();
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
        $assignmentGranted = true;
        if ($isNewGroup) {
            $creator = Craft::$app->getUser()->getIdentity();
            $assignmentGranted = (new CreatorAssignment($permissionService, Craft::$app->getDb()))->grant($creator, $group);
        }
        Craft::$app->getSession()->setNotice($assignmentGranted
            ? Craft::t('app', 'Group saved.')
            : 'Group saved. An admin must grant View users and Edit users before you can assign users to this group.');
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
        $isAdmin = Craft::$app->getUser()->getIsAdmin();
        return $this->renderTemplate('environment-user-groups/groups/edit', [
            'group' => $group,
            'permissionGroups' => GroupPermissionPolicy::filterPermissionGroups(
                Craft::$app->getUserPermissions()->getAssignablePermissions(),
                $isAdmin,
                $this->permissionChecker(),
            ),
            'includeGroupPlaceholder' => $isAdmin && $group->id === null,
        ]);
    }

    private function findGroup(int $id): UserGroup
    {
        $group = Craft::$app->getUserGroups()->getGroupById($id);
        if ($group === null) {
            throw new NotFoundHttpException('User group not found.');
        }
        if (!$this->canManageGroup($group)) {
            throw new ForbiddenHttpException('This group contains permissions you cannot manage.');
        }
        return $group;
    }

    private function canManageGroup(UserGroup $group): bool
    {
        return GroupPermissionPolicy::canManageGroup(
            Craft::$app->getUserPermissions()->getPermissionsByGroupId($group->id),
            Craft::$app->getUser()->getIsAdmin(),
            $this->permissionChecker(),
        );
    }

    private function permissionChecker(): callable
    {
        return static fn(string $permission): bool => Craft::$app->getUser()->checkPermission($permission);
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
