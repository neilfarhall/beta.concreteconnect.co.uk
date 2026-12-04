<?php

namespace Drupal\cc_content_import;

use Drupal\Core\Database\Database;
use Drupal\Core\Field\FieldConfigInterface;

/**
 * Copies live content using UUIDs and the original migration identity maps.
 *
 * Deliberately does not import reader accounts, permissions, Views or layouts.
 * Source connections are opened only during an explicitly invoked import.
 */
final class CompleteContent {
  private array $records = [];
  private array $fields = [];
  private array $done = [];
  private array $busy = [];
  private array $legacy = [];

  public function release(): void {
    if ($this->busy) { throw new \RuntimeException('Cannot release an active dependency import.'); }
    $this->records = $this->done = [];
    \Drupal::service('entity.memory_cache')->deleteAll();
  }

  public function source() {
    return Database::getConnection('default', 'migrate_source');
  }

  public function definition(string $type) {
    return \Drupal::entityTypeManager()->getDefinition($type);
  }

  public function map() {
    return \Drupal::keyValue('cc_content_import.references');
  }

  /** Source entity with all field deltas, including empty field lists. */
  public function record(string $type, int $id): ?array {
    $key = "$type:$id";
    if (array_key_exists($key, $this->records)) {
      return $this->records[$key];
    }
    $def = $this->definition($type);
    $base = $this->source()->select($def->getBaseTable(), 'b')->fields('b')->condition($def->getKey('id'), $id)->execute()->fetchAssoc();
    if (!$base) {
      return $this->records[$key] = NULL;
    }
    if ($def->getDataTable()) {
      $query = $this->source()->select($def->getDataTable(), 'd')->fields('d')->condition($def->getKey('id'), $id);
      if ($this->source()->schema()->fieldExists($def->getDataTable(), 'default_langcode')) {
        $query->condition('default_langcode', 1);
      }
      $base = array_merge($base, $query->execute()->fetchAssoc() ?: []);
    }
    $bundle = $base[$def->getKey('bundle')] ?? $type;
    $defs = \Drupal::service('entity_field.manager')->getFieldDefinitions($type, $bundle);
    $storage = \Drupal::entityTypeManager()->getStorage($type);
    $mapping = $storage->getTableMapping();
    $values = [];
    foreach ($defs as $name => $field) {
      $fs = $field->getFieldStorageDefinition();
      if (!$mapping->requiresDedicatedTableStorage($fs)) {
        continue;
      }
      // Only copy fields actually defined on this source bundle.
      if ($field instanceof FieldConfigInterface && !$this->sourceConfig("field.field.$type.$bundle.$name")) {
        continue;
      }
      $table = $mapping->getDedicatedDataTableName($fs);
      if (!$this->source()->schema()->tableExists($table)) {
        continue;
      }
      $query = $this->source()->select($table, 'f')->fields('f')->condition('entity_id', $id)->condition('deleted', 0)->orderBy('delta');
      if (!empty($base['langcode'])) {
        $query->condition('langcode', $base['langcode']);
      }
      $items = [];
      foreach ($query->execute() as $row) {
        $item = [];
        foreach ($fs->getSchema()['columns'] as $property => $schema) {
          $column = $mapping->getFieldColumnName($fs, $property);
          $value = $row->$column ?? NULL;
          if (!empty($schema['serialize']) && is_string($value)) {
            $value = unserialize($value, ['allowed_classes' => [\Drupal\layout_builder\Section::class, \Drupal\layout_builder\SectionComponent::class]]);
          }
          $item[$property] = $value;
        }
        $items[] = $item;
      }
      $values[$name] = $items;
    }
    return $this->records[$key] = ['type' => $type, 'id' => $id, 'bundle' => $bundle, 'base' => $base, 'fields' => $values];
  }

  public function sourceConfig(string $name): ?array {
    if (!array_key_exists($name, $this->fields)) {
      $raw = $this->source()->select('config', 'c')->fields('c', ['data'])->condition('collection', '')->condition('name', $name)->execute()->fetchField();
      $this->fields[$name] = $raw === FALSE ? NULL : unserialize($raw, ['allowed_classes' => FALSE]);
    }
    return $this->fields[$name];
  }

