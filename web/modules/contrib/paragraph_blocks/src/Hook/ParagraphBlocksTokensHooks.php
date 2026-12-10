<?php

namespace Drupal\paragraph_blocks\Hook;

use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for paragraph_blocks.
 */
class ParagraphBlocksTokensHooks {
  use StringTranslationTrait;

  /**
   * Implements hook_token_info_alter().
   */
  #[Hook('token_info_alter')]
  public function tokenInfoAlter(&$data) {
    $data['tokens']['paragraph']['summary'] = [
      'name' => $this->t("Summary"),
      'description' => $this->t("A generated summary of the paragraph fields"),
    ];
  }

  /**
   * Implements hook_tokens().
   */
  #[Hook('tokens')]
  public function tokens($type, $tokens, array $data, array $options, BubbleableMetadata $bubbleable_metadata) {
    $replacements = [];
    if ($type == 'entity' && $data["entity_type"] == 'paragraph' && !empty($data['entity'])) {
      /** @var \Drupal\paragraphs\ParagraphInterface $paragraph */
      $paragraph = $data['entity'];
      foreach ($tokens as $name => $original) {
        switch ($name) {
          case 'summary':
            $replacements[$original] = $paragraph->getSummary();
            break;
        }
      }
    }
    return $replacements;
  }

}
