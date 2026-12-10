<?php

declare(strict_types=1);

namespace Drupal\Tests\context\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\Role;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the permissions Context provides.
 */
#[Group('context')]
#[RunTestsInSeparateProcesses]
class ContextPermissionsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'context',
  ];

  /**
   * Tests that Context, not Context UI, provides its admin permission.
   */
  public function testAdministerContextsPermission(): void {
    $permissions = $this->container->get('user.permissions')->getPermissions();
    $this->assertArrayHasKey('administer contexts', $permissions);
    $this->assertSame('context', $permissions['administer contexts']['provider']);

    // The permission is the Context entity type's admin permission.
    $entity_type = $this->container->get('entity_type.manager')->getDefinition('context');
    $this->assertSame('administer contexts', $entity_type->getAdminPermission());

    // A role granted the permission depends on Context.
    $role = Role::create(['id' => 'context_admin', 'label' => 'Context admin']);
    $role->grantPermission('administer contexts');
    $role->save();
    $this->assertContains('context', $role->getDependencies()['module']);
  }

  /**
   * Tests that the post-update moves role dependencies to Context.
   */
  public function testMoveAdministerContextsPermissionUpdate(): void {
    // A role saved while Context UI provided the permission.
    $this->config('user.role.context_admin')->setData([
      'uuid' => '3f6b1c52-8a0e-4d6b-9a57-2c1e5f7d9b40',
      'langcode' => 'en',
      'status' => TRUE,
      'dependencies' => ['module' => ['context_ui']],
      'id' => 'context_admin',
      'label' => 'Context admin',
      'weight' => 2,
      'is_admin' => FALSE,
      'permissions' => ['administer contexts'],
    ])->save();

    $this->container->get('module_handler')->loadInclude('context', 'php', 'context.post_update');
    $sandbox = [];
    do {
      context_post_update_move_administer_contexts_permission($sandbox);
    } while ($sandbox['#finished'] < 1);

    $dependencies = $this->config('user.role.context_admin')->get('dependencies.module');
    $this->assertSame(['context'], $dependencies);
    $this->assertSame(['administer contexts'], $this->config('user.role.context_admin')->get('permissions'));
  }

}
