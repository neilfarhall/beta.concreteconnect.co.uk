<?php

namespace Drupal\context;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceProviderBase;
use Drupal\Core\Menu\MenuActiveTrail;

/**
 * Alter the service container to use a custom class.
 */
class ContextServiceProvider extends ServiceProviderBase {

  /**
   * {@inheritdoc}
   */
  public function alter(ContainerBuilder $container) {
    // Override the menu active trail with a new class, unless another module
    // has already replaced core's class.
    $definition = $container->getDefinition('menu.active_trail');
    if ($definition->getClass() === MenuActiveTrail::class) {
      // Only the class is changed, so core's constructor arguments are passed
      // unchanged. ContextMenuActiveTrail gets the context manager itself, so
      // a module that later replaces the class isn't left with a method call
      // its class doesn't have.
      $definition->setClass(ContextMenuActiveTrail::class);
    }
  }

}
