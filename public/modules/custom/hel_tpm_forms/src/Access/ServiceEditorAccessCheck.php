<?php

declare(strict_types=1);

namespace Drupal\hel_tpm_forms\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Routing\Access\AccessInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\group\GroupMembershipLoaderInterface;

/**
 * Allows access to users who can create or edit services.
 *
 * Service edit rights come from user permissions (e.g. the editor role) or
 * from group permissions in the user's organisations (e.g. the organisation
 * editor group role).
 *
 * Used with the route requirement "_hel_tpm_forms_service_editor_access".
 */
final class ServiceEditorAccessCheck implements AccessInterface {

  /**
   * User permissions that let the user create or edit services.
   */
  private const USER_PERMISSIONS = [
    'create service content',
    'edit any service content',
    'edit own service content',
  ];

  /**
   * Group permissions that let the user create or edit services.
   */
  private const GROUP_PERMISSIONS = [
    'create group_node:service entity',
    'update any group_node:service entity',
    'update own group_node:service entity',
  ];

  /**
   * Constructs a ServiceEditorAccessCheck object.
   *
   * @param \Drupal\group\GroupMembershipLoaderInterface|null $groupMembershipLoader
   *   The group membership loader, or NULL when the group module is not
   *   installed.
   */
  public function __construct(
    private readonly ?GroupMembershipLoaderInterface $groupMembershipLoader = NULL,
  ) {}

  /**
   * Checks whether the user can create or edit services.
   *
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The user account.
   *
   * @return \Drupal\Core\Access\AccessResultInterface
   *   The access result.
   */
  public function access(AccountInterface $account): AccessResultInterface {
    $user_permission_access = AccessResult::allowedIfHasPermissions($account, self::USER_PERMISSIONS, 'OR');
    if ($user_permission_access->isAllowed()) {
      return $user_permission_access;
    }
    return $user_permission_access->orIf($this->groupPermissionAccess($account));
  }

  /**
   * Checks the service permissions in the user's groups.
   *
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The user account.
   *
   * @return \Drupal\Core\Access\AccessResultInterface
   *   Allowed if any of the user's groups lets the user create or edit
   *   services, otherwise neutral.
   */
  private function groupPermissionAccess(AccountInterface $account): AccessResultInterface {
    if ($this->groupMembershipLoader === NULL) {
      return AccessResult::neutral();
    }

    foreach ($this->groupMembershipLoader->loadByUser($account) as $membership) {
      $group = $membership->getGroup();
      foreach (self::GROUP_PERMISSIONS as $permission) {
        if ($group->hasPermission($permission, $account)) {
          return AccessResult::allowed()->addCacheContexts(['user.group_permissions']);
        }
      }
    }

    return AccessResult::neutral()->addCacheContexts(['user.group_permissions']);
  }

}
