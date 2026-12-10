<?php

namespace Drupal\context\Plugin\Condition;

use Drupal\Core\Cache\Cache;

/**
 * Shared helpers for conditions that reference other contexts.
 *
 * Classes using this trait must provide a $contextManager property holding
 * the context.manager service.
 */
trait ContextReferenceTrait {

  /**
   * Gets the contexts that a configured value refers to.
   *
   * @param string $id
   *   A context ID, which may contain "*" wildcards.
   *
   * @return \Drupal\context\ContextInterface[]
   *   The matching contexts. Empty when the ID matches no existing context.
   */
  protected function getReferencedContexts(string $id): array {
    $matches = $this->contextManager->getContext($id);
    if (empty($matches)) {
      return [];
    }
    return is_array($matches) ? $matches : [$matches];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheContexts() {
    $cache_contexts = parent::getCacheContexts();
    $values = array_filter(array_map('trim', explode("\n", $this->configuration['values'])));

    foreach ($values as $id) {
      // Strip out `~` for negated contexts.
      foreach ($this->getReferencedContexts(ltrim($id, '~')) as $context) {
        foreach ($context->getConditions() as $condition) {
          $cache_contexts = Cache::mergeContexts($cache_contexts, $condition->getCacheContexts());
        }
      }
    }

    return $cache_contexts;
  }

}
