<?php

namespace Drupal\context;

use Drupal\Core\Menu\MenuActiveTrail;

/**
 * Extend the MenuActiveTrail class.
 */
class ContextMenuActiveTrail extends MenuActiveTrail {

  /**
   * The Context module context manager.
   *
   * @var \Drupal\context\ContextManager|null
   */
  protected $contextManager;

  /**
   * Sets the context manager.
   *
   * @param \Drupal\context\ContextManager $context_manager
   *   The Context module context manager.
   */
  public function setContextManager(ContextManager $context_manager): void {
    $this->contextManager = $context_manager;
  }

  /**
   * Gets the context manager.
   *
   * The service definition only changes the class of menu.active_trail, so
   * the context manager is loaded from the container unless it was set.
   *
   * @return \Drupal\context\ContextManager
   *   The Context module context manager.
   */
  protected function getContextManager(): ContextManager {
    // Not injected: a method call on the service definition would break if
    // another module later replaced the class.
    // @phpstan-ignore-next-line globalDrupalDependencyInjection.useDependencyInjection
    return $this->contextManager ??= \Drupal::service('context.manager');
  }

  /**
   * {@inheritdoc}
   *
   * Core caches the active trail per route. Menu reactions can change the
   * active trail on the same route, so the IDs of the active contexts that
   * have a menu reaction are added to the cache ID.
   */
  protected function getCid() {
    if (!isset($this->cid)) {
      $cid = parent::getCid();
      $context_ids = [];
      foreach ($this->getContextManager()->getActiveContexts() as $context) {
        if ($context->hasReaction('menu')) {
          $context_ids[] = $context->id();
        }
      }
      if ($context_ids) {
        sort($context_ids);
        $cid .= ':contexts:' . implode(',', $context_ids);
      }
      $this->cid = $cid;
    }

    return $this->cid;
  }

  /**
   * {@inheritdoc}
   *
   * While context conditions are evaluated, a condition (such as one from
   * Menu Condition) can ask for the active trail. Menu reactions depend on
   * which contexts are active, so they can't apply yet: return core's trail,
   * and don't cache it, so the full trail is built once evaluation ends.
   */
  public function getActiveTrailIds($menu_name) {
    if ($this->getContextManager()->isEvaluating()) {
      return $this->doGetActiveTrailIds($menu_name ?? '');
    }
    return parent::getActiveTrailIds($menu_name);
  }

  /**
   * {@inheritdoc}
   */
  public function getActiveLink($menu_name = NULL) {
    $found = parent::getActiveLink($menu_name);
    if ($this->getContextManager()->isEvaluating()) {
      return $found;
    }

    // Get active reaction of Menu type.
    foreach ($this->getContextManager()->getActiveReactions('menu') as $reaction) {
      $menu_items = $reaction->execute();
      foreach ($menu_items as $menu_link_content) {
        $menu = strtok($menu_link_content, ':');
        if ($menu == $menu_name) {
          $plugin_id = substr($menu_link_content, strlen($menu) + 1);
          // Skip menu roots, such as "main:", which a context created from
          // code or config can store, and links that no longer exist.
          if ($plugin_id === '' || !$this->menuLinkManager->hasDefinition($plugin_id)) {
            continue;
          }
          return $this->menuLinkManager->createInstance($plugin_id);
        }
      }
    }
    return $found;
  }

}