  /** Find the exact pre-existing identity before considering a numeric ID. */
  public function existing(array $record) {
    ['type' => $type, 'id' => $id, 'bundle' => $bundle, 'base' => $base] = $record;
    $storage = \Drupal::entityTypeManager()->getStorage($type);
    $mapped = $this->map()->get("$type:$id");
    if ($mapped && ($entity = $storage->load($mapped['id']))) {
      if ($entity->uuid() !== $mapped['uuid'] || $entity->bundle() !== $bundle) {
        throw new \RuntimeException("Stored identity collision: $type:$id");
      }
      return $entity;
    }
    $names = match ($type) {
      'node' => ['cc_' . $bundle],
      'media' => ['cc_media_' . $bundle],
      'paragraph' => ['cc_paragraph_' . $bundle],
      'taxonomy_term' => [match ($bundle) {'events' => 'cc_taxonomy_event_type', 'video' => 'cc_taxonomy_video_type', default => 'cc_taxonomy_' . $bundle}],
      'path_alias' => ['cc_path_alias'],
      'file' => ['cc_files'],
      default => [],
    };
    foreach ($names as $name) {
      if (!array_key_exists($name, $this->legacy)) {
        $table = 'migrate_map_' . $name;
        $this->legacy[$name] = \Drupal::database()->schema()->tableExists($table)
          ? \Drupal::database()->select($table, 'm')->fields('m', ['sourceid1', 'destid1'])->execute()->fetchAllKeyed() : [];
      }
      $source_id = $type === 'paragraph' ? $base['revision_id'] : $id;
      $destination = $this->legacy[$name][$source_id] ?? NULL;
      if ($destination && ($entity = $storage->load($destination))) {
        if ($entity->bundle() !== $bundle) {
          throw new \RuntimeException("Legacy map bundle collision: $name:$source_id");
        }
        return $entity;
      }
    }
    $uuid = $base[$this->definition($type)->getKey('uuid')] ?? NULL;
    if ($uuid) {
      $entities = $storage->loadByProperties(['uuid' => $uuid]);
      if ($entities) {
        $entity = reset($entities);
        if ($entity->bundle() !== $bundle) {
          throw new \RuntimeException("UUID bundle collision: $type:$id");
        }
        return $entity;
      }
    }
    return NULL;
  }

