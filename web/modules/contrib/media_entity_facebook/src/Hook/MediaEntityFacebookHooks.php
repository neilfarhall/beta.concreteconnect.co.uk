<?php

namespace Drupal\media_entity_facebook\Hook;

use Drupal\Component\Plugin\PluginManagerInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Hook implementations for media_entity_facebook.
 */
class MediaEntityFacebookHooks {

  public function __construct(
    protected ModuleHandlerInterface $moduleHandler,
    protected ConfigFactoryInterface $configFactory,
    #[Autowire(service: 'extension.list.module')]
    protected ModuleExtensionList $moduleExtensionList,
    // The Filter module is optional, so the filter plugin manager may be
    // missing.
    #[Autowire(service: 'plugin.manager.filter')]
    protected ?PluginManagerInterface $filterPluginManager = NULL,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): ?string {
    if ($route_name !== 'help.page.media_entity_facebook') {
      return NULL;
    }

    $text = file_get_contents($this->moduleExtensionList->getPath('media_entity_facebook') . '/README.md');
    if (!$this->filterPluginManager || !$this->moduleHandler->moduleExists('markdown')) {
      return '<pre>' . $text . '</pre>';
    }

    // Use the Markdown filter to render the README.
    $settings = $this->configFactory->get('markdown.settings')->getRawData();
    $filter = $this->filterPluginManager->createInstance('markdown', ['settings' => $settings]);
    return (string) $filter->process($text, 'en');
  }

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'media_entity_facebook' => [
        'variables' => [
          'url' => '',
          'script_attributes' => [],
          'is_iframe' => FALSE,
          'fb_sdk_langcode' => 'en_US',
        ],
      ],
    ];
  }

}
