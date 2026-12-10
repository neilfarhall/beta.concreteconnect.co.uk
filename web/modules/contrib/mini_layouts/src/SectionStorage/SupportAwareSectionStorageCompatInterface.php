<?php

namespace Drupal\mini_layouts\SectionStorage;

use Drupal\layout_builder\SectionStorageInterface;
use Drupal\layout_builder\SupportAwareSectionStorageInterface;

// SupportAwareSectionStorageInterface was added in Drupal 11.3.0. Extend it
// where it exists, so Drupal 10.3 to 11.2 can still load the section storage.
// @todo Remove this file and implement SupportAwareSectionStorageInterface
//   directly once the minimum supported core version is 11.3.
if (interface_exists(SupportAwareSectionStorageInterface::class)) {

  /**
   * Section storage that knows whether it supports a view mode.
   *
   * @internal
   */
  interface SupportAwareSectionStorageCompatInterface extends SupportAwareSectionStorageInterface {}

}
else {

  /**
   * Section storage that knows whether it supports a view mode.
   *
   * @internal
   */
  interface SupportAwareSectionStorageCompatInterface extends SectionStorageInterface {

    /**
     * Determines if layout builder is supported by a view mode.
     *
     * @param string $entity_type_id
     *   The entity type id.
     * @param string $bundle
     *   The bundle.
     * @param string $view_mode
     *   The view mode.
     *
     * @return bool
     *   TRUE if it is supported, otherwise FALSE.
     */
    public function isSupported(string $entity_type_id, string $bundle, string $view_mode): bool;

  }

}
