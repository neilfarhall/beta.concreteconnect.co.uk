<?php

namespace Drupal\Tests\context\Kernel;

use Drupal\context\Entity\Context;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that each active context is listed once.
 *
 * The contexts are evaluated before the active theme is known, as they are
 * when code asks for the active contexts early in a request, for example in
 * an event subscriber. A "Current theme" condition then makes core negotiate
 * the theme while the contexts are being evaluated. Because a context has a
 * Theme reaction, Context's theme negotiator asks for the active contexts
 * again before the first evaluation has finished.
 *
 * @group context
 */
#[Group('context')]
#[RunTestsInSeparateProcesses]
class ContextManagerActiveContextsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'context',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['system']);
    $this->container->get('theme_installer')->install(['stark']);
    $this->config('system.theme')->set('default', 'stark')->save();

    // A sitewide context with a Theme reaction.
    $context = Context::create([
      'name' => 'theme_reaction',
      'label' => 'Theme reaction',
      'requireAllConditions' => FALSE,
      'disabled' => FALSE,
    ]);
    $context->addReaction([
      'id' => 'theme',
      'theme' => 'stark',
    ]);
    $context->save();
  }

  /**
   * A context with a "Current theme" condition is listed once.
   */
  public function testCurrentThemeCondition(): void {
    $this->createCurrentThemeContext(FALSE);

    $this->assertActiveContexts(['current_theme', 'theme_reaction']);
  }

  /**
   * A disabled context does not make the other contexts be listed twice.
   */
  public function testDisabledCurrentThemeCondition(): void {
    $this->createCurrentThemeContext(TRUE);

    $this->assertActiveContexts(['theme_reaction']);
  }

  /**
   * Creates a context with a "Current theme" condition.
   *
   * @param bool $disabled
   *   Whether the context is disabled.
   */
  protected function createCurrentThemeContext(bool $disabled): void {
    $context = Context::create([
      'name' => 'current_theme',
      'label' => 'Current theme',
      'requireAllConditions' => TRUE,
      'disabled' => $disabled,
    ]);
    $context->addCondition([
      'id' => 'current_theme',
      'theme' => 'stark',
    ]);
    $context->save();
  }

  /**
   * Asserts which contexts are active, each listed once.
   *
   * @param string[] $expected
   *   The IDs of the contexts expected to be active.
   */
  protected function assertActiveContexts(array $expected): void {
    $this->assertFalse($this->container->get('theme.manager')->hasActiveTheme(), 'The active theme is not known yet.');

    $active_contexts = $this->container->get('context.manager')->getActiveContexts();
    $ids = array_map(fn($context) => $context->id(), array_values($active_contexts));

    $this->assertEqualsCanonicalizing($expected, $ids);
  }

}
