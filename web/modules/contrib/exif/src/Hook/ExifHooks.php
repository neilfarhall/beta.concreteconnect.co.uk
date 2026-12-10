<?php

namespace Drupal\exif\Hook;

use Drupal\Component\Utility\DeprecationHelper;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\exif\ExifContent;
use Drupal\exif\ExifHelp;
use Drupal\exif\ExifHelper;
use Drupal\file\Entity\File;
use Drupal\media\Entity\MediaType;
use Drupal\media\MediaForm;
use Drupal\media\MediaInterface;
use Drupal\media\MediaSourceInterface;
use Drupal\node\NodeInterface;

/**
 * Hook implementations for exif.
 */
class ExifHooks {
  use StringTranslationTrait;

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help($route_name, RouteMatchInterface $route_match) {
    switch ($route_name) {
      case 'help.page.exif':
        return ExifHelp::content();

      // Extra instructional information for the main settings page.
      case 'exif.config':
        $output = '<p>' . $this->t('If a media type or content type has not been created for photographs, take a look at <a href=":url">the quick start page</a>.', [
          ':url' => Url::fromRoute('exif.helper')->toString(),
        ]) . '</p>';
        $output .= '<p>' . $this->t('To have a sample of metadata content, take a look at <a href=":url">the sample page</a>.', [
          ':url' => Url::fromRoute('exif.sample')->toString(),
        ]) . '</p>';
        return $output;
    }
  }

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme() {
    return [
      'exif_sample' => [
        'variables' => [
          'taxonomy' => 'http://drupal.org/handbook/modules/taxonomy/',
          'image_path' => NULL,
          'metadata' => NULL,
        ],
        'template' => 'exif_sample',
      ],
      'exif_helper_page' => [
        'variables' => [
          'message' => NULL,
          'taxonomy' => 'http://drupal.org/handbook/modules/taxonomy/',
        ],
        'template' => 'exif_helper_page',
      ],
    ];
  }

