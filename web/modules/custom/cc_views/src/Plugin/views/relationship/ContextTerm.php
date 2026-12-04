<?php

namespace Drupal\cc_views\Plugin\views\relationship;

use Drupal\views\Plugin\views\relationship\RelationshipPluginBase;
use Drupal\views\Views;

/**
 * Joins the requested category instead of every category on each article.
 *
 * @ViewsRelationship("cc_context_term")
 */
final class ContextTerm extends RelationshipPluginBase {
  public function query() {
    $argument = (string) ($this->view->args[0] ?? '');
    $tid = ctype_digit($argument) ? (int) $argument : 0;
    $join = Views::pluginManager('join')->createInstance('standard', [
      'table' => 'taxonomy_term_field_data',
      'field' => 'tid',
      'left_table' => $this->view->storage->get('base_table'),
      // The formula is an integer literal, never raw request input.
      'left_formula' => sprintf('(%d)', $tid),
      'left_field' => 'nid',
      'type' => 'LEFT',
      'extra' => [['field' => 'default_langcode', 'value' => 1]],
      'adjusted' => TRUE,
    ]);
    $this->alias = $this->query->addRelationship('cc_listing_category', $join, 'taxonomy_term_field_data');
    $data = Views::viewsData()->get('taxonomy_term_field_data');
    if (empty($this->query->options['disable_sql_rewrite']) && !empty($data['table']['base']['access query tag'])) {
      $this->query->addTag($data['table']['base']['access query tag']);
    }
  }
}
