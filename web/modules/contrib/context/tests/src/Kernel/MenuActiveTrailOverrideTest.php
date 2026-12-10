<?php

namespace Drupal\Tests\context\Kernel;

use Drupal\context_menu_override_test\OtherMenuActiveTrail;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests another module replacing menu.active_trail after Context does.
 *
 * @group context
 */
#[Group('context')]
#[RunTestsInSeparateProcesses]
class MenuActiveTrailOverrideTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'context',
    'context_menu_override_test',
  ];

  /**
   * The other module's class is used, and Context adds nothing it can't use.
   */
  public function testOtherOverride(): void {
    $active_trail = $this->container->get('menu.active_trail');
    $this->assertInstanceOf(OtherMenuActiveTrail::class, $active_trail);
    $this->assertSame(['' => ''], $active_trail->getActiveTrailIds('main'));
  }

}
