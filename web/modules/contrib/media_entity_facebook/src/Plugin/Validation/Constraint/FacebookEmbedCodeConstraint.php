<?php

namespace Drupal\media_entity_facebook\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * Check if a value is a valid Facebook embed code or post URL.
 */
#[Constraint(
  id: 'FacebookEmbedCode',
  label: new TranslatableMarkup('Facebook embed code', [], ['context' => 'Validation']),
  type: ['link', 'string', 'string_long'],
)]
class FacebookEmbedCodeConstraint extends SymfonyConstraint {

  /**
   * Constructs a FacebookEmbedCodeConstraint object.
   *
   * @param string $message
   *   The violation message.
   * @param array|null $groups
   *   The validation groups.
   * @param mixed $payload
   *   Domain-specific data attached to the constraint.
   */
  #[HasNamedArguments]
  public function __construct(
    public string $message = 'Not valid Facebook post URL/embed code.',
    ?array $groups = NULL,
    mixed $payload = NULL,
  ) {
    parent::__construct(NULL, $groups, $payload);
  }

}
