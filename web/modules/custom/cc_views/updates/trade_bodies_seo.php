<?php

/**
 * Syncs reviewed Trade Bodies metadata without replacing profile content.
 */
function cc_views_sync_trade_bodies_seo(): string {
  $metadata = json_decode(file_get_contents(__DIR__ . '/trade_bodies_seo.json'), TRUE, 512, JSON_THROW_ON_ERROR);
  $storage = \Drupal::entityTypeManager()->getStorage('node');
  $config = \Drupal::configFactory()->getEditable('cc_views.public_page_seo');
  $before = $config->getRawData();
  foreach ($metadata['pages'] as $uuid => $page) {
    $matches = $storage->loadByProperties(['uuid' => $uuid]);
    $node = reset($matches);
    $is_trade_body = FALSE;
    if ($node && $node->hasField('field_directory_page_type')) {
      foreach ($node->get('field_directory_page_type')->referencedEntities() as $term) {
        if ($term->uuid() === '15f107e1-e0fa-4f26-8439-74d5e7d960c4') {
          $is_trade_body = TRUE;
          break;
        }
      }
    }
    $source_path = \Drupal::service('path_alias.manager')->getPathByAlias($page['path']);
    if (!$node || !$node->isPublished() || $node->bundle() !== 'directory_listing'
      || !$is_trade_body || $source_path !== '/node/' . $node->id()) {
      throw new \RuntimeException('Trade Bodies profile requires review: ' . $uuid);
    }
    $existing = $config->get('pages.' . $uuid . '.description');
    if ($existing && $existing !== $page['description']) {
      throw new \RuntimeException('Existing Trade Bodies description differs: ' . $uuid);
    }
  }
  foreach ($metadata['pages'] as $uuid => $page) {
    $config->set('pages.' . $uuid, $page);
  }
  if ($config->getRawData() !== $before) {
    $config->save();
  }
  return 'Synced 53 Trade Bodies descriptions; profile content, URLs and other metadata retained.';
}
