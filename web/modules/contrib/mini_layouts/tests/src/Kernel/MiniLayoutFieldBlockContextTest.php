<?php

declare(strict_types=1);

namespace Drupal\Tests\mini_layouts\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\Core\Plugin\Context\EntityContext;
use Drupal\Core\Render\Element;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\layout_builder\Entity\LayoutBuilderEntityViewDisplay;
use Drupal\layout_builder\Form\AddBlockForm;
use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionComponent;
use Drupal\mini_layouts\Entity\MiniLayout;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests field blocks inside a mini layout get the contexts they require.
 *
 * @see https://www.drupal.org/project/mini_layouts/issues/3110850
 *
 * @group mini_layouts
 * @runTestsInSeparateProcesses
 */
#[Group('mini_layouts')]
#[RunTestsInSeparateProcesses]
class MiniLayoutFieldBlockContextTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'field',
    'filter',
    'layout_builder',
    'layout_discovery',
    'mini_layouts',
    'node',
    'system',
    'text',
    'user',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('node');
    $this->installEntitySchema('user');
    $this->installConfig(['filter', 'node', 'system']);
    $this->setUpCurrentUser([], ['access content']);

    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    if (!FieldStorageConfig::loadByName('node', 'body')) {
      FieldStorageConfig::create(['entity_type' => 'node', 'field_name' => 'body', 'type' => 'text_long'])->save();
    }
    FieldConfig::create(['entity_type' => 'node', 'field_name' => 'body', 'bundle' => 'article', 'label' => 'Body'])->save();

    // Field blocks are only derived for bundles using Layout Builder.
    LayoutBuilderEntityViewDisplay::create([
      'targetEntityType' => 'node',
      'bundle' => 'article',
      'mode' => 'default',
      'status' => TRUE,
    ])->enableLayoutBuilder()->save();
  }

  /**
   * Creates a mini layout holding a body field block.
   */
  protected function createMiniLayout(string $context_type, array $extra_context = []): MiniLayout {
    $mini_layout = MiniLayout::create([
      'id' => 'test',
      'admin_label' => 'Test',
      'required_context' => [
        'content' => ['label' => 'Content', 'type' => $context_type, 'required' => TRUE],
      ] + $extra_context,
      'sections' => [
        new Section('layout_onecol', [], [
          new SectionComponent('body-uuid', 'content', [
            'id' => 'field_block:node:article:body',
            'label_display' => FALSE,
            'formatter' => ['label' => 'hidden', 'type' => 'text_default'],
            'context_mapping' => ['entity' => 'content', 'view_mode' => 'view_mode'],
          ]),
        ]),
      ],
    ]);
    $mini_layout->save();
    $this->container->get('plugin.manager.block')->clearCachedDefinitions();
    return $mini_layout;
  }

  /**
   * Creates an article whose body the mini layout renders.
   */
  protected function createArticle(): Node {
    $node = Node::create([
      'type' => 'article',
      'title' => 'Test',
      'body' => ['value' => 'Mini layout body', 'format' => 'plain_text'],
    ]);
    $node->save();
    return $node;
  }

  /**
   * Checks the body output and the view mode used for its theme suggestions.
   */
  protected function assertBodyViewMode(array $build, string $expected_view_mode): void {
    $markup = (string) $this->container->get('renderer')->renderRoot($build);
    $this->assertStringContainsString('Mini layout body', $markup);
    $body_field = $this->findBodyField($build);
    $this->assertNotNull($body_field, 'The rendered layout contains the Body field.');
    $this->assertSame($expected_view_mode, $body_field['#third_party_settings']['layout_builder']['view_mode']);
  }

  /**
   * Finds the Body field without depending on the layout's nesting structure.
   */
  protected function findBodyField(array $build): ?array {
    if (($build['#field_name'] ?? NULL) === 'body') {
      return $build;
    }
    foreach (Element::children($build) as $key) {
      if ($body_field = $this->findBodyField($build[$key])) {
        return $body_field;
      }
    }
    return NULL;
  }

  /**
   * Data provider: the context types a site builder can pick for "Content".
   */
  public static function providerContextType(): array {
    return [
      'entity type' => ['entity:node'],
      'entity type and bundle' => ['entity:node:article'],
    ];
  }

  /**
   * Tests inheriting a non-default view mode without an explicit mapping.
   */
  public function testFieldBlockInNodeLayout(): void {
    $this->createMiniLayout('entity:node');
    LayoutBuilderEntityViewDisplay::create([
      'targetEntityType' => 'node',
      'bundle' => 'article',
      'mode' => 'teaser',
      'status' => TRUE,
    ])->enableLayoutBuilder()->appendSection(new Section('layout_onecol', [], [
      new SectionComponent('mini-uuid', 'content', [
        'id' => 'mini_layout:test',
        'label_display' => FALSE,
        'context_mapping' => ['content' => 'layout_builder.entity'],
      ]),
    ]))->save();

    $node = $this->createArticle();

    $build = $this->container->get('entity_type.manager')->getViewBuilder('node')->view($node, 'teaser');
    $this->assertBodyViewMode($build, 'teaser');
  }

  /**
   * Tests adding both blocks without submitting any context selections.
   *
   * @dataProvider providerContextType
   */
  #[DataProvider('providerContextType')]
  public function testAutomaticContextMappingsInAddBlockForm(string $context_type): void {
    $mini_layout = MiniLayout::create([
      'id' => 'test',
      'admin_label' => 'Test',
      'required_context' => [
        'content' => ['label' => 'Content', 'type' => $context_type, 'required' => TRUE],
      ],
      'sections' => [new Section('layout_onecol')],
    ]);
    $mini_layout->save();
    $this->container->get('plugin.manager.block')->clearCachedDefinitions();

    $storage_manager = $this->container->get('plugin.manager.layout_builder.section_storage');
    $mini_storage = $storage_manager->load('mini_layout', [
      'display' => EntityContext::fromEntity($mini_layout),
    ]);
    $form_builder = $this->container->get('form_builder');

    // Add the field block through the same form used by Layout Builder. The
    // single entity and view mode matches should be assigned automatically.
    $field_form_state = (new FormState())->setValues([
      'settings' => [
        'label' => 'Body',
        'label_display' => FALSE,
        'formatter' => ['label' => 'hidden', 'type' => 'text_default'],
      ],
    ]);
    $form_builder->submitForm(AddBlockForm::class, $field_form_state, $mini_storage, 0, 'content', 'field_block:node:article:body');
    $this->assertSame([], $field_form_state->getErrors());
    $field_form = $field_form_state->getCompleteForm();
    foreach (['entity', 'view_mode'] as $context_name) {
      $this->assertSame('value', $field_form['settings']['context_mapping'][$context_name]['#type']);
    }
    $mini_storage->save();

    // Add the mini layout to a node display without submitting either of its
    // context mappings. The mini layout must not need a declared view_mode.
    $display = LayoutBuilderEntityViewDisplay::load('node.article.default');
    $display->removeAllSections()->appendSection(new Section('layout_onecol'));
    $parent_storage = $storage_manager->load('defaults', [
      'display' => EntityContext::fromEntity($display),
    ]);
    $mini_form_state = (new FormState())->setValues([
      'settings' => ['label' => 'Test', 'label_display' => FALSE],
    ]);
    $form_builder->submitForm(AddBlockForm::class, $mini_form_state, $parent_storage, 0, 'content', 'mini_layout:test');
    $this->assertSame([], $mini_form_state->getErrors());
    $mini_form = $mini_form_state->getCompleteForm();
    foreach (['content', 'view_mode'] as $context_name) {
      $this->assertSame('value', $mini_form['settings']['context_mapping'][$context_name]['#type']);
    }
    $parent_storage->save();

    $node = $this->createArticle();
    $build = $this->container->get('entity_type.manager')->getViewBuilder('node')->view($node, 'full');
    $this->assertBodyViewMode($build, 'default');
  }

  /**
   * Tests availability and rendering without a parent view mode.
   */
  public function testFieldBlockWithoutParentViewMode(): void {
    $this->createMiniLayout('entity:node:article');
    $node = $this->createArticle();
    $block_manager = $this->container->get('plugin.manager.block');
    $content = EntityContext::fromEntity($node);
    $this->assertArrayHasKey('mini_layout:test', $block_manager->getDefinitionsForContexts(['content' => $content]));
    $this->assertArrayNotHasKey('mini_layout:test', $block_manager->getDefinitionsForContexts([]));

    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    $other_content = EntityContext::fromEntity(Node::create(['type' => 'page']));
    $this->assertArrayNotHasKey('mini_layout:test', $block_manager->getDefinitionsForContexts(['content' => $other_content]));

    /** @var \Drupal\mini_layouts\Plugin\Block\MiniLayout $block */
    $block = $block_manager->createInstance('mini_layout:test');
    $block->setContext('content', $content);
    $build = $block->build();
    $this->assertBodyViewMode($build, 'default');
  }

  /**
   * Provides generic and explicit bundle contexts for preview.
   */
  public static function providerPreviewContextType(): array {
    return [
      'entity type' => ['entity:node', 'article'],
      'second bundle' => ['entity:node:page', 'page'],
    ];
  }

  /**
   * Tests the Layout Builder preview contexts of a mini layout.
   *
   * @dataProvider providerPreviewContextType
   */
  #[DataProvider('providerPreviewContextType')]
  public function testContextsDuringPreview(string $context_type, string $expected_bundle): void {
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    // A site builder-declared view_mode (comments #6-#9) must not replace the
    // value core provides during preview.
    $mini_layout = MiniLayout::create([
      'id' => 'test',
      'admin_label' => 'Test',
      'required_context' => [
        'content' => ['label' => 'Content', 'type' => $context_type, 'required' => TRUE],
        'view_mode' => ['label' => 'View mode', 'type' => 'string', 'required' => TRUE],
      ],
      'sections' => [],
    ]);
    $mini_layout->save();
    $storage = $this->container->get('plugin.manager.layout_builder.section_storage')
      ->load('mini_layout', ['display' => EntityContext::fromEntity($mini_layout)]);

    $contexts = $storage->getContextsDuringPreview();
    $this->assertSame('default', $contexts['view_mode']->getContextValue());
    $this->assertSame($expected_bundle, $contexts['content']->getContextValue()->bundle());
  }

}
