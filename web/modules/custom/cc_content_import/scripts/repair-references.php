<?php

// Run through Drush with migrate_source configured. Preview is the default.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$apply = getenv('CC_APPLY_REFERENCE_REPAIRS') === '1';
$importer = \Drupal::service('cc_content_import.complete');
$repairs = \Drupal::service('cc_content_import.reference_repairs');
$ids = [];
foreach ($repairs->rules() as $rule) {
  foreach ($rule['source_ids'] as $id) { $ids[$id] = $id; }
}
$report = ['mode' => $apply ? 'apply' : 'preview', 'changed_nodes' => [], 'unchanged_nodes' => []];
foreach ($ids as $id) {
  $record = $importer->record('node', $id);
  $node = $record ? $importer->existing($record) : NULL;
  if (!$node) { throw new \RuntimeException("Cannot locate the imported node $id"); }
  $node = clone $node;
  $changes = $repairs->apply($node, $record, $apply);
  if (!$changes) { $report['unchanged_nodes'][] = $id; continue; }
  $report['changed_nodes'][$id] = ['destination_id' => (int) $node->id(), 'title' => $node->label(), 'published' => $node->isPublished(), 'fields' => $changes];
  if ($apply) {
    $node->get('path')->pathauto = 0;
    $node->setNewRevision(FALSE);
    $node->setSyncing(TRUE);
    $node->save();
  }
}
print json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