  /** Import a complete entity, resolving dependencies before the final save. */
  public function import(string $type, int $id, bool $force = FALSE) {
    $key = "$type:$id";
    if (!$force && isset($this->done[$key])) {
      return $this->done[$key];
    }
    if (isset($this->busy[$key])) {
      if ($entity = $this->busy[$key]) {
        return $entity;
      }
      throw new \RuntimeException("Unresolvable circular dependency at $key");
    }
    if ($type === 'user') {
      return $this->author($id);
    }
    $record = $this->record($type, $id);
    if (!$record) {
      throw new \RuntimeException("Missing live entity $key");
    }
    $entity = $this->existing($record);
    $new = !$entity;
    $previous = $this->map()->get($key);
    if (!$force && $entity && ($previous['fingerprint'] ?? NULL) === hash('sha256', serialize($record))) {
      return $this->done[$key] = $entity;
    }
    $base = $record['base'];
    $def = $this->definition($type);
    if (!$entity) {
      $values = [$def->getKey('bundle') => $record['bundle'], 'langcode' => $base['langcode'] ?? 'en'];
      if ($def->getKey('uuid')) {
        $values[$def->getKey('uuid')] = $base[$def->getKey('uuid')];
      }
      // Retain source IDs only when free; occupied IDs belong to beta content.
      if (!\Drupal::entityTypeManager()->getStorage($type)->load($id)) {
        $values[$def->getKey('id')] = $id;
      }
      $entity = \Drupal::entityTypeManager()->getStorage($type)->create($values);
    }
    $this->busy[$key] = $entity->id() && !$new ? $entity : FALSE;
    try {
      if ($type === 'path_alias') {
        $entity->set('path', $this->path($base['path']));
        $entity->set('alias', $base['alias']);
      }
      // Files have already been migrated, including case-sensitive URI fixes.
      if ($type === 'file') {
        if ($new) {
          throw new \RuntimeException("Run cc_files before importing missing file $id");
        }
        return $this->done[$key] = $entity;
      }
      // Shared blocks are designed locally. Only seed absent dependencies.
      if ($type === 'block_content' && !$new) {
        $this->remember($record, $entity);
        return $this->done[$key] = $entity;
      }
      foreach (['title', 'name', 'info', 'status', 'created', 'changed', 'promote', 'sticky', 'weight', 'description', 'publish_on', 'unpublish_on'] as $field) {
        if ($entity->hasField($field) && array_key_exists($field, $base)) {
          $entity->set($field, $base[$field]);
        }
      }
      if ($type === 'taxonomy_term') {
        $entity->set('description', [['value' => $base['description__value'] ?? '', 'format' => $base['description__format'] ?? NULL]]);
      }
      if ($entity->hasField('uid') && isset($base['uid'])) {
        $entity->setOwnerId($this->author((int) $base['uid'])?->id() ?? 0);
      }
      foreach ($record['fields'] as $name => $items) {
        $field = $entity->getFieldDefinition($name);
        if (!$new && ($field->getType() === 'layout_section' || $name === 'layout_selection' || str_starts_with($name, 'pb_display_'))) {
          continue;
        }
        $entity->set($name, $this->transform($field, $items));
      }
      \Drupal::service('cc_content_import.reference_repairs')->apply($entity, $record);
      // Older jobs store their logo directly; beta renders teaser media.
      if ($type === 'node' && $record['bundle'] === 'job_listing' && !$entity->get('field_image')->isEmpty() && $entity->get('field_teaser_media')->isEmpty()) {
        $image = $entity->get('field_image')->getValue();
        $media_storage = \Drupal::entityTypeManager()->getStorage('media');
        $matches = $media_storage->loadByProperties(['bundle' => 'image', 'field_image.target_id' => $image[0]['target_id']]);
        $media = $matches ? reset($matches) : $media_storage->create(['bundle' => 'image', 'name' => $entity->label() . ' logo', 'uid' => 0, 'status' => 1, 'field_image' => $image]);
        if ($media->isNew()) {
          $media->save();
        }
        $entity->set('field_teaser_media', [['target_id' => $media->id()]]);
      }
      if ($entity->getEntityType()->isRevisionable()) {
        $entity->setNewRevision(FALSE);
      }
      // Keep Drupal from downloading social thumbnails during an import.
      if ($type === 'media') {
        $entity->original = clone $entity;
      }
      if ($entity->hasField('path')) {
        $entity->get('path')->pathauto = 0;
      }
      $entity->save();
      $this->remember($record, $entity);
      $this->busy[$key] = $entity;
      return $this->done[$key] = $entity;
    }
    finally {
      unset($this->busy[$key]);
    }
  }

  private function remember(array $record, $entity): void {
    $value = ['id' => (int) $entity->id(), 'uuid' => $entity->uuid(), 'fingerprint' => hash('sha256', serialize($record))];
    if ($entity->getEntityType()->isRevisionable()) {
      $value['revision_id'] = (int) $entity->getRevisionId();
    }
    $this->map()->set($record['type'] . ':' . $record['id'], $value);
  }

  private function transform($field, array $items): array {
    $target = $field->getSetting('target_type');
    foreach ($items as $delta => &$item) {
      if ($target && is_numeric($item['target_id'] ?? NULL)) {
        $source_id = (int) $item['target_id'];
        if ($source_id === 0) {
          continue;
        }
        if ($target !== 'user' && !$this->record($target, $source_id)) {
          \Drupal::keyValue('cc_content_import.source_gaps')->set($target . ':' . $source_id . ':' . $field->getName(), ['entity_type' => $target, 'source_id' => $source_id, 'field' => $field->getName()]);
          unset($items[$delta]);
          continue;
        }
        \Drupal::keyValue('cc_content_import.source_gaps')->delete($target . ':' . $source_id . ':' . $field->getName());
        $entity = $this->import($target, $source_id);
        $item['target_id'] = $entity?->id() ?? 0;
        if (array_key_exists('target_revision_id', $item)) {
          $record = $this->record($target, $source_id);
          if ((int) $record['base'][$this->definition($target)->getKey('revision')] !== (int) $item['target_revision_id']) {
            throw new \RuntimeException('Historical revision reference requires an explicit revision migration: ' . $target . ':' . $source_id);
          }
          $item['target_revision_id'] = $entity->getRevisionId();
        }
      }
      if ($field->getType() === 'link' && isset($item['uri'])) {
        $item['uri'] = $this->path($item['uri']);
      }
      // Rich-text links retain their destination when an event ID was remapped.
      foreach (['value', 'summary'] as $property) {
        if (is_string($item[$property] ?? NULL) && str_contains($field->getType(), 'text')) {
          $item[$property] = preg_replace_callback('~((?:https?://(?:www\.)?concreteconnect\.co\.uk)?)/(node|taxonomy/term)/([0-9]+)(?=[/#?"\x27<\s]|$)~', function ($m) {
            $type = $m[2] === 'node' ? 'node' : 'taxonomy_term';
            $record = $this->record($type, (int) $m[3]);
            $existing = $record ? $this->existing($record) : NULL;
            return '/' . $m[2] . '/' . ($existing ? $existing->id() : $m[3]);
          }, $item[$property]);
        }
      }
    }
    return array_values($items);
  }

