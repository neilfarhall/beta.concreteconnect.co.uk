<?php

namespace Drupal\Tests\context\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\context_reaction_annotation_test\Plugin\ContextReaction\AnnotationReaction;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests attribute and annotation discovery for context reactions.
 *
 * @group context
 */
#[Group('context')]
#[RunTestsInSeparateProcesses]
class ContextReactionAttributeTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['context', 'context_reaction_annotation_test'];

  /**
   * Tests discovery and definition fields of the built-in attribute reactions.
   */
  public function testAttributeReactionDiscovery() {
    /** @var \Drupal\context\ContextReactionManager $manager */
    $manager = $this->container->get('plugin.manager.context_reaction');

    foreach ([
      'blocks' => 'Blocks',
      'body_class' => 'Body class',
      'menu' => 'Menu',
      'page_template_suggestions' => 'Page template suggestions',
      'page_title' => 'Page title',
      'regions' => 'Regions',
      'theme' => 'Theme',
    ] as $id => $label) {
      $definition = $manager->getDefinition($id);
      $this->assertSame($label, (string) $definition['label']);
    }
  }

  /**
   * Tests discovery and definition fields of an annotation reaction.
   */
  public function testAnnotationReactionDiscovery() {
    /** @var \Drupal\context\ContextReactionManager $manager */
    $manager = $this->container->get('plugin.manager.context_reaction');

    $definition = $manager->getDefinition('annotation_reaction');
    $this->assertSame(AnnotationReaction::class, $definition['class']);
    $this->assertSame('Annotation reaction', (string) $definition['label']);
    $this->assertSame('Annotation reaction description', (string) $definition['description']);
    $this->assertInstanceOf(AnnotationReaction::class, $manager->createInstance('annotation_reaction'));
  }

}
