<?php

namespace Drupal\context_menu_override_test;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceProviderBase;

/**
 * Replaces the menu active trail class after Context has replaced it.
 */
class ContextMenuOverrideTestServiceProvider extends ServiceProviderBase {

  /**
   * {@inheritdoc}
   */
  public function alter(ContainerBuilder $container) {
    // A lazy service needs a proxy class for its class, so a module that
    // replaces the class must provide one or turn off laziness.
    $container->getDefinition('menu.active_trail')
      ->setClass(OtherMenuActiveTrail::class)
      ->setLazy(FALSE);
  }

}
