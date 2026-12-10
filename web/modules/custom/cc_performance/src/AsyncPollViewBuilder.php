<?php

namespace Drupal\cc_performance;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Url;
use Drupal\poll\PollViewBuilder;

/**
 * Renders embedded polls separately from cacheable public pages.
 */
class AsyncPollViewBuilder extends PollViewBuilder {

  /**
   * {@inheritdoc}
   */
  public function view(EntityInterface $entity, $view_mode = 'full', $langcode = NULL) {
    $route = \Drupal::routeMatch()->getRouteName();
    // Preserve Poll's canonical form, voting POSTs and AJAX callbacks unchanged.
    if (in_array($route, ['entity.poll.canonical', 'cc_performance.poll_widget'], TRUE)) {
      return parent::view($entity, $view_mode, $langcode);
    }

    $access = $entity->access('view', NULL, TRUE);
    $metadata = CacheableMetadata::createFromObject($entity)->addCacheableDependency($access);
    $build = [];
    if ($access->isAllowed()) {
      $entity = $this->entityRepository->getTranslationFromContext($entity, $langcode);
      $build = [
        '#type' => 'container',
        '#attributes' => [
          'class' => ['cc-async-poll'],
          'data-cc-poll' => (string) $entity->id(),
          'data-cc-poll-url' => Url::fromRoute('cc_performance.poll_widget', ['poll' => $entity->id()], ['query' => ['view_mode' => $view_mode]])->toString(),
        ],
        '#attached' => ['library' => ['cc_performance/poll']],
        // This remains available without JavaScript or if the request fails.
        'fallback' => [
          '#type' => 'link',
          '#title' => $this->t('View poll and results'),
          '#url' => $entity->toUrl(),
        ],
      ];
    }
    $metadata->applyTo($build);
    return $build;
  }

}
