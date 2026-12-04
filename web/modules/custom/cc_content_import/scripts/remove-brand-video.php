<?php

/**
 * Remove the unused brand video field and obsolete display references.
 *
 * Run through Drush. A private settings backup is created before any changes.
 * Refuses removal when current content or revisions contain field values.
 */
if (PHP_SAPI !== 'cli') {
  http_response_code(404);
  exit;
}
$storage = \Drupal::service('config.storage');
$affected = [];
foreach ($storage->listAll() as $name) {
  $data = $storage->read($name);
  if (str_contains(serialize($data), 'field_brand_video')) {
    $affected[$name] = $data;
  }
}
$kv = \Drupal::keyValue('entity.definitions.bundle_field_map');
$map = $kv->get('node');
$unrelated = [];
foreach ($storage->listAll() as $name) {
  if (!isset($affected[$name])) {
    $unrelated[$name] = hash('sha256', serialize($storage->read($name)));
  }
}
$backup = ['config' => $affected, 'node_bundle_field_map' => $map];
$path = tempnam(sys_get_temp_dir(), 'brand-video-before-removal-');
chmod($path, 0600);
file_put_contents($path, json_encode($backup, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
print 'Settings backup: ' . $path . PHP_EOL;
$db = \Drupal::database();
foreach (['node__field_brand_video', 'node_revision__field_brand_video'] as $table) {
  if ($db->schema()->tableExists($table) && $db->select($table, 'f')->countQuery()->execute()->fetchField()) {
    throw new \RuntimeException('Brand video has values; refusing to remove content.');
  }
}
// Remove stale bundle map entries before using the field entity API.
foreach (($map['field_brand_video']['bundles'] ?? []) as $bundle) {
  if (!$storage->exists('field.field.node.' . $bundle . '.field_brand_video')) {
    unset($map['field_brand_video']['bundles'][$bundle]);
  }
}
$kv->set('node', $map);
\Drupal::service('entity_field.manager')->clearCachedFieldDefinitions();
foreach ($storage->listAll('field.field.node.') as $name) {
  if (str_ends_with($name, '.field_brand_video')) {
    $field = \Drupal\field\Entity\FieldConfig::load(substr($name, strlen('field.field.')));
    $field->delete();
  }
}
$field_storage = \Drupal\field\Entity\FieldStorageConfig::load('node.field_brand_video');
if ($field_storage) {
  $field_storage->delete();
}
// Clean up obsolete hidden entries, field groups and Layout Builder blocks.
$clean = function (array $data) use (&$clean): array {
  $list = array_is_list($data);
  foreach ($data as $key => $value) {
    $remove = is_string($key) && str_contains($key, 'field_brand_video');
    $remove = $remove || (is_string($value) && ($value === 'field_brand_video' || preg_match('/^(field\.(field|storage)\.|field_block:).*field_brand_video$/', $value)));
    if (is_array($value) && isset($value['configuration']['id']) && str_ends_with($value['configuration']['id'], ':field_brand_video')) {
      $remove = TRUE;
    }
    if ($remove) {
      unset($data[$key]);
    }
    elseif (is_array($value)) {
      $data[$key] = $clean($value);
    }
  }
  return $list ? array_values($data) : $data;
};
$changed = [];
foreach (array_keys($affected) as $name) {
  if (!str_starts_with($name, 'core.entity_view_display.') && !str_starts_with($name, 'core.entity_form_display.')) {
    continue;
  }
  $data = $storage->read($name);
  if ($data && str_contains(serialize($data), 'field_brand_video')) {
    \Drupal::configFactory()->getEditable($name)->setData($clean($data))->save();
    $changed[] = $name;
  }
}
$map = $kv->get('node');
unset($map['field_brand_video']);
$kv->set('node', $map);
\Drupal::service('entity_field.manager')->clearCachedFieldDefinitions();
$remaining = [];
foreach ($storage->listAll() as $name) {
  if (str_contains(serialize($storage->read($name)), 'field_brand_video')) {
    $remaining[] = $name;
  }
}
if ($remaining) {
  throw new \RuntimeException('Remaining active references: ' . implode(', ', $remaining));
}
foreach ($unrelated as $name => $hash) {
  if ($hash !== hash('sha256', serialize($storage->read($name)))) {
    throw new \RuntimeException('Unrelated configuration changed: ' . $name);
  }
}
print json_encode(['unrelated_configurations_unchanged' => count($unrelated), 'backed_up_configurations' => count($affected), 'cleaned_remaining_displays' => count($changed), 'remaining_active_references' => $remaining], JSON_PRETTY_PRINT) . PHP_EOL;
