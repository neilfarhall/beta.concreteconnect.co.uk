<?php

namespace Drupal\context_manager_test\Plugin\Condition;

use Drupal\Core\Condition\Attribute\Condition;
use Drupal\Core\Condition\ConditionPluginBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Asks whether a context is active while the conditions are being evaluated.
 *
 * Code that runs during evaluation, like this condition, must not ask for the
 * active contexts, because they aren't known yet.
 */
#[Condition(
  id: 'context_manager_test_reentrant',
  label: new TranslatableMarkup('Asks for the active contexts'),
)]
class Reentrant extends ConditionPluginBase {

  /**
   * The exception thrown when the condition asked for the active contexts.
   *
   * @var \Throwable|null
   */
  public static ?\Throwable $exception = NULL;

  /**
   * How deeply evaluate() calls are nested.
   *
   * Lets a test fail with an exception, instead of running out of memory,
   * if evaluating the condition evaluates it again.
   *
   * @var int
   */
  protected static int $depth = 0;

  /**
   * {@inheritdoc}
   */
  public function evaluate() {
    if (static::$depth > 5) {
      throw new \RuntimeException('The condition was evaluated recursively.');
    }
    static::$depth++;
    try {
      // @phpstan-ignore-next-line globalDrupalDependencyInjection.useDependencyInjection
      \Drupal::service('context.manager')->isActiveContext('any');
    }
    catch (\LogicException $e) {
      static::$exception = $e;
    }
    finally {
      static::$depth--;
    }
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function summary() {
    return $this->t('Asks whether a context is active.');
  }

}
