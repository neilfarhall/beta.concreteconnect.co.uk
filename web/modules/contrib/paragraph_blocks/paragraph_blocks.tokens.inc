<?php

/**
 * @file
 * Builds placeholder replacement tokens for paragraph summary.
 */

use Drupal\Core\Hook\Attribute\LegacyHook;
use Drupal\paragraph_blocks\Hook\ParagraphBlocksTokensHooks;
use Drupal\Core\Render\BubbleableMetadata;

/**
 * Implements hook_token_info_alter().
 */
#[LegacyHook]
function paragraph_blocks_token_info_alter(&$data) {
  \Drupal::service(ParagraphBlocksTokensHooks::class)->tokenInfoAlter($data);
}

/**
 * Implements hook_tokens().
 */
#[LegacyHook]
function paragraph_blocks_tokens($type, $tokens, array $data, array $options, BubbleableMetadata $bubbleable_metadata) {
  return \Drupal::service(ParagraphBlocksTokensHooks::class)->tokens($type, $tokens, $data, $options, $bubbleable_metadata);
}
