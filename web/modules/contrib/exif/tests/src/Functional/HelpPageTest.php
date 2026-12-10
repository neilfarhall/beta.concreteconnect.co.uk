<?php

namespace Drupal\Tests\exif\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the custom help page functionality.
 */
#[Group('exif')]
#[RunTestsInSeparateProcesses]
class HelpPageTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Modules to enable.
   *
   * @var array
   */
  protected static $modules = ['node', 'exif', 'help'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Create user with the appropriate admin role.
    $user = $this->createUser(['access help pages']);
    $this->drupalLogin($user);
  }

  /**
   * Test the help pages.
   */
  public function testHelpPage() {
    $this->drupalGet('admin/help/exif');
    $session_assert = $this->assertSession();
    $session_assert->statusCodeEquals(200);
  }

}
