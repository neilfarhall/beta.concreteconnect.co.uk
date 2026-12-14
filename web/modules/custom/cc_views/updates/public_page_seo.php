<?php

/**
 * Syncs the scoped public page headings and descriptions without replacing content.
 */
function cc_views_sync_public_page_seo(): string {
  $manager = \Drupal::entityTypeManager();
  $load = static function (string $type, string $uuid) use ($manager) {
    $matches = $manager->getStorage($type)->loadByProperties(['uuid' => $uuid]);
    $entity = reset($matches);
    if (!$entity) {
      throw new \RuntimeException('Expected public page content missing: ' . $uuid);
    }
    return $entity;
  };
  $about = $load('node', 'a708860c-4362-4afb-9b22-747b37ccab73');
  $advertise = $load('node', '171b49d4-afb3-4b1a-9f21-261ce5f1b099');
  $tv = $load('block_content', '1e6407c4-f024-481d-838d-48d3eb571bcf');
  $about_body = $about->get('body')->getValue();
  $about_html = $about_body[0]['value'] ?? '';
  if (!str_starts_with($about_html, '<h2>About Us</h2>')
    && !str_starts_with($about_html, '<h1 class="h2">About Us</h1>')) {
    throw new \RuntimeException('Unexpected About Us heading; review before changing.');
  }
  $heading_item = NULL;
  foreach ($advertise->get('field_paragraph_types') as $item) {
    if ((int) $item->target_id === 91) {
      $heading_item = $item;
      break;
    }
  }
  $heading = $heading_item?->entity;
  if (!$heading || !$heading->hasField('field_title')
    || !in_array($heading->get('field_title')->value, ['Contact Us', 'Advertise'], TRUE)) {
    throw new \RuntimeException('Unexpected advertising paragraph heading.');
  }
  $tv_body = $tv->get('body')->getValue();
  $tv_html = $tv_body[0]['value'] ?? '';
  $old_tv = '<div class="cc-tv-hero"><img src="/sites/default/files/images/image/ConcreteConnectTV-logo.png" alt="Concrete Connect TV Logo" width="50%" height="50%" loading="lazy"></div>';
  $new_tv = '<div class="cc-tv-hero"><h1 style="font: inherit; margin: 0;"><img src="/sites/default/files/images/image/ConcreteConnectTV-logo.png" alt="Concrete Connect TV" width="50%" height="50%" loading="lazy"></h1></div>';
  if (!in_array($tv_html, [$old_tv, $new_tv], TRUE)) {
    throw new \RuntimeException('Unexpected TV title artwork; review before changing.');
  }
  $metadata = json_decode(file_get_contents(__DIR__ . '/public_page_seo.json'), TRUE, 512, JSON_THROW_ON_ERROR);
  foreach ($metadata['pages'] as $uuid => $page) {
    $path = \Drupal::service('path_alias.manager')->getPathByAlias($page['path']);
    if (!preg_match('@^/(node|taxonomy/term)/(\d+)$@', $path, $match)) {
      throw new \RuntimeException('Public page URL missing: ' . $page['path']);
    }
    $entity = $manager->getStorage($match[1] === 'node' ? 'node' : 'taxonomy_term')->load($match[2]);
    if (!$entity || $entity->uuid() !== $uuid) {
      throw new \RuntimeException('Public page URL points to different content: ' . $page['path']);
    }
  }
  $transaction = \Drupal::database()->startTransaction();
  try {
    if (str_starts_with($about_html, '<h2>About Us</h2>')) {
      $about_body[0]['value'] = preg_replace('@^<h2>About Us</h2>@', '<h1 class="h2">About Us</h1>', $about_html, 1);
      $about->set('body', $about_body);
      $about->setNewRevision(TRUE);
      $about->setRevisionLogMessage('Use the existing About Us title as the primary heading, retaining its size.');
      $about->save();
    }
    if ($heading->get('field_title')->value !== 'Advertise') {
      $heading->set('field_title', 'Advertise');
      $heading->setNewRevision(TRUE);
      $heading->save();
      $heading_item->target_revision_id = $heading->getRevisionId();
      $advertise->setNewRevision(TRUE);
      $advertise->setRevisionLogMessage('Use Advertise as the existing advertising page heading.');
      $advertise->save();
    }
    if ($tv_html === $old_tv) {
      $tv_body[0]['value'] = $new_tv;
      $tv->set('body', $tv_body);
      $tv->setNewRevision(TRUE);
      $tv->setRevisionLogMessage('Identify the existing Concrete Connect TV artwork as the primary heading.');
      $tv->save();
    }
    $config = \Drupal::configFactory()->getEditable('cc_views.public_page_seo');
    foreach ($metadata['pages'] as $uuid => $page) {
      $config->set('pages.' . $uuid, $page);
    }
    if ($config->getRawData() !== $config->getOriginal()) {
      $config->save();
    }
  }
  catch (\Throwable $exception) {
    $transaction->rollBack();
    throw $exception;
  }
  return 'Synced 11 public page descriptions and four primary headings; design and URLs retained.';
}
