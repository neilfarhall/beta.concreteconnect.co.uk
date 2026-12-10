<?php

declare(strict_types=1);

namespace Drupal\Tests\context\Kernel;

use Drupal\Core\Logger\RfcLogLevel;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\SchemaCheckTestTrait;
use Drupal\context\Entity\Context;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests context_post_update_update_node_type_conditions().
 *
 * @group context
 */
#[Group('context')]
#[RunTestsInSeparateProcesses]
class NodeTypeConditionUpdateTest extends KernelTestBase {

  use SchemaCheckTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'context',
    'dblog',
    'field',
    'filter',
    'node',
    'path_alias',
    'system',
    'text',
    'user',
  ];

  /**
   * Strict schema checking is off.
   *
   * The "node_type" condition plugin was removed from core, so it has no
   * schema. Contexts that use it can only be created with strict schema
   * checking off. Updated config is checked against schema in the test.
   *
   * @var bool
   */
  // phpcs:ignore DrupalPractice.Objects.StrictSchemaDisabled.StrictConfigSchema
  protected $strictConfigSchema = FALSE;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('dblog', ['watchdog']);
  }

  /**
   * Tests that "node_type" conditions are renamed to "entity_bundle:node".
   */
  public function testNodeTypeConditionUpdate(): void {
    $node_type_condition = [
      'id' => 'node_type',
      'negate' => TRUE,
      'uuid' => 'a7e5cba1-6a4b-4a9e-9d6f-0d5f7b0f4f11',
      'context_mapping' => [
        'node' => '@node.node_route_context:node',
      ],
      'bundles' => [
        'article' => 'article',
        'page' => 'page',
      ],
    ];
    $request_path_condition = [
      'id' => 'request_path',
      'negate' => FALSE,
      'uuid' => '5b0c6f8e-2d3a-4c47-8f1e-6a3b9e2d7c10',
      'pages' => '/about',
    ];

    // A context with a "node_type" condition between two others.
    $this->createContext('legacy', [
      'user_role' => [
        'id' => 'user_role',
        'negate' => FALSE,
        'uuid' => '0c1d2e3f-4a5b-4c6d-8e7f-9a0b1c2d3e4f',
        'context_mapping' => [
          'user' => '@user.current_user_context:current_user',
        ],
        'roles' => ['authenticated' => 'authenticated'],
      ],
      'node_type' => $node_type_condition,
      'request_path' => $request_path_condition,
    ]);

    // A context with a "node_type" condition that has no settings.
    $this->createContext('legacy_empty', [
      'node_type' => [],
    ]);

    // A context that already has an "entity_bundle:node" condition.
    $existing_condition = [
      'id' => 'entity_bundle:node',
      'negate' => FALSE,
      'uuid' => '9f8e7d6c-5b4a-4392-8170-6f5e4d3c2b1a',
      'context_mapping' => [
        'node' => '@node.node_route_context:node',
      ],
      'bundles' => ['page' => 'page'],
    ];
    $this->createContext('collision', [
      'node_type' => $node_type_condition,
      'entity_bundle:node' => $existing_condition,
    ], 'Existing description.');

    // A context without a "node_type" condition.
    $this->createContext('unrelated', [
      'request_path' => $request_path_condition,
    ]);

    \Drupal::moduleHandler()->loadInclude('context', 'php', 'context.post_update');
    $message = (string) context_post_update_update_node_type_conditions();

    // The condition is renamed in place, and its settings are kept.
    $conditions = $this->config('context.context.legacy')->get('conditions');
    $this->assertSame(['user_role', 'entity_bundle:node', 'request_path'], array_keys($conditions));
    $this->assertSame(['id' => 'entity_bundle:node'] + $node_type_condition, $conditions['entity_bundle:node']);
    $this->assertConfigSchemaByName('context.context.legacy');

    // A condition with no settings is renamed too.
    $conditions = $this->config('context.context.legacy_empty')->get('conditions');
    $this->assertSame(['entity_bundle:node' => ['id' => 'entity_bundle:node']], $conditions);

    // Converted contexts stay enabled.
    $this->assertFalse($this->config('context.context.legacy')->get('disabled'));
    $this->assertFalse($this->config('context.context.legacy_empty')->get('disabled'));

    // A context with both conditions loses the old one and is disabled.
    $collision = $this->config('context.context.collision');
    $this->assertSame(['entity_bundle:node' => $existing_condition], $collision->get('conditions'));
    $this->assertTrue($collision->get('disabled'));
    $this->assertConfigSchemaByName('context.context.collision');

    // The removed settings are added to its description, and logged.
    $this->assertSame('Existing description. Disabled by an update: its "Node type" condition was removed (content types article, page (negated)).', $collision->get('description'));
    $logged = $this->container->get('database')
      ->select('watchdog', 'w')
      ->fields('w', ['message', 'variables', 'severity'])
      ->condition('type', 'context')
      ->execute()
      ->fetchAll();
    $this->assertCount(1, $logged);
    $this->assertSame(RfcLogLevel::WARNING, (int) $logged[0]->severity);
    $variables = unserialize($logged[0]->variables, ['allowed_classes' => FALSE]);
    $this->assertSame('Collision (collision)', $variables['%context']);
    $this->assertSame('content types article, page (negated)', $variables['@removed']);

    // Converted contexts keep their description.
    $this->assertSame('', $this->config('context.context.legacy')->get('description'));

    // A context without the condition is left unchanged.
    $unrelated = $this->config('context.context.unrelated');
    $this->assertSame(['request_path' => $request_path_condition], $unrelated->get('conditions'));
    $this->assertFalse($unrelated->get('disabled'));

    // The message lists converted contexts, and disabled contexts with the
    // settings of the removed condition.
    $this->assertStringContainsString('Legacy (legacy); Legacy_empty (legacy_empty).', $message);
    $this->assertStringContainsString('the context was disabled.', $message);
    $this->assertStringContainsString('Collision (collision): content types article, page (negated).', $message);
    $this->assertStringNotContainsString('unrelated', $message);

    // Every context now loads its conditions without errors.
    foreach (Context::loadMultiple() as $context) {
      foreach ($context->getConditions() as $condition) {
        $this->assertContains($condition->getPluginId(), ['entity_bundle:node', 'request_path', 'user_role']);
      }
    }

    // Running the update again changes nothing.
    $this->assertNull(context_post_update_update_node_type_conditions());
  }

  /**
   * Tests that nothing changes while a module provides "node_type".
   */
  public function testNodeTypeConditionProvided(): void {
    $this->enableModules(['context_test_node_type_condition']);

    $conditions = [
      'node_type' => [
        'id' => 'node_type',
        'negate' => FALSE,
        'uuid' => 'a7e5cba1-6a4b-4a9e-9d6f-0d5f7b0f4f11',
        'bundles' => ['article' => 'article'],
      ],
      'entity_bundle:node' => [
        'id' => 'entity_bundle:node',
        'negate' => FALSE,
        'uuid' => '9f8e7d6c-5b4a-4392-8170-6f5e4d3c2b1a',
        'bundles' => ['page' => 'page'],
      ],
    ];
    $this->createContext('provided', $conditions);
    $before = $this->config('context.context.provided')->getRawData();

    \Drupal::moduleHandler()->loadInclude('context', 'php', 'context.post_update');
    $message = (string) context_post_update_update_node_type_conditions();

    $this->assertStringContainsString('contexts that use it were not changed', $message);
    $this->assertSame($before, $this->config('context.context.provided')->getRawData());
  }

  /**
   * Writes a context directly to config, bypassing the entity API.
   *
   * @param string $name
   *   The context machine name.
   * @param array $conditions
   *   The conditions, keyed by condition ID.
   * @param string $description
   *   The context description.
   */
  protected function createContext(string $name, array $conditions, string $description = ''): void {
    $this->config("context.context.$name")
      ->setData([
        'langcode' => 'en',
        'status' => TRUE,
        'dependencies' => [],
        'name' => $name,
        'label' => ucfirst($name),
        'group' => '',
        'description' => $description,
        'requireAllConditions' => FALSE,
        'disabled' => FALSE,
        'conditions' => $conditions,
        'reactions' => [],
        'weight' => 0,
      ])
      ->save();
  }

}
