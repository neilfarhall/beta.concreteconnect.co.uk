<?php

declare(strict_types=1);

namespace Drupal\Tests\context\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\SchemaCheckTestTrait;
use Drupal\context\Entity\Context;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the context config schema.
 *
 * @group context
 */
#[Group('context')]
#[RunTestsInSeparateProcesses]
class ContextConfigSchemaTest extends KernelTestBase {

  use SchemaCheckTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'context',
    'context_test_third_party',
    'system',
    'user',
  ];

  /**
   * The typed config manager.
   *
   * @var \Drupal\Core\Config\TypedConfigManagerInterface
   */
  protected $typedConfig;

  /**
   * The context reaction manager.
   *
   * @var \Drupal\context\ContextReactionManager
   */
  protected $reactionManager;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->typedConfig = \Drupal::service('config.typed');
    $this->reactionManager = \Drupal::service('plugin.manager.context_reaction');
  }

  /**
   * Tests the context config schema for context reaction plugins.
   */
  public function testContextReactionConfigSchema(): void {
    // Values in the shape each reaction's configuration form saves them.
    $block_uuid = \Drupal::service('uuid')->generate();
    $values = [
      'blocks' => [
        'theme' => 'stark',
        'include_default_blocks' => 1,
        'blocks' => [
          $block_uuid => [
            'uuid' => $block_uuid,
            'id' => 'system_powered_by_block',
            'label' => 'Powered by Drupal',
            'provider' => 'system',
            'label_display' => '0',
            'region' => 'content',
            'weight' => '0',
            'custom_id' => 'system_powered_by_block',
            'theme' => 'stark',
            'css_class' => '',
            'unique' => 0,
            'context_id' => 'test',
            'context_mapping' => [],
            'third_party_settings' => [
              'context_test_third_party' => ['example' => 'value'],
            ],
          ],
        ],
      ],
      'body_class' => ['body_class' => 'first second'],
      'menu' => ['menu' => ['main:standard.front_page']],
      'page_template_suggestions' => ['suggestions' => "page__first\npage__second"],
      'page_title' => ['page_title' => 'Title'],
      'regions' => ['regions' => ['stark' => ['content'], 'claro' => []]],
      'theme' => ['theme' => 'stark'],
    ];

    foreach ($this->reactionManager->getDefinitions() as $reaction_id => $definition) {
      $id = $this->randomMachineName();
      $context = Context::create([
        'name' => $id,
        'label' => $this->randomMachineName(),
      ]);
      $context->addReaction(['id' => $reaction_id] + ($values[$reaction_id] ?? []));
      $context->save();

      $config = $this->config("context.context.$id");
      $this->assertEquals($id, $config->get('name'));
      $this->assertConfigSchema($this->typedConfig, $config->getName(), $config->get());
    }
  }

}
