<?php

declare(strict_types=1);

namespace Drupal\Tests\mini_layouts\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\mini_layouts\Entity\MiniLayout;
use Drupal\mini_layouts\Entity\MiniLayoutAccessControlHandler;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the mini layout entity access handler.
 *
 * @group mini_layouts
 */
#[CoversClass(MiniLayoutAccessControlHandler::class)]
#[Group('mini_layouts')]
#[RunTestsInSeparateProcesses]
class MiniLayoutAccessControlHandlerTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'block',
    'contextual',
    'layout_builder',
    'layout_discovery',
    'mini_layouts',
    'system',
    'user',
  ];

  /**
   * The mini layout under test.
   */
  protected MiniLayout $miniLayout;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');

    // Use up user 1 so that the test users are not the super user.
    $this->createUser();

    $this->miniLayout = MiniLayout::create([
      'id' => 'test',
      'admin_label' => 'Test',
      'category' => 'Test',
      'required_context' => [],
      'sections' => [],
    ]);
    $this->miniLayout->save();
  }

  /**
   * Tests access for each operation and permission.
   */
  public function testAccess(): void {
    $no_permission = $this->createUser();
    $access = $this->createUser(['access content']);
    $admin = $this->createUser(['administer mini layouts']);

    $expected = [
      'view' => [
        'no permission' => [$no_permission, FALSE],
        'access content' => [$access, TRUE],
        'administer mini layouts' => [$admin, TRUE],
      ],
      'update' => [
        'no permission' => [$no_permission, FALSE],
        'access content' => [$access, FALSE],
        'administer mini layouts' => [$admin, TRUE],
      ],
      'delete' => [
        'no permission' => [$no_permission, FALSE],
        'access content' => [$access, FALSE],
        'administer mini layouts' => [$admin, TRUE],
      ],
    ];

    foreach ($expected as $operation => $cases) {
      foreach ($cases as $label => [$account, $allowed]) {
        /** @var \Drupal\Core\Access\AccessResult $result */
        $result = $this->miniLayout->access($operation, $account, TRUE);
        $message = "'$operation' with $label";
        $this->assertSame($allowed, $result->isAllowed(), $message);
        $this->assertContains('user.permissions', $result->getCacheContexts(), $message);
      }
    }
  }

}