  /**
   * Implements hook_entity_presave().
   */
  #[Hook('entity_presave')]
  public function entityPresave(EntityInterface $entity) {
    $entityType = '';
    if ($entity instanceof NodeInterface) {
      $entityType = 'node';
    }
    elseif (\Drupal::moduleHandler()->moduleExists("media") && $entity instanceof MediaInterface) {
      $entityType = 'media';

      $exif_content = new ExifContent();
      $media_type = MediaType::load($entity->bundle());
      $third_party_settings = $media_type->getThirdPartySettings('exif');

      // Load the meta data from the file.
      $file_id = (int) $media_type->getSource()->getSourceFieldValue($entity);
      $file = File::load($file_id);
      $metadata = $exif_content->getDataFromFileUri($file->getFileUri());

      // Optionally save the 'alt' value on the file.
      if (!empty($third_party_settings['alt'])) {
        [$exif_group, $exif_name] = explode(':', $third_party_settings['alt']);

        // The "alt" value is stored on the file reference field as an extra
        // element alongside "width" and "height". When a file is saved
        // initially the "alt" element likely won't exist.
        $file_data = $entity->get('field_media_image')->getValue();
        if (empty($file_data[0]['alt']) && !empty($metadata[$exif_group][$exif_name])) {
          $file_data[0]['alt'] = $metadata[$exif_group][$exif_name];
          $entity->set('field_media_image', $file_data);

          // Add a note about this field.
          ExifHelper::announceFieldPreloaded(t('image alt text'), $third_party_settings['alt'], $file->getFilename());
        }
      }

      // Work through the field mappings.
      if (!empty($third_party_settings['field_map'])) {
        $mapping_fields = ExifHelper::fieldsForMapping($entity->bundle());
        foreach ($third_party_settings['field_map'] as $field_name => $meta_name) {
          // Ignore empty mappings.
          if (empty($meta_name)) {
            continue;
          }

          // Only save anything if the field is already empty.
          $value = $entity->get($field_name)->getValue();
          if (empty($value)) {
            $field = $mapping_fields[$field_name];
            [$exif_group, $exif_name] = explode(':', $meta_name);

            // String, text values.
            if (in_array($field->getType(), [
              'string',
              'string_long',
              'text',
              'text_long',
              'text_with_summary',
            ])) {
              // Update the field.
              $entity->set($field_name, (string) $metadata[$exif_group][$exif_name]);

              // Add a note about this field.
              ExifHelper::announceFieldPreloaded($field->getLabel(), $meta_name, $file->getFilename());
            }

            // Entity reference values.
            elseif ($field->getType() == 'entity_reference') {
              // @todo Complete this.
              $target_type = $field->getSetting('target_type');
              if ($target_type == 'taxonomy_term') {
                $term_values = $metadata[$exif_group][$exif_name];
                // @todo Work out a better way of handling this, it only works
                // with a single vocabulary.
                $chosen_vocabulary = array_keys($field->getSettings('vocabulary')['handler_settings']['target_bundles'])[0];
                if (empty($chosen_vocabulary)) {
                  return;
                }

                // Save each of the terms.
                $term_ids = [];
                foreach ($term_values as $key => $term_value) {
                  $terms = ExifHelper::getTermByName($term_value, $chosen_vocabulary);
                  if (is_array($terms) && count($terms) > 0) {
                    $term = array_shift($terms);
                  }
                  else {
                    // If not exist, create it and also parents if needed.
                    $terms = ExifHelper::getTermByName($term_value, $chosen_vocabulary);
                    if (is_array($terms) && count($terms) > 0) {
                      $parent_term = array_shift($terms);
                    }
                    else {
                      $terms = ExifHelper::getTermByName($exif_group, $chosen_vocabulary);
                      if (is_array($terms) && count($terms) > 0) {
                        $section_term = array_shift($terms);
                      }
                      else {
                        $section_term = ExifHelper::createTerm($chosen_vocabulary, $exif_group);
                      }
                      $parent_term = ExifHelper::createTerm($chosen_vocabulary, $exif_name, $section_term->id());
                    }
                    $term = ExifHelper::createTerm($chosen_vocabulary, $term_value, $parent_term->id());
                  }

                  $term_list[] = ['target_id' => $term->id()];
                }
                $entity->set($field_name, $term_list);

                // Add a note about this field.
                ExifHelper::announceFieldPreloaded($field->getLabel(), $meta_name, $file->getFilename());
              }
            }
          }
        }
        return;
      }
    }
    if ($entityType != '') {
      $config = \Drupal::config('exif.settings');
      $shouldUpdateMetadata = $config->get('update_metadata');
      if (!isset($shouldUpdateMetadata)) {
        $shouldUpdateMetadata = TRUE;
      }
      $inserting = !isset($entity->original);
      if ($inserting || $shouldUpdateMetadata) {
        $exifContentHandler = new ExifContent();
        $exifContentHandler->entityInsertUpdate($entityType, $entity);
      }
    }
  }

  /**
   * Implements hook_entity_create().
   */
  #[Hook('entity_create')]
  public function entityCreate(EntityInterface $entity) {
    $entityType = '';
    if ($entity instanceof NodeInterface) {
      $entityType = 'node';
    }
    elseif (\Drupal::moduleHandler()->moduleExists("media") && $entity instanceof MediaInterface) {
      $entityType = 'media';
    }
    if ($entityType != '') {
      $config = \Drupal::config('exif.settings');
      $shouldUpdateMetadata = $config->get('update_metadata');
      if (!isset($shouldUpdateMetadata)) {
        $shouldUpdateMetadata = TRUE;
      }
      $inserting = !DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.2.0', fn() => $entity->getOriginal() !== NULL, fn() => isset($entity->original));
      if ($inserting || $shouldUpdateMetadata) {
        $exifContentHandler = new ExifContent();
        $exifContentHandler->checkTitle($entityType, $entity);
      }
    }
  }

  /**
   * Implements hook_entity_extra_field_info().
   */
  #[Hook('entity_extra_field_info')]
  public function entityExtraFieldInfo() {
    // For media types, add the EXIF data pseudo/extra field. This is added via
    // hook_form_alter().
    // For now this only works for media types.
    if (class_exists(MediaType::class)) {
      $label = $this->t('EXIF data display');
      $description = $this->t('Show the EXIF details of a given image in a simple table.');
      $extra_fields = [];
      foreach (MediaType::loadMultiple() as $bundle) {
        $extra_fields['media'][$bundle->id()]['form']['exif_inline_data_display'] = [
          'label' => $label,
          'description' => $description,
          'visible' => FALSE,
        ];
      }
      return $extra_fields;
    }
  }