  public function path(string $path): string {
    if (preg_match('~^(internal:|entity:)?/?(node|taxonomy_term|taxonomy/term|media)/([0-9]+)(.*)$~', $path, $m)) {
      $type = in_array($m[2], ['taxonomy_term', 'taxonomy/term'], TRUE) ? 'taxonomy_term' : $m[2];
      $entity = $this->import($type, (int) $m[3]);
      return $m[1] . ($m[1] === 'entity:' ? '' : '/') . $m[2] . '/' . $entity->id() . $m[4];
    }
    return $path;
  }

  /** Public author credits only; never copy live login credentials or roles. */
  public function author(int $id) {
    $key = "user:$id";
    if (array_key_exists($key, $this->done)) {
      return $this->done[$key];
    }
    $storage = \Drupal::entityTypeManager()->getStorage('user');
    if ($id === 0) {
      return $this->done[$key] = $storage->load(0);
    }
    $row = $this->source()->query('SELECT u.uuid,d.name,d.mail FROM {users} u JOIN {users_field_data} d ON d.uid=u.uid WHERE u.uid=:uid AND d.default_langcode=1', [':uid' => $id])->fetchAssoc();
    if (!$row) {
      return $this->done[$key] = $storage->load(0);
    }
    $matches = $storage->loadByProperties(['uuid' => $row['uuid']]);
    if (!$matches && $row['mail']) {
      $matches = $storage->loadByProperties(['mail' => $row['mail']]);
    }
    if ($matches) {
      return $this->done[$key] = reset($matches);
    }
    if ($mapped = $this->map()->get($key)) {
      $user = $storage->load($mapped['id']);
      if (!$user || $user->uuid() !== $mapped['uuid'] || !$user->isBlocked()) {
        throw new \RuntimeException("Author identity collision: $id");
      }
    }
    else {
      $name = 'cc_live_author_' . $id;
      if ($storage->loadByProperties(['name' => $name])) {
        throw new \RuntimeException("Unmapped author profile already exists: $id");
      }
      // Allocate an unused destination ID. A fixed numeric range would collide
      // with future reader registrations once the user sequence reaches it.
      $user = $storage->create(['name' => $name, 'status' => 0, 'mail' => NULL, 'init' => NULL]);
      $public = [];
      foreach (['field_account_name', 'field_first_name', 'field_last_name'] as $field) {
        if ($user->hasField($field) && $this->source()->schema()->tableExists('user__' . $field)) {
          $value = $this->source()->select('user__' . $field, 'f')->fields('f', [$field . '_value'])->condition('entity_id', $id)->condition('deleted', 0)->execute()->fetchField();
          if ($value !== FALSE) {
            $user->set($field, $value);
            $public[$field] = $user->get($field)->getValue();
          }
        }
      }
      if ($user->hasField('field_account_name') && $user->get('field_account_name')->isEmpty()) {
        $label = str_contains($row['name'], '@') ? strstr($row['name'], '@', TRUE) : $row['name'];
        $user->set('field_account_name', $label);
        $public['field_account_name'] = $user->get('field_account_name')->getValue();
      }
      $user->save();
      $this->map()->set($key, ['id' => (int) $user->id(), 'uuid' => $user->uuid(), 'public_fields' => $public]);
    }
    return $this->done[$key] = $user;
  }
}
