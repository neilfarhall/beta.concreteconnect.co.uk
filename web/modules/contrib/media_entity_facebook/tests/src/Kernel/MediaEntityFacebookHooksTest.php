<?php

declare(strict_types=1);

namespace Drupal\Tests\media_entity_facebook\Kernel;

use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\media_entity_facebook\Hook\MediaEntityFacebookHooks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the hook implementations of the module.
 */
#[CoversClass(MediaEntityFacebookHooks::class)]
#[Group('media_entity_facebook')]
#[RunTestsInSeparateProcesses]
class MediaEntityFacebookHooksTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'field',
    'file',
    'image',
    'media',
    'media_entity_facebook',
    'system',
    'user',
  ];

  /**
   * Invokes hook_help() of the module.
   */
  protected function invokeHelp(string $route_name): mixed {
    return $this->container->get('module_handler')->invoke('media_entity_facebook', 'help', [
      $route_name,
      $this->createStub(RouteMatchInterface::class),
    ]);
  }

  /**
   * Tests that the help page shows the README.
   */
  public function testHelp(): void {
    $help = $this->invokeHelp('help.page.media_entity_facebook');
    $this->assertIsString($help);
    $this->assertStringStartsWith('<pre># Introduction', $help);
    $this->assertStringContainsString('The Media Entity Facebook module provides the ability to embed facebook', $help);

    $this->assertNull($this->invokeHelp('help.page.media'));
  }

  /**
   * Tests that the hook service gets the optional filter plugin manager.
   */
  public function testOptionalFilterPluginManager(): void {
    $property = new \ReflectionProperty(MediaEntityFacebookHooks::class, 'filterPluginManager');

    $hooks = $this->container->get(MediaEntityFacebookHooks::class);
    $this->assertNull($property->getValue($hooks), 'The filter plugin manager is NULL without the Filter module.');

    $this->enableModules(['filter']);
    $hooks = $this->container->get(MediaEntityFacebookHooks::class);
    $this->assertSame($this->container->get('plugin.manager.filter'), $property->getValue($hooks));

    // Without the Markdown module the README is still shown as plain text.
    $this->assertStringStartsWith('<pre># Introduction', $this->invokeHelp('help.page.media_entity_facebook'));
  }

  /**
   * Tests the theme hook.
   */
  public function testTheme(): void {
    $theme_registry = $this->container->get('theme.registry')->get();
    $this->assertArrayHasKey('media_entity_facebook', $theme_registry);
    $this->assertSame([
      'url' => '',
      'script_attributes' => [],
      'is_iframe' => FALSE,
      'fb_sdk_langcode' => 'en_US',
    ], $theme_registry['media_entity_facebook']['variables']);
  }

}
