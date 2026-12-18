<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_forms\Unit;

use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Session\AccountInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\group\Entity\GroupInterface;
use Drupal\group\GroupMembership;
use Drupal\group\GroupMembershipLoaderInterface;
use Drupal\hel_tpm_forms\Access\ServiceEditorAccessCheck;

/**
 * Tests the service editor route access check.
 *
 * @coversDefaultClass \Drupal\hel_tpm_forms\Access\ServiceEditorAccessCheck
 * @group hel_tpm_forms
 */
class ServiceEditorAccessCheckTest extends UnitTestCase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Access results validate their cache contexts when they are merged.
    $cache_contexts_manager = $this->createMock(CacheContextsManager::class);
    $cache_contexts_manager->method('assertValidTokens')->willReturn(TRUE);
    $container = new ContainerBuilder();
    $container->set('cache_contexts_manager', $cache_contexts_manager);
    \Drupal::setContainer($container);
  }

  /**
   * Tests access with user permissions.
   *
   * @covers ::access
   */
  public function testUserPermissions(): void {
    $access_check = new ServiceEditorAccessCheck();

    $editor = $this->createAccount(['edit own service content']);
    $this->assertTrue($access_check->access($editor)->isAllowed());

    $viewer = $this->createAccount(['access content']);
    $this->assertFalse($access_check->access($viewer)->isAllowed());
  }

  /**
   * Tests access with group permissions.
   *
   * @covers ::access
   */
  public function testGroupPermissions(): void {
    $account = $this->createAccount(['access content']);

    $editor_group = $this->createGroup(['update any group_node:service entity']);
    $access_check = new ServiceEditorAccessCheck($this->createMembershipLoader([$editor_group]));
    $result = $access_check->access($account);
    $this->assertTrue($result->isAllowed());
    $this->assertContains('user.group_permissions', $result->getCacheContexts());

    $member_group = $this->createGroup(['view group_node:service entity']);
    $access_check = new ServiceEditorAccessCheck($this->createMembershipLoader([$member_group]));
    $this->assertFalse($access_check->access($account)->isAllowed());

    $access_check = new ServiceEditorAccessCheck($this->createMembershipLoader([]));
    $this->assertFalse($access_check->access($account)->isAllowed());
  }

  /**
   * Creates a user account with the given permissions.
   *
   * @param string[] $permissions
   *   The permissions.
   *
   * @return \Drupal\Core\Session\AccountInterface
   *   The account.
   */
  private function createAccount(array $permissions): AccountInterface {
    $account = $this->createMock(AccountInterface::class);
    $account->method('hasPermission')
      ->willReturnCallback(static function (string $permission) use ($permissions): bool {
        return in_array($permission, $permissions, TRUE);
      });
    return $account;
  }

  /**
   * Creates a group in which the user has the given permissions.
   *
   * @param string[] $permissions
   *   The group permissions.
   *
   * @return \Drupal\group\Entity\GroupInterface
   *   The group.
   */
  private function createGroup(array $permissions): GroupInterface {
    $group = $this->createMock(GroupInterface::class);
    $group->method('hasPermission')
      ->willReturnCallback(static function (string $permission) use ($permissions): bool {
        return in_array($permission, $permissions, TRUE);
      });
    return $group;
  }

  /**
   * Creates a membership loader that returns memberships in the groups.
   *
   * @param \Drupal\group\Entity\GroupInterface[] $groups
   *   The groups the user is a member of.
   *
   * @return \Drupal\group\GroupMembershipLoaderInterface
   *   The membership loader.
   */
  private function createMembershipLoader(array $groups): GroupMembershipLoaderInterface {
    $memberships = array_map(function (GroupInterface $group): GroupMembership {
      $membership = $this->createMock(GroupMembership::class);
      $membership->method('getGroup')->willReturn($group);
      return $membership;
    }, $groups);

    $loader = $this->createMock(GroupMembershipLoaderInterface::class);
    $loader->method('loadByUser')->willReturn($memberships);
    return $loader;
  }

}
