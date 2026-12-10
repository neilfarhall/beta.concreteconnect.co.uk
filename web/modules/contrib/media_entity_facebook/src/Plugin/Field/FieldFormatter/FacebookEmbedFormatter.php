<?php

namespace Drupal\media_entity_facebook\Plugin\Field\FieldFormatter;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\media_entity_facebook\Plugin\media\Source\Facebook;

/**
 * Plugin implementation of the 'facebook_embed' formatter.
 */
#[FieldFormatter(
  id: 'facebook_embed',
  label: new TranslatableMarkup('Facebook embed'),
  field_types: ['link', 'string', 'string_long'],
)]
class FacebookEmbedFormatter extends FormatterBase {

  /**
   * {@inheritdoc}
   */
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    /** @var \Drupal\media\MediaInterface $media */
    $media = $items->getEntity();

    $element = [];
    if (($source = $media->getSource()) && $source instanceof Facebook) {
      foreach ($items as $delta => $item) {
        $element[$delta] = [
          '#cache' => [
            'contexts' => Cache::mergeContexts(['languages'], $media->getCacheContexts()),
            'tags' => $media->getCacheTags(),
            'max-age' => $media->getCacheMaxAge(),
          ],
        ];

        $oembedResult = $source->getMetadata($media, 'html');

        if ($oembedResult) {
          $element[$delta] += $oembedResult;
        }
      }
    }

    return $element;
  }

  /**
   * {@inheritdoc}
   */
  public static function isApplicable(FieldDefinitionInterface $field_definition): bool {
    return $field_definition->getTargetEntityTypeId() === 'media';
  }

}
