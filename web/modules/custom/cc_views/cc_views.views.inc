<?php

/**
 * Implements hook_views_data_alter().
 */
function cc_views_views_data_alter(array &$data): void {
  $data['views']['cc_context_term'] = [
    'title' => t('Current listing category'),
    'help' => t('The taxonomy term from the first contextual argument, joined once per result.'),
    'relationship' => [
      'id' => 'cc_context_term',
      'base' => 'taxonomy_term_field_data',
      'base field' => 'tid',
      'label' => t('Current listing category'),
    ],
  ];
}