  /**
   * Implements hook_form_alter().
   */
  #[Hook('form_alter')]
  public function formAlter(array &$form, FormStateInterface $form_state, $form_id) {
    // Supports the core media upload form.
    if ($form_id == 'media_image_add_form') {
      $config = \Drupal::config('exif.settings');
      $save_alt = $config->get('save_alt');
      $values = $form_state->getValues();
      $form_object = $form_state->getFormObject();

      // Work out what field contains the image file. If this was not set via
      // the media type settings, bail.
      $meta_data_elements = ExifHelper::allMetaDataAsElements();

      // Standard Media entity form.
      if ($form_object instanceof MediaForm) {
        $entity = $form_object->getEntity();
        if (!$entity) {
          return;
        }
        $media_type = MediaType::load($entity->bundle());
        if (!$media_type) {
          return;
        }

        // The settings for this media type.
        $third_party_settings = $media_type->getThirdPartySettings('exif');
        $field_name = $third_party_settings['image_field'] ?? '';

        // Standard media field.
        if (!empty($field_name) && !empty($values[$field_name][0]['fids'][0])) {
          if (empty($form[$field_name]['widget'][0]['#default_value']['alt'])) {
            $file = File::load($values[$field_name][0]['fids'][0]);
            $exif_content = new ExifContent();
            $metadata = $exif_content->getDataFromFileUri($file->getFileUri());

            // Look for the meta tag that was saved in the image.
            if ($save_alt) {
              [$exif_group, $exif_name] = explode(':', $save_alt);
              if (!empty($metadata[$exif_group][$exif_name])) {
                $form[$field_name]['widget'][0]['#default_value']['alt'] = $metadata[$exif_group][$exif_name];
                ExifHelper::announceFieldPreloaded(t('Image alt text'), $save_alt);
              }
            }

            // THIS WON'T WORK.
            // When the form has loaded these fields are already present, they
            // are not updated dynamically like the "alt" field is.
            // @todo Rework as a callback.
            $mapping_fields = ExifHelper::fieldsForMapping($entity->bundle());
            // Check over each of the other field mappings.
            foreach ($mapping_fields as $field_name => $field) {
              $config_item_name = 'map_' . $field_name;
              if (in_array($config_item_name, $third_party_settings) && $third_party_settings[$config_item_name]) {
                $meta_name = $third_party_settings[$config_item_name];
                [$exif_group, $exif_name] = explode(':', $meta_name);
                if (in_array($exif_group, $metadata) && $metadata[$exif_group] && in_array($exif_name, $metadata[$exif_group]) && $metadata[$exif_group][$meta_name]) {
                  // String values.
                  if (in_array($field->getType(), ['string', 'string_long'])) {
                    $form[$field_name]['widget'][0]['value']['#default_value'] = (string) $metadata[$exif_group][$meta_name];
                  }
                  // Text values.
                  elseif (in_array($field->getType(), ['text'])) {
                    $form[$field_name]['widget'][0]['value']['#default_value'] = (string) $metadata[$exif_group][$meta_name];
                  }
                  // Entity reference values.
                  elseif (in_array($field->getType(), ['entity_reference'])) {
                    // @todo Complete this.
                  }
                }
              }
            }
          }
        }
      }
    }

    // Add the extra field to the form. This will be positioned on the form
    // display settings.
    $form_object = $form_state->getFormObject();
    if (method_exists($form_object, 'getEntity')) {
      $entity = $form_object->getEntity();

      // When the media form is first loaded, or the image is first uploaded to
      // the field, the entity won't be saved thus won't have an ID value. It
      // also doesn't seem to be possible/easy to obtain the file that was just
      // uploaded.
      // @todo Is it possible to get the file that was just uploaded?
      if ($entity instanceof MediaInterface && $entity->id()) {
        $exif_content = new ExifContent();
        $metadata = $exif_content->getMediaMetadata($entity);

        if (!empty($metadata)) {
          // Don't need to show this data.
          unset($metadata['thumbnail']);

          $form['exif_inline_data_display'] = [
            '#type' => 'details',
            '#title' => t('Available meta data from the file'),
            '#open' => FALSE,
          ];

          foreach ($metadata as $group => $data) {
            $form['exif_inline_data_display'][$group] = [
              '#type' => 'table',
              '#caption' => t('Meta data group: @group', ['@group' => $group]),
              '#header' => [
                t('Name'),
                t('Value'),
              ],
              '#rows' => [],
              '#multiple' => FALSE,
              '#js_select' => FALSE,
              '#input' => FALSE,
              '#element_validate' => ['exif_table_validate'],
              '#empty' => t('No data was found.'),
            ];
            foreach ($data as $item_name => $item_data) {
              $form['exif_inline_data_display'][$group]['#rows'][] = [
                'data' => [
                  $item_name,
                  is_array($item_data) ? implode(', ', $item_data) : $item_data,
                ],
              ];
            }
          }
        }
      }
    }
  }

