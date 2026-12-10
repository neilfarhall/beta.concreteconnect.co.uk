<?php

/**
 * @file
 * Defines a node access rebuild command.
 */

use Consolidation\AnnotatedCommand\CommandResult;

/**
 * Implements hook_drush_command().
 *
 * {@inheritdoc}
 */
function node_access_rebuild_progressive_drush_command(): array {

  $items['node-access-rebuild-progressive'] = [
    'description' => "Fully rebuild node access.",
    'callback' => 'drush_node_access_rebuild_progressive_rebuild',
    'options' => [
      'resume' => 'Resume from the last processed position instead of starting fresh',
      'bundle' => 'Comma-separated list of content types to rebuild (e.g., article,page). If not specified, all content types will be rebuilt.',
    ],
  ];
  return $items;
}

/**
 * Rebuilds the node access grants table.
 */
function drush_node_access_rebuild_progressive_rebuild(): CommandResult {
  $resume = drush_get_option('resume') ?: FALSE;
  $bundle_option = drush_get_option('bundle');
  $bundles = [];
  if (!empty($bundle_option)) {
    $bundles = array_map('trim', explode(',', $bundle_option));
  }
  return _drush_node_access_rebuild_progressive_rebuild(NULL, $resume, $bundles);
}
