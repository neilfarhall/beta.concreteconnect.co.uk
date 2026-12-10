<?php

/**
 * @file
 * Post update functions for the Context module.
 */

use Drupal\Core\Config\Entity\ConfigEntityUpdater;
use Drupal\user\RoleInterface;

/**
 * Update node type conditions from node_type to entity_bundle:node.
 */
function context_post_update_update_node_type_conditions() {
  // Leave contexts alone if another module still provides a "node_type"
  // condition plugin: they work, and converting them could disable some.
  if (\Drupal::service('plugin.manager.condition')->hasDefinition('node_type')) {
    return t('A module provides a "node_type" condition plugin, so contexts that use it were not changed.');
  }

  $config_factory = \Drupal::configFactory();
  $updated = [];
  $disabled = [];

  foreach ($config_factory->listAll('context.context.') as $config_name) {
    $config = $config_factory->getEditable($config_name);
    $conditions = $config->get('conditions') ?? [];
    if (!is_array($conditions) || !array_key_exists('node_type', $conditions)) {
      continue;
    }

    $label = $config->get('label') . ' (' . $config->get('name') . ')';

    // Core removed the "node_type" condition plugin, so any context that still
    // uses it breaks every page, including the Context admin UI. It must be
    // removed from every context, even one that can't be converted.
    if (array_key_exists('entity_bundle:node', $conditions)) {
      // A context can't have two "entity_bundle:node" conditions, and merging
      // them isn't equivalent when either is negated. Remove the old condition
      // and disable the context, so it doesn't apply more widely than before.
      // The removed settings are reported so the context can be fixed by hand.
      $old = $conditions['node_type'];
      $removed = (string) t('content types @bundles@negated', [
        '@bundles' => implode(', ', $old['bundles'] ?? []) ?: '(none)',
        '@negated' => empty($old['negate']) ? '' : ' (negated)',
      ]);
      unset($conditions['node_type']);

      // Keep the removed settings on the context, where site builders will
      // see them when they review it.
      $note = (string) t('Disabled by an update: its "Node type" condition was removed (@removed).', [
        '@removed' => $removed,
      ]);
      $description = trim((string) $config->get('description'));

      $config
        ->set('conditions', $conditions)
        ->set('disabled', TRUE)
        ->set('description', $description === '' ? $note : $description . ' ' . $note)
        ->save();

      // Update messages are easy to miss on automated deployments, so also
      // log a warning.
      \Drupal::logger('context')->warning('Context %context was disabled: its "Node type" condition (@removed) was removed because it already has a "Content type" condition. Add the content types to that condition if needed, then enable the context.', [
        '%context' => $label,
        '@removed' => $removed,
      ]);

      $disabled[] = t('@context: @removed', [
        '@context' => $label,
        '@removed' => $removed,
      ]);
      continue;
    }

    // Rebuild the array so the condition keeps its position.
    $new_conditions = [];
    foreach ($conditions as $condition_id => $condition) {
      if ($condition_id === 'node_type') {
        $condition_id = 'entity_bundle:node';
        $condition['id'] = 'entity_bundle:node';
      }
      $new_conditions[$condition_id] = $condition;
    }

    $config->set('conditions', $new_conditions)->save();
    $updated[] = $label;
  }

  $messages = [];
  if ($updated) {
    $messages[] = t('Replaced the "Node type" condition with "Content type" on these contexts: @contexts.', [
      '@contexts' => implode('; ', $updated),
    ]);
  }
  if ($disabled) {
    $messages[] = t('These contexts already had a "Content type" condition, so their "Node type" condition was removed and the context was disabled. Add the removed content types to the "Content type" condition if needed, then enable the context: @contexts.', [
      '@contexts' => implode('; ', $disabled),
    ]);
  }

  return $messages ? implode(' ', $messages) : NULL;
}

/**
 * Moves role dependencies for "administer contexts" from Context UI to Context.
 */
function context_post_update_move_administer_contexts_permission(&$sandbox = NULL) {
  // The permission is now provided by Context, not Context UI. Re-saving a
  // role recalculates its dependencies, so it depends on the right module.
  return \Drupal::classResolver(ConfigEntityUpdater::class)->update($sandbox, 'user_role', function (RoleInterface $role) {
    return $role->hasPermission('administer contexts');
  });
}
