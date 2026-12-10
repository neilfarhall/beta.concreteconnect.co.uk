<?php

namespace Drupal\Tests\exif\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the default admin settings functionality.
 */
#[Group('exif')]
#[RunTestsInSeparateProcesses]
class HelperPagesTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Modules to enable.
   *
   * @var array
   */
  protected static $modules = ['node', 'exif', 'datetime', 'media'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Create user with the appropriate admin role.
    $user = $this->createUser(['administer image metadata']);
    $this->drupalLogin($user);
  }

  /**
   * Tests the helper pages.
   */
  public function testHelperPages() {
    // Load the vocabulary helper page.
    $this->drupalGet('admin/config/media/exif/helper/vocabulary');
    $session_assert = $this->assertSession();
    $session_assert->statusCodeEquals(200);
    $session_assert->pageTextContains('The vocabulary "photography metadata" has been created');

    // Confirm that loading the page a second time results in a message.
    $this->drupalGet('admin/config/media/exif/helper/vocabulary');
    $session_assert = $this->assertSession();
    $session_assert->statusCodeEquals(200);
    $session_assert->pageTextContains('The vocabulary "photography metadata" is already created. nothing to do');

    // Load the node helper page.
    // @todo Add an error if the 'datetime' module is not installed.
    $this->drupalGet('admin/config/media/exif/helper/nodetype');
    $session_assert = $this->assertSession();
    $session_assert->statusCodeEquals(200);
    $session_assert->pageTextContains('The node type "Photography" has been fully created');

    // Load the media helper page.
    // @todo Add an error if the 'media' module is not installed.
    $this->drupalGet('admin/config/media/exif/helper/mediatype');
    $session_assert = $this->assertSession();
    $session_assert->statusCodeEquals(200);
    $session_assert->pageTextContains('The media type "Photography" has been fully created');

    // Confirm that loading the page a second time results in a message.
    $this->drupalGet('admin/config/media/exif/helper/mediatype');
    $session_assert = $this->assertSession();
    $session_assert->statusCodeEquals(200);
    $session_assert->pageTextContains('The media type "Photography" already exists');
  }

}
