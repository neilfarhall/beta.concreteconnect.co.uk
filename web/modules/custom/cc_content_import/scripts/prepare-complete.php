<?php

/**
 * Run with drush php:script after configuring migrate_source to a live snapshot.
 * Adds missing fields and migrations only. Never imports Views/site settings.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\migrate_plus\Entity\Migration;
use Drupal\migrate_plus\Entity\MigrationGroup;

$importer = \Drupal::service('cc_content_import.complete');
$source = $importer->source();
$manager = \Drupal::entityTypeManager();
$types = ['taxonomy_term', 'block_content', 'media', 'paragraph', 'node'];
foreach ($types as $type) {
  $def = $manager->getDefinition($type);
  $bundles = $source->select($def->getDataTable(), 'e')->fields('e', [$def->getKey('bundle')])->distinct()->execute()->fetchCol();
  foreach ($bundles as $bundle) {
    if (!isset(\Drupal::service('entity_type.bundle.info')->getBundleInfo($type)[$bundle])) {
      $bundle_type = $def->getBundleEntityType();
      $bundle_def = $manager->getDefinition($bundle_type);
      $config = $importer->sourceConfig($bundle_def->getConfigPrefix() . '.' . $bundle);
      if (!$config) {
        throw new \RuntimeException("Missing source bundle configuration $type:$bundle");
      }
      unset($config['uuid'], $config['_core']);
      $manager->getStorage($bundle_type)->create($config)->save();
      print "Added bundle $type:$bundle\n";
    }
    foreach ($source->select('config', 'c')->fields('c', ['name'])->condition('collection', '')->condition('name', $source->escapeLike("field.field.$type.$bundle.") . '%', 'LIKE')->execute()->fetchCol() as $name) {
      $field = $importer->sourceConfig($name);
      $field_name = $field['field_name'];
      if (!FieldConfig::load("$type.$bundle.$field_name")) {
        $table = $type . '__' . $field_name;
        if (!$source->schema()->tableExists($table) || !$source->select($table, 'f')->condition('bundle', $bundle)->condition('deleted', 0)->countQuery()->execute()->fetchField()) {
          continue;
        }
      }
      $storage_id = "$type." . $field['field_name'];
      $storage_config = $importer->sourceConfig('field.storage.' . $storage_id);
      if (!$storage = FieldStorageConfig::load($storage_id)) {
        unset($storage_config['uuid'], $storage_config['_core']);
        FieldStorageConfig::create($storage_config)->save();
      }
      elseif ($storage->getType() !== $storage_config['type']) {
        throw new \RuntimeException("Field type mismatch: $storage_id");
      }
      if (!FieldConfig::load("$type.$bundle." . $field['field_name'])) {
        unset($field['uuid'], $field['_core']);
        FieldConfig::create($field)->save();
        print "Added $name\n";
      }
    }
  }
}
\Drupal::service('entity_field.manager')->clearCachedFieldDefinitions();
if (!MigrationGroup::load('cc_full')) {
  MigrationGroup::create(['id' => 'cc_full', 'label' => 'Complete live content', 'description' => 'Content refresh preserving local layouts and reader accounts.'])->save();
}
foreach (array_merge($types, ['path_alias']) as $type) {
  $def = $manager->getDefinition($type);
  $bundles = $def->getKey('bundle')
    ? $source->select($def->getDataTable(), 'e')->fields('e', [$def->getKey('bundle')])->distinct()->execute()->fetchCol() : [$type];
  foreach ($bundles as $bundle) {
    $id = 'cc_full_' . $type . '_' . $bundle;
    $values = [
      'id' => $id, 'label' => "Live $type: $bundle", 'migration_group' => 'cc_full',
      'source' => ['plugin' => 'cc_complete_entity', 'key' => 'migrate_source', 'entity_type' => $type, 'bundle' => $bundle, 'track_changes' => TRUE],
      'process' => ['payload' => 'payload'], 'destination' => ['plugin' => 'cc_complete_entity'],
      'migration_dependencies' => ['required' => [], 'optional' => []],
    ];
    if (!Migration::load($id)) {
      Migration::create($values)->save();
      print "Added $id\n";
    }
  }
}
\Drupal::service('plugin.manager.migration')->clearCachedDefinitions();
print "Complete content migrations are ready.\n";
