<?php

namespace Drupal\cc_content_import\Plugin\migrate\destination;

use Drupal\migrate\Plugin\migrate\destination\DestinationBase;
use Drupal\migrate\Row;

/**
 * Saves content using the complete importer and preserves existing identities.
 *
 * @MigrateDestination(id = "cc_complete_entity")
 */
final class CcCompleteEntity extends DestinationBase {
  private int $imported = 0;
  public function fields() {
    return ['payload' => $this->t('Complete content fields')];
  }

  public function getIds() {
    return ['id' => ['type' => 'integer']];
  }

  public function import(Row $row, array $old_destination_id_values = []) {
    $payload = $row->getDestinationProperty('payload');
    $entity = \Drupal::service('cc_content_import.complete')->import($payload['type'], (int) $payload['id'], TRUE);
    $id = $entity->id();
    if (++$this->imported % 100 === 0) {
      \Drupal::service('cc_content_import.complete')->release();
    }
    return [$id];
  }
}
