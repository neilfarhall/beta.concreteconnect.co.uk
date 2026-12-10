<?php

namespace Drupal\mini_layouts\Hook;

use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for mini_layouts.
 */
class MiniLayoutsHooks {
  use StringTranslationTrait;

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help($route_name, RouteMatchInterface $route_match) {
    switch ($route_name) {
      case 'help.page.mini_layouts':
        $output = '';
        $output .= '<h3>' . $this->t('About') . '</h3>';
        $output .= '<p>' . $this->t('Mini layouts is a spiritual successor to "Mini Panels" for Drupal 8 built on the core Layout Builder module.') . '</p>';
        $output .= '<p>' . $this->t('Mini layouts allows administrators to define blocks that contain other blocks arranged using a layout.') . '</p>';
        // Add a link to the Drupal.org project.
        $output .= '<p>';
        $output .= $this->t('Visit the <a href=":project_link">Mini Layouts project page</a> on Drupal.org for more information.', [
          ':project_link' => 'https://www.drupal.org/project/mini_layouts',
        ]);
        $output .= '</p>';
        return $output;

      default:
    }
  }

}
