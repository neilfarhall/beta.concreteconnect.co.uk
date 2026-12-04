<?php

namespace Drupal\cc_content_import\Plugin\migrate\source;

use Drupal\migrate\Plugin\migrate\source\SqlBase;
use Drupal\migrate\Row;

/**
 * All fields for a configured content bundle, including reference deltas.
 *
 * @MigrateSource(id = "cc_complete_entity")
 */
final class CcCompleteEntity extends SqlBase {
  public function query() {
    $type = $this->configuration['entity_type'];
    $def = \Drupal::entityTypeManager()->getDefinition($type);
    $query = $this->select($def->getDataTable() ?: $def->getBaseTable(), 'e')->fields('e', [$def->getKey('id')]);
    if ($def->getKey('bundle')) {
      $query->condition('e.' . $def->getKey('bundle'), $this->configuration['bundle']);
    }
    if ($def->getDataTable()) {
      $query->condition('e.default_langcode', 1);
    }
    if ($type === 'path_alias') {
      // Live retains aliases for deleted legacy content and accounts. Copy only
      // aliases whose content destination actually exists in the source.
      $query->leftJoin('node', 'n', "n.nid = CAST(SUBSTRING(e.path, 7) AS UNSIGNED) AND e.path = CONCAT('/node/', n.nid)");
      $query->leftJoin('taxonomy_term_data', 't', "t.tid = CAST(SUBSTRING(e.path, 16) AS UNSIGNED) AND e.path = CONCAT('/taxonomy/term/', t.tid)");
      $query->where('(n.nid IS NOT NULL OR t.tid IS NOT NULL)');
    }
    return $query->orderBy('e.' . $def->getKey('id'));
  }

  public function fields() {
    return ['payload' => $this->t('Complete content fields')];
  }

  public function getIds() {
    $def = \Drupal::entityTypeManager()->getDefinition($this->configuration['entity_type']);
    return [$def->getKey('id') => ['type' => 'integer', 'alias' => 'e']];
  }

  public function prepareRow(Row $row) {
    $type = $this->configuration['entity_type'];
    $def = \Drupal::entityTypeManager()->getDefinition($type);
    $row->setSourceProperty('payload', \Drupal::service('cc_content_import.complete')->record($type, (int) $row->getSourceProperty($def->getKey('id'))));
    return parent::prepareRow($row);
  }
}
