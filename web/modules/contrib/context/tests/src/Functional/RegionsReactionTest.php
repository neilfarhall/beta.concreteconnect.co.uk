<?php

declare(strict_types=1);

namespace Drupal\Tests\context\Functional;

use Drupal\Tests\BrowserTestBase;
use Drupal\context\Entity\Context;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the regions reaction.
 *
 * @group context
 */
#[Group('context')]
#[RunTestsInSeparateProcesses]
class RegionsReactionTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['block', 'context'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Tests disabling a region of the theme set by the theme reaction.
   */
  public function testRegionsInThemeReactionTheme(): void {
    /** @var \Drupal\Core\Extension\ThemeInstallerInterface $theme_installer */
    $theme_installer = \Drupal::service('theme_installer');

    $theme_installer->install(['claro']);
    $this->drupalPlaceBlock('system_powered_by_block', ['theme' => 'claro', 'region' => 'help']);

    $context = Context::create([
      'name' => 'claro_theme',
      'label' => 'Claro theme',
    ]);
    $context->addReaction(['id' => 'theme', 'theme' => 'claro']);
    $context->save();

    // The theme reaction makes Claro the active theme, so the block placed in
    // its Help region is displayed.
    $this->drupalGet('<front>');
    $this->assertSession()->responseContains('core/themes/claro/');
    $this->assertSession()->pageTextContains('Powered by Drupal');

    $context->addReaction(['id' => 'regions', 'regions' => ['claro' => ['help']]]);
    $context->save();

    // Disabling the Help region of Claro removes the block.
    $this->drupalGet('<front>');
    $this->assertSession()->responseContains('core/themes/claro/');
    $this->assertSession()->pageTextNotContains('Powered by Drupal');
  }

}
