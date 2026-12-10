<?php

/**
 * @file
 * Post-update scripts for the EXIF+DropzoneJS module.
 */

use Drupal\media\Entity\MediaType;

/**
 * Rename the exif_dropzonejs third party settings.
 */
function exif_dropzonejs_post_update_fix_settings() {
  foreach (MediaType::loadMultiple() as $media_type) {
    $third_party_settings = $media_type->getThirdPartySettings('exif');
    if (isset($third_party_settings['exif_dropzonejs']['field_map'])) {
      $third_party_settings['exif']['field_map'] = $third_party_settings['exif_dropzonejs']['field_map'];
      unset($third_party_settings['exif_dropzonejs']['field_map']);
      $media_type->save();
    }
  }
}
