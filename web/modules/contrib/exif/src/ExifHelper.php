<?php

namespace Drupal\exif;

use Drupal\taxonomy\Entity\Term;

/**
 * Some methods to help working with EXIF data easier.
 *
 * @package Drupal\exif
 */
class ExifHelper {

  /**
   * Provide a list of all example meta data available in the system.
   *
   * @return array
   *   A list of meta data.
   */
  public static function allMetaData(): array {
    $filepath = self::sampleImagePath();
    $exif = ExifFactory::getExifInterface();
    $meta_data = $exif->readMetadataTags($filepath);
    ksort($meta_data);
    return $meta_data;
  }

  /**
   * Provide a list of all meta data available, in groups.
   *
   * @return array
   *   A list of meta data organized in groups.
   */
  public static function allMetaDataAsElements(): array {
    $meta_data = self::allMetaData();
    $meta_data_elements = [];
    if (is_array($meta_data) && count($meta_data) > 0) {
      foreach ($meta_data as $meta_group => $meta_tags) {
        if (is_array($meta_tags)) {
          foreach (array_keys($meta_tags) as $meta_tag) {
            $meta_data_elements[$meta_group][$meta_group . ':' . $meta_tag] = $meta_group . ':' . $meta_tag;
          }
        }
      }
    }
    return $meta_data_elements;
  }

  /**
   * Provide the full URL of the sample image.
   *
   * @return string
   *   The URL to the sample image.
   */
  public static function sampleImageUrl(): string {
    global $base_url;
    return $base_url . '/' . self::sampleImagePath();
  }

  /**
   * Provide the local path of the sample image.
   *
   * @return string
   *   The URL to the sample image.
   */
  public static function sampleImagePath(): string {
    $module_service = \Drupal::service('extension.list.module');
    return $module_service->getPath('exif') . '/sample.jpg';
  }

  /**
   * A list of fields on a media bundle which can be used for mapping.
   *
   * @param string $media_type
   *   The media type to examine.
   *
   * @return array
   *   A list of fields, keyed off the field name..
   */
  public static function fieldsForMapping(string $media_type): array {
    // Only certain field types are supported.
    $allowed_field_types = [
      'entity_reference',
      'string',
      'string_long',
      'text',
    ];

    $fields = [];

    foreach (self::allFields($media_type) as $field_name => $field) {
      // Ignore base fields, e.g. "id", "uid", etc.
      if ($field->getFieldStorageDefinition()->isBaseField()) {
        continue;
      }

      if (in_array($field->getType(), $allowed_field_types)) {
        $fields[$field_name] = $field;
      }
    }

    return $fields;
  }

  /**
   * A list of fields on a media bundle which can contain an image.
   *
   * @param string $media_type
   *   The media type to examine.
   *
   * @return array
   *   A list of fields, keyed off the field name..
   */
  public static function fieldsForImages(string $media_type): array {
    // An image can be stored in an image field or a file field.
    $allowed_field_types = ['file', 'image'];
    $fields = [];

    foreach (self::allFields($media_type) as $field_name => $field) {
      // Ignore base fields, e.g. "id", "uid", etc.
      if ($field->getFieldStorageDefinition()->isBaseField()) {
        continue;
      }

      if (in_array($field->getType(), $allowed_field_types)) {
        $fields[$field_name] = $field;
      }
    }

    return $fields;
  }

  /**
   * A list of field names on a media bundle which can contain an image.
   *
   * @param string $media_type
   *   The media type to examine.
   *
   * @return array
   *   A list of field names, keyed off the field name..
   */
  public static function fieldsForImagesNames(string $media_type): array {
    $fields = [];

    foreach (self::fieldsForImages($media_type) as $field_name => $field) {
      $fields[$field_name] = $field->getLabel();
    }

    return $fields;
  }

  /**
   * A list of all fields on a media bundle.
   *
   * @param string $media_type
   *   The media type to examine.
   *
   * @return array
   *   A list of fields, keyed off the field name..
   */
  public static function allFields(string $media_type): array {
    return \Drupal::service('entity_field.manager')
      ->getFieldDefinitions('media', $media_type);
  }

  /**
   * Get a taxonomy term by its name.
   *
   * @param string $term
   *   The taxonomy term to search for.
   * @param int $vid
   *   The vocabulary ID to search.
   *
   * @return \Drupal\taxonomy\Entity\Term|null
   *   The taxonomy term.
   */
  public static function getTermByName($term, $vid) {
    return \Drupal::entityTypeManager()->getStorage('taxonomy_vocabulary')
      ->loadByProperties(['name' => $term, 'vid' => $vid]);
  }

  /**
   * Create a taxonomy term.
   *
   * @param int $vid
   *   Vocabulary Id.
   * @param string $name
   *   Term name.
   * @param int $parent_term_id
   *   Parent Term Id (or default, 0 if none).
   *
   * @return \Drupal\taxonomy\Entity\Term
   *   The created Term.
   *
   * @throws \Drupal\Core\Entity\EntityStorageException
   */
  public static function createTerm($vid, $name, $parent_term_id = 0): Term {
    $values = [
      'vid' => $vid,
      'name' => $name,
      'parent' => $parent_term_id,
    ];
    $term = Term::create($values);
    $term->save();
    return $term;
  }

  /**
   * Display a message indicating a field was preloaded.
   *
   * @param string $field_label
   *   The field label.
   * @param string $meta_name
   *   The name of the metadata element that was used.
   * @param string $filename
   *   The file's name; optional.
   */
  public static function announceFieldPreloaded($field_label, $meta_name, $filename = NULL): void {
    if ($filename) {
      $message = sprintf("%s: '%s' saved to %s.", $filename, $meta_name, $field_label);
    }
    else {
      $message = sprintf("%s updated from %s metadata value.", $field_label, $meta_name);
    }
    \Drupal::messenger()->addStatus($message);
  }

}
