<?php

/**
 * @file
 * Post update functions for Mini Layouts.
 */

/**
 * Remove the unused "locked" key from mini layouts.
 */
function mini_layouts_post_update_remove_locked(): void {
  $config_factory = \Drupal::configFactory();
  foreach ($config_factory->listAll('mini_layouts.mini_layout.') as $name) {
    $config = $config_factory->getEditable($name);
    if (array_key_exists('locked', $config->getRawData())) {
      $config->clear('locked')->save(TRUE);
    }
  }
}
