<?php

namespace Drupal\context_reaction_annotation_test\Plugin\ContextReaction;

use Drupal\context\Plugin\ContextReaction\PageTitle;

/**
 * Provides an annotation-based reaction for discovery tests.
 *
 * @ContextReaction(
 *   id = "annotation_reaction",
 *   label = @Translation("Annotation reaction"),
 *   description = @Translation("Annotation reaction description")
 * )
 */
class AnnotationReaction extends PageTitle {

}
