<?php

namespace Drupal\Tests\context\Kernel;

use Drupal\block\Entity\Block;
use Drupal\context\Entity\Context;
use Drupal\context\Plugin\ContextReaction\Blocks;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Render\RenderContext;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Compares how Context places blocks against how core places them.
 *
 * Core is the oracle throughout. These tests never assert that Context should
 * behave in some way this test author picked; they assert that placing a block
 * through a context reaction produces the same render-array shape and the same
 * cacheability outcome as placing the identical block through core's block
 * layout. Any divergence is the finding.
 *
 * @group context
 */
#[Group('context')]
#[RunTestsInSeparateProcesses]
class BlocksReactionPlaceholderingTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'block',
    'context',
    'context_test_blocks',
  ];

  /**
   * The renderer.
   *
   * @var \Drupal\Core\Render\RendererInterface
   */
  protected $renderer;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installConfig(['system']);

    $this->container->get('theme_installer')->install(['stark']);
    $this->config('system.theme')->set('default', 'stark')->save();

    $this->renderer = $this->container->get('renderer');
  }

  /**
   * The blocks under test.
   *
   * @return array
   *   Test cases keyed by a readable name.
   */
  public static function blockProvider(): array {
    return [
      'plain' => ['context_test_plain'],
      'per user cache context' => ['context_test_per_user'],
      'max-age zero' => ['context_test_max_age_zero'],
      'top level lazy builder' => ['context_test_lazy_builder'],
      'empty, per user cache context' => ['context_test_empty_per_user'],
    ];
  }

  /**
   * An empty block must not lose the cacheability explaining why it is empty.
   *
   * Core issue 3081346 calls this out as the one case where a placed block's
   * cacheability genuinely has to survive: once build() returns nothing there
   * is no output left to carry the metadata, so it has to stay on the block's
   * own #cache. Any change that stops promoting block cacheability to the page
   * has to leave this intact.
   */
  public function testEmptyBlockKeepsItsCacheability(): void {
    $context = $this->contextBlockBuild('context_test_empty_per_user');

    $rendered = $context;
    $this->renderer->renderRoot($rendered);
    $metadata = CacheableMetadata::createFromRenderArray($rendered);

    $this->assertContains(
      'user',
      $metadata->getCacheContexts(),
      'An empty block lost its cache contexts, so nothing records that it varies per user.'
    );
    $this->assertContains(
      'context_test_empty_reason',
      $metadata->getCacheTags(),
      'An empty block lost its cache tags, so nothing will invalidate it when it stops being empty.'
    );
  }

  /**
   * Core and Context should agree on whether a block can be placeholdered.
   *
   * Placeholdering is gated entirely on #lazy_builder: see
   * \Drupal\Core\Render\PlaceholderGenerator::canCreatePlaceholder(). A block
   * without one cannot be sealed behind a placeholder no matter what its
   * cacheability says.
   *
   * @dataProvider blockProvider
   */
  #[DataProvider('blockProvider')]
  public function testCanCreatePlaceholderMatchesCore(string $plugin_id): void {
    $core = $this->coreBlockBuild($plugin_id);
    $context = $this->contextBlockBuild($plugin_id);

    $this->assertSame(
      isset($core['#lazy_builder']),
      isset($context['#lazy_builder']),
      sprintf('Block %s: core and Context disagree on whether the placed block has a #lazy_builder.', $plugin_id)
    );
  }

  /**
   * Core and Context should agree on the block's declared cacheability.
   *
   * @dataProvider blockProvider
   */
  #[DataProvider('blockProvider')]
  public function testBlockCacheabilityMatchesCore(string $plugin_id): void {
    $core = $this->coreBlockBuild($plugin_id);
    $context = $this->contextBlockBuild($plugin_id);

    $this->assertEqualsCanonicalizing(
      $core['#cache']['contexts'] ?? [],
      $context['#cache']['contexts'] ?? [],
      sprintf('Block %s: the placed block declares different cache contexts under Context than under core.', $plugin_id)
    );
    $this->assertSame(
      $core['#cache']['max-age'] ?? NULL,
      $context['#cache']['max-age'] ?? NULL,
      sprintf('Block %s: the placed block declares a different max-age under Context than under core.', $plugin_id)
    );
  }

  /**
   * A block's high cardinality cacheability must not reach the page build.
   *
   * The 'user' and 'session' contexts and a zero max-age are the
   * auto_placeholder_conditions in the renderer.config container parameter.
   * Core keeps them off the page by placeholdering the block. Whatever
   * mechanism Context uses, the outcome at the page level should be the same,
   * otherwise every block placed this way fragments the page cache per user or
   * makes the page uncacheable outright.
   *
   * @dataProvider blockProvider
   */
  #[DataProvider('blockProvider')]
  public function testPageLevelCacheabilityIsNotPoisoned(string $plugin_id): void {
    $page = $this->contextPageBuild($plugin_id);
    $metadata = CacheableMetadata::createFromRenderArray($page);

    $this->assertNotContains(
      'user',
      $metadata->getCacheContexts(),
      sprintf("Block %s: the 'user' cache context reached the page build, so every authenticated visitor gets their own page cache entry.", $plugin_id)
    );
    $this->assertNotSame(
      0,
      $metadata->getCacheMaxAge(),
      sprintf('Block %s: a zero max-age reached the page build, making the whole page uncacheable.', $plugin_id)
    );
  }

  /**
   * The blocks under test, with whether core placeholders each one.
   *
   * The expectation is stated explicitly, as well as compared against core,
   * so that the comparison can't pass vacuously with neither side
   * placeholdering anything.
   *
   * @return array
   *   Test cases keyed by a readable name.
   */
  public static function placeholderProvider(): array {
    return [
      'plain' => ['context_test_plain', FALSE],
      'per user cache context' => ['context_test_per_user', TRUE],
      'max-age zero' => ['context_test_max_age_zero', TRUE],
      'top level lazy builder' => ['context_test_lazy_builder', FALSE],
      'empty, per user cache context' => ['context_test_empty_per_user', TRUE],
    ];
  }

  /**
   * Core and Context should placeholder the same blocks when rendered.
   *
   * Unlike the other tests, this goes through the renderer, so it shows that
   * the renderer actually seals the block behind a placeholder rather than
   * only that the block could be.
   *
   * @dataProvider placeholderProvider
   */
  #[DataProvider('placeholderProvider')]
  public function testRendererPlaceholdersLikeCore(string $plugin_id, bool $expected): void {
    $core = $this->isPlaceholdered($this->coreBlockBuild($plugin_id));
    $context = $this->isPlaceholdered($this->contextBlockBuild($plugin_id));

    $this->assertSame($expected, $core, sprintf('Block %s: core did not placeholder the block as expected; the test fixture is wrong.', $plugin_id));
    $this->assertSame($core, $context, sprintf('Block %s: core and Context disagree on whether the rendered block was placeholdered.', $plugin_id));
  }

  /**
   * A placeholder for a block that has since gone away renders nothing.
   *
   * The lazy builder runs later than execute(), possibly from a cached
   * placeholder, so the block or its context may no longer exist.
   */
  public function testLazyBuilderToleratesMissingBlock(): void {
    $name = 'ctx_missing';
    $context = Context::create(['name' => $name, 'label' => 'Missing']);
    $context->addReaction(['id' => 'blocks']);
    $context->save();

    $this->assertSame([], Blocks::lazyBuilder('no-such-uuid', 'context_test_plain', $name));
    $this->assertSame([], Blocks::lazyBuilder('no-such-uuid', 'context_test_plain', 'no_such_context'));
  }

  /**
   * The main content block can be placed when no main content is passed.
   *
   * The main content block is built immediately rather than lazily, and must
   * still cope with execute() being called without main content.
   */
  public function testMainContentBlockWithoutMainContent(): void {
    $block = $this->contextBlockBuild('system_main_block', 'system');

    $this->assertArrayNotHasKey('#lazy_builder', $block, 'The main content block was built lazily.');
    $this->assertSame('system_main_block', $block['#plugin_id']);
  }

  /**
   * The #lazy_builder element has the shape hook_block_view_alter() expects.
   *
   * Moving construction into a lazy builder must not change what the element
   * looks like: the #block entity, the #configuration the plugin reports, the
   * contextual link and the #theme all stayed as they were before.
   */
  public function testLazyBuiltElementKeepsItsShape(): void {
    $name = 'ctx_shape';
    $context = Context::create(['name' => $name, 'label' => 'Shape']);
    $context->addReaction(['id' => 'blocks']);
    /** @var \Drupal\context\Plugin\ContextReaction\Blocks $reaction */
    $reaction = $context->getReaction('blocks');
    $uuid = $reaction->addBlock([
      'id' => 'context_test_plain',
      'theme' => 'stark',
      'region' => 'content',
      'custom_id' => 'shape_block',
      'context_id' => $name,
      'label' => 'Context placed',
      'label_display' => '0',
      'provider' => 'context_test_blocks',
      'css_class' => '',
      'unique' => 0,
      'weight' => 0,
    ]);
    $context->save();

    $element = Blocks::lazyBuilder($uuid, 'context_test_plain', $name);

    $this->assertSame('block', $element['#theme']);
    $this->assertSame('shape_block', $element['#id']);
    $this->assertInstanceOf(Block::class, $element['#block']);
    $this->assertSame('context_test_plain', $element['#block']->getPluginId());
    $this->assertSame($element['#block_plugin']->getConfiguration(), $element['#configuration']);
    $this->assertSame('context_test_blocks', $element['#configuration']['provider']);
    $this->assertSame($uuid, $element['#contextual_links']['context_block']['route_parameters']['block_id']);
    $this->assertSame([[Blocks::class, 'preRenderBlock']], $element['#pre_render']);
  }

  /**
   * Builds a block the way core's block layout does.
   *
   * @param string $plugin_id
   *   The block plugin to place.
   *
   * @return array
   *   The block's render array.
   */
  protected function coreBlockBuild(string $plugin_id): array {
    $block = Block::create([
      'id' => 'core_' . $this->shortName($plugin_id),
      'theme' => 'stark',
      'region' => 'content',
      'plugin' => $plugin_id,
      'settings' => [
        'id' => $plugin_id,
        'label' => 'Core placed',
        'provider' => 'context_test_blocks',
        'label_display' => '0',
      ],
    ]);
    $block->save();

    return $this->container->get('entity_type.manager')
      ->getViewBuilder('block')
      ->view($block, 'block');
  }

  /**
   * Builds the same block the way a context blocks reaction does.
   *
   * @param string $plugin_id
   *   The block plugin to place.
   * @param string $provider
   *   The module providing the block plugin.
   *
   * @return array
   *   The block's render array, pulled out of the region it was placed in.
   */
  protected function contextBlockBuild(string $plugin_id, string $provider = 'context_test_blocks'): array {
    $page = $this->contextPageBuild($plugin_id, $provider);

    $this->assertArrayHasKey('content', $page, 'The reaction placed the block into the content region.');
    $blocks = array_filter(
      $page['content'],
      fn ($key) => !str_starts_with((string) $key, '#'),
      ARRAY_FILTER_USE_KEY
    );
    $this->assertCount(1, $blocks, 'Exactly one block was placed.');

    return reset($blocks);
  }

  /**
   * Runs the blocks reaction and returns the resulting page build.
   *
   * @param string $plugin_id
   *   The block plugin to place.
   * @param string $provider
   *   The module providing the block plugin.
   *
   * @return array
   *   The page build the reaction returned.
   */
  protected function contextPageBuild(string $plugin_id, string $provider = 'context_test_blocks'): array {
    $name = 'ctx_' . $this->shortName($plugin_id);

    $context = Context::create([
      'name' => $name,
      'label' => 'Context for ' . $plugin_id,
    ]);
    $context->addReaction(['id' => 'blocks']);

    /** @var \Drupal\context\Plugin\ContextReaction\Blocks $reaction */
    $reaction = $context->getReaction('blocks');
    $reaction->addBlock([
      'id' => $plugin_id,
      'theme' => 'stark',
      'region' => 'content',
      'custom_id' => $name . '_block',
      'context_id' => $name,
      'label' => 'Context placed',
      'label_display' => '0',
      'provider' => $provider,
      'css_class' => '',
      'unique' => 0,
      'weight' => 0,
    ]);
    $context->save();

    return $reaction->execute([]);
  }

  /**
   * Renders an element below the root and reports whether it got placeholdered.
   *
   * Placeholders are only replaced at the root, so rendering below it leaves
   * any placeholder the renderer created in #attached.
   *
   * @param array $element
   *   The element to render.
   *
   * @return bool
   *   TRUE if the renderer replaced the element with a placeholder.
   */
  protected function isPlaceholdered(array $element): bool {
    $this->renderer->executeInRenderContext(new RenderContext(), function () use (&$element) {
      return $this->renderer->render($element);
    });
    return !empty($element['#attached']['placeholders']);
  }

  /**
   * Shortens a plugin id for use in entity ids.
   *
   * @param string $plugin_id
   *   The block plugin id.
   *
   * @return string
   *   The id without the shared test prefix.
   */
  protected function shortName(string $plugin_id): string {
    return str_replace('context_test_', '', $plugin_id);
  }

}
