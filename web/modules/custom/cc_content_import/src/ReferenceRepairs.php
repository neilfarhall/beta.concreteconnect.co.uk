<?php

namespace Drupal\cc_content_import;

/** Applies reviewed content corrections without guessing missing identities. */
final class ReferenceRepairs {
  private ?array $rules = NULL;

  public function rules(): array {
    return $this->rules ??= json_decode(file_get_contents(dirname(__DIR__) . '/reference_repairs.json'), TRUE, 512, JSON_THROW_ON_ERROR);
  }

  /** Apply only reference fields; preserve the destination's other content. */
  public function apply($entity, array $record, bool $allow_dependency_import = TRUE): array {
    $changes = [];
    $importer = \Drupal::service('cc_content_import.complete');
    foreach ($this->rules() as $rule) {
      if ($rule['entity_type'] !== $record['type'] || !in_array((int) $record['id'], $rule['source_ids'], TRUE)) {
        continue;
      }
      $when = $rule['when'];
      $source_ids = array_map('intval', array_column($record['fields'][$when['field']] ?? [], 'target_id'));
      // Stop applying a legacy correction when an editor fixes its source.
      if (!in_array($when['target_id'], $source_ids, TRUE)) {
        continue;
      }
      foreach ($rule['add'] ?? [] as $field => $source_terms) {
        if (!$entity->hasField($field) || $entity->getFieldDefinition($field)->getSetting('target_type') !== 'taxonomy_term') {
          throw new \RuntimeException("Repair field is not a taxonomy reference: $field");
        }
        $before = $entity->get($field)->getValue();
        $items = $before;
        $ids = array_map('intval', array_column($items, 'target_id'));
        foreach ($source_terms as $source_id) {
          $term_record = $importer->record('taxonomy_term', $source_id);
          $term = $term_record ? $importer->existing($term_record) : NULL;
          if (!$term && $allow_dependency_import && $term_record) { $term = $importer->import('taxonomy_term', $source_id); }
          if (!$term) { throw new \RuntimeException("Migrate the replacement category/tag first: $source_id"); }
          if (!in_array((int) $term->id(), $ids, TRUE)) {
            $items[] = ['target_id' => $term->id()];
            $ids[] = (int) $term->id();
          }
        }
        if ($before !== $items) {
          $entity->set($field, $items);
          $changes[$field] = ['before' => $before, 'after' => $items, 'reason' => $rule['reason']];
        }
      }
      foreach ($rule['remove_empty'] ?? [] as $field => $condition) {
        if (!$entity->hasField($field) || $entity->getFieldDefinition($field)->getSetting('target_type') !== 'paragraph') {
          throw new \RuntimeException("Repair field is not a paragraph reference: $field");
        }
        $map = $importer->map()->get('paragraph:' . $condition['source_id']);
        $current_ids = array_map('intval', array_column($entity->get($field)->getValue(), 'target_id'));
        if ($map && !in_array((int) $map['id'], $current_ids, TRUE)) { continue; }
        $paragraph = $map ? \Drupal::entityTypeManager()->getStorage('paragraph')->load($map['id']) : NULL;
        if (!$paragraph || $paragraph->uuid() !== $map['uuid'] || $paragraph->bundle() !== $condition['bundle']) {
          throw new \RuntimeException('Cannot verify the empty paragraph identity.');
        }
        if (!$paragraph->get($condition['empty_field'])->isEmpty()) {
          continue;
        }
        $before = $entity->get($field)->getValue();
        $items = array_values(array_filter($before, static fn(array $item): bool => (int) $item['target_id'] !== (int) $paragraph->id()));
        if ($before !== $items) {
          $entity->set($field, $items);
          $changes[$field] = ['before' => $before, 'after' => $items, 'reason' => $rule['reason']];
        }
      }
    }
    return $changes;
  }
}