  /**
   * Implements hook_form_FORM_ID_alter() for media_type_edit_form.
   */
  #[Hook('form_media_type_edit_form_alter')]
  public function formMediaTypeEditFormAlter(array &$form, FormStateInterface $form_state, $form_id) {
    /** @var \Drupal\media\Entity\MediaType $entity_type */
    $entity_type = $form_state->getFormObject()->getEntity();
    $media_type = $entity_type->id();

    $image_fields = ExifHelper::fieldsForImagesNames($media_type);

    $form['#entity_builders'][] = 'exif_media_type_form_builder';
    $form['exif'] = [
      '#type' => 'fieldset',
      '#title' => t('EXIF configuration'),
      '#group' => 'source_dependent',
    ];

    if (empty($image_fields)) {
      $form['exif']['exif_image_field'] = [
        '#type' => 'value',
        '#value' => NULL,
      ];

      $form['exif']['message'] = [
        '#markup' => '<p>' . t('There are no file or image fields on this bundle at the moment. In order to configure EXIF add at least one such field.') . '</p>',
      ];
    }

    else {
      $meta_data_elements = ExifHelper::allMetaDataAsElements();

      // Select the image field that will be used to search for meta data.
      $form['exif']['exif_image_field'] = [
        '#type' => 'select',
        '#title' => t('Image field'),
        '#default_value' => $entity_type->getThirdPartySetting('exif', 'image_field'),
        '#options' => $image_fields,
        '#empty_option' => t('- Skip field -'),
        '#empty_value' => MediaSourceInterface::METADATA_FIELD_EMPTY,
        '#description' => t('Select field that stores image which will be processed for meta data.'),
      ];

      $form['exif']['exif_alt'] = [
        '#type' => 'select',
        '#title' => t('Pre-load meta data as image "alt" text'),
        '#options' => $meta_data_elements,
        '#default_value' => $entity_type->getThirdPartySetting('exif', 'alt') ?? '',
        '#description' => t('Automatically save the value of this meta data element to the image "alt" value when the file is uploaded. This works with the basic core media uploader; support for DropzoneJS is available by enabling the EXIF+DropzoneJS module.'),
        '#disabled' => !count($meta_data_elements),
        '#empty_option' => t('- Not used -'),
        '#required' => FALSE,
      ];

      /** @var \Drupal\Core\Field\FieldDefinitionInterface[] $mapping_fields */
      $mapping_fields = ExifHelper::fieldsForMapping($media_type);

      // List other fields, allowing meta data to be mapped to them.
      if (count($mapping_fields) === 0) {
        $form['exif']['field_mapping_message'] = [
          '#markup' => '<p>' . t('If other fields are available they can have meta data automatically loaded into them when images are uploaded.') . '</p>',
        ];
      }
      else {
        $form['exif']['field_map'] = [
          '#type' => 'fieldset',
          '#title' => t('Field mapping'),
          '#collapsed' => FALSE,
          '#description' => t('Select the meta data that will be loaded into fields on this media item if they can be loaded from the file.'),
        ];

        $map = $entity_type->getThirdPartySetting('exif', 'field_map');
        foreach ($mapping_fields as $field_name => $field) {
          $form['exif']['field_map']['exif_map_' . $field_name] = [
            '#type' => 'select',
            '#title' => $field->getLabel(),
            '#default_value' => $map[$field_name] ?? NULL,
            '#options' => $meta_data_elements,
            '#empty_option' => t('- Skip field -'),
          ];
        }
      }
    }
  }

}
