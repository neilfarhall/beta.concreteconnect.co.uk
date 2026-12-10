<?php

namespace Drupal\node_access_rebuild_progressive\Hook;

use Drupal\node\NodeAccessRebuild;
use Drupal\Component\Utility\DeprecationHelper;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for node_access_rebuild_progressive.
 */
class NodeAccessRebuildProgressiveHooks {

  /**
   * Implements hook_cron().
   */
  #[Hook('cron')]
  public static function cron(): void {
    $config = \Drupal::config('node_access_rebuild_progressive.settings');
    // Not enabled on cron, nothing to do.
    if (!$config->get('cron')) {
      return;
    }
    // Trigger the processing.
    if (DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.4.0', fn() => \Drupal::service(NodeAccessRebuild::class)->needsRebuild(), fn() => node_access_needs_rebuild())) {
      node_access_rebuild_progressive_trigger();
    }
    // Process a batch of nodes if needed.
    if (\Drupal::state()->get('node_access_rebuild_progressive.current') > 0) {
      node_access_rebuild_progressive_process_cron();
    }
  }

  /**
   * Implements hook_form_FORM_ID_alter().
   *
   * {@inheritdoc}
   */
  #[Hook('form_node_configure_rebuild_confirm_alter')]
  public static function formNodeConfigureRebuildConfirmAlter(&$form): void {
    $config = \Drupal::config('node_access_rebuild_progressive.settings');
    $form['description']['#markup'] = '<p>This form has been disabled by the node_access_rebuild_progressive module.</p>';
    $form['description']['#markup'] .= '<p>You can manually rebuild the permissions using Drush: <strong>drush node-access-rebuild-progressive</strong>.</p>';
    $form['description']['#markup'] .= '<p>To resume an interrupted rebuild, use: <strong>drush node-access-rebuild-progressive --resume</strong>.</p>';
    if ($config->get('cron')) {
      $form['description']['#markup'] .= '<p>Else they will be rebuilt incrementally during Drupal cron run.</p>';
    }
    $form['#disabled'] = TRUE;
  }

}
