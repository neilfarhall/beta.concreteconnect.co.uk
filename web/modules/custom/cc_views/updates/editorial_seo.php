<?php

/**
 * Applies the scoped live editorial SEO fixes without replacing site config.
 */
function cc_views_sync_editorial_seo(): string {
  $manager = \Drupal::entityTypeManager();
  $storage = $manager->getStorage('node');
  $nodes = [];
  foreach ([
    'keep' => '61f49781-b47d-450f-a019-79a29271f35a',
    'duplicate' => 'b773a1c7-6e3f-4eab-9102-b01c3b7acd53',
  ] as $key => $uuid) {
    $matches = $storage->loadByProperties(['uuid' => $uuid]);
    $node = reset($matches);
    if (!$node || $node->bundle() !== 'news_article'
      || $node->label() !== 'Wirtgen paver tackles Austrian projects') {
      throw new \RuntimeException('Expected Wirtgen article missing: ' . $key);
    }
    $nodes[$key] = $node;
  }
  $keep = $nodes['keep'];
  $duplicate = $nodes['duplicate'];
  $text = static function ($node): string {
    $html = $node->get('body')->value;
    foreach ($node->get('field_paragraphs')->referencedEntities() as $paragraph) {
      if ($paragraph->hasField('field_text')) {
        $html .= $paragraph->get('field_text')->value;
      }
    }
    return preg_replace('/\s+/u', ' ', trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5)));
  };
  if (!$keep->isPublished() || $text($keep) !== $text($duplicate)) {
    throw new \RuntimeException('Wirtgen text or publication state differs; review before consolidation.');
  }
  foreach (['submit_news', 'submit_an_event'] as $id) {
    if (!$manager->getStorage('webform')->load($id)) {
      throw new \RuntimeException('Required submission form missing: ' . $id);
    }
  }
  $redirect_storage = $manager->getStorage('redirect');
  $redirects = [
    'news/wirtgen-paver-tackles-austrian-projects-0' => 'entity:node/' . $keep->id(),
    'node/' . $duplicate->id() => 'entity:node/' . $keep->id(),
    'submit-event' => 'internal:/form/submit-an-event',
  ];
  foreach ($redirects as $source => $destination) {
    foreach ($redirect_storage->loadByProperties(['redirect_source__path' => $source]) as $redirect) {
      if ($redirect->get('redirect_redirect')->uri !== $destination
        || (int) $redirect->get('status_code')->value !== 301) {
        throw new \RuntimeException('Conflicting redirect: ' . $source);
      }
    }
  }
  $views = ['views.view.all_news', 'views.view.mg_taxonomy_term', 'views.view.events_listing'];
  foreach ($views as $name) {
    if (\Drupal::config($name)->isNew()) {
      throw new \RuntimeException('Required listing missing: ' . $name);
    }
  }
  $transaction = \Drupal::database()->startTransaction();
  try {
    $tags = [];
    foreach ([$keep, $duplicate] as $node) {
      foreach ($node->get('field_tags') as $item) {
        $tags[$item->target_id] = ['target_id' => $item->target_id];
      }
    }
    $current_tags = array_column($keep->get('field_tags')->getValue(), 'target_id');
    if (array_map('intval', $current_tags) !== array_keys($tags)) {
      $keep->setNewRevision(TRUE);
      $keep->setRevisionLogMessage('Consolidate identical Wirtgen duplicate; retain text and media and combine tags.');
      $keep->set('field_tags', array_values($tags));
      $keep->save();
    }
    if ($duplicate->isPublished()) {
      $duplicate->setNewRevision(TRUE);
      $duplicate->setRevisionLogMessage('Retain duplicate unpublished; preserve old URLs with permanent redirects.');
      $duplicate->setUnpublished();
      $duplicate->save();
    }
    foreach ($redirects as $source => $destination) {
      if (!$redirect_storage->loadByProperties(['redirect_source__path' => $source])) {
        $redirect_storage->create([
          'redirect_source' => ['path' => $source, 'query' => []],
          'redirect_redirect' => ['uri' => $destination],
          'status_code' => 301,
          'language' => 'und',
        ])->save();
      }
    }
    foreach ($views as $name) {
      $config = \Drupal::configFactory()->getEditable($name);
      $data = $config->getRawData();
      $changed = FALSE;
      foreach ($data['display'] as &$display) {
        foreach ($display['display_options']['header'] ?? [] as $key => $area) {
          if (!isset($area['content'])) {
            continue;
          }
          $updated = str_replace(
            ['href="form/submit-news"', 'href="/submit-event"'],
            ['href="/form/submit-news"', 'href="/form/submit-an-event"'],
            $area['content'],
          );
          if ($updated !== $area['content']) {
            $display['display_options']['header'][$key]['content'] = $updated;
            $changed = TRUE;
          }
        }
      }
      unset($display);
      if ($changed) {
        $config->setData($data)->save();
      }
    }
  }
  catch (\Throwable $exception) {
    $transaction->rollBack();
    throw $exception;
  }
  return 'Wirtgen duplicate retained unpublished with redirects and combined tags; submission links corrected.';
}
