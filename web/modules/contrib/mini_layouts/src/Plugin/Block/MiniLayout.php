<?php

namespace Drupal\mini_layouts\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Plugin\Context\Context;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\Plugin\Context\EntityContext;
use Drupal\Core\Plugin\ContextAwarePluginInterface;
use Drupal\layout_builder\SectionStorage\SectionStorageManagerInterface;
use Drupal\mini_layouts\Plugin\Deriver\MiniLayoutBlockDeriver;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Core\Plugin\Context\ContextRepositoryInterface;

/**
 * Class MiniLayout
 *
 * @package Drupal\mini_layouts\Plugin\Block
 */
#[Block(
  id: 'mini_layout',
  deriver: MiniLayoutBlockDeriver::class,
)]
class MiniLayout extends BlockBase implements ContextAwarePluginInterface, ContainerFactoryPluginInterface {

  /**
   * @var Drupal\Core\Entity\EntityTypeManagerInterface;
   */
  protected $entityTypeManager;  

  /**
   * @var \Drupal\layout_builder\SectionStorage\SectionStorageManagerInterface
   */
  protected $sectionStorageManager;

  /**
   * The context repository service.
   *
   * @var \Drupal\Core\Plugin\Context\ContextRepositoryInterface
   */
  protected $contextRepository;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('entity_type.manager'),
      $container->get('plugin.manager.layout_builder.section_storage'),
      $container->get('context.repository')
    );
  }

  public function __construct(array $configuration, $plugin_id, $plugin_definition, EntityTypeManagerInterface $entity_type_manager, SectionStorageManagerInterface $section_storage_manager, ContextRepositoryInterface $context_repository) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);

    $this->entityTypeManager = $entity_type_manager;
    $this->sectionStorageManager = $section_storage_manager;
    $this->contextRepository = $context_repository;
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    $form = parent::buildConfigurationForm($form, $form_state);

    // The parent display's view mode is always the right one, so don't offer
    // a choice for it.
    if (array_key_exists('view_mode', $form['context_mapping']['view_mode']['#options'] ?? [])) {
      $form['context_mapping']['view_mode'] = [
        '#type' => 'value',
        '#value' => 'view_mode',
      ];
    }

    return $form;
  }

  /**
   * Builds and returns the renderable array for this block plugin.
   *
   * If a block should not be rendered because it has no content, then this
   * method must also ensure to return no content: it must then only return an
   * empty array, or an empty array with #cache set (with cacheability metadata
   * indicating the circumstances for it being empty).
   *
   * @return array
   *   A renderable array representing the content of the block.
   *
   * @see \Drupal\block\BlockViewBuilder
   */
  public function build() {
    /** @var \Drupal\mini_layouts\Entity\MiniLayout $mini_layout */
    $mini_layout = $this->entityTypeManager
      ->getStorage('mini_layout')
      ->load($this->getPluginDefinition()['mini_layout']);

    $contexts = $this->getContexts() + $this->contextRepository->getAvailableContexts();
    // Field blocks require a view mode. Use the parent display's when there is
    // one, for example in Layout Builder, otherwise "default".
    if (!isset($contexts['view_mode']) || !$contexts['view_mode']->hasContextValue()) {
      $contexts['view_mode'] = new Context(new ContextDefinition('string'), 'default');
    }
    $contexts['display'] = EntityContext::fromEntity($mini_layout);
    $contexts['layout_builder.entity'] = EntityContext::fromEntity($mini_layout);

    // Get section storage to pass to contexts hook.
    $cacheability = new CacheableMetadata();
    $storage = $this->sectionStorageManager->findByContext($contexts, $cacheability);

    // Allow modules to alter the contexts available. Pass the section storage
    // as context so that DefaultsSectionStorage's thirdPartySettings can be
    // used to influence contexts.
    \Drupal::moduleHandler()->alter('layout_builder_view_context', $contexts, $storage);

    $build = [];
    foreach ($storage->getSections() as $delta => $section) {
      $build[$delta] = $section->toRenderArray($contexts);
    }

    // The render array is built based on decisions made by @SectionStorage
    // plugins and therefore it needs to depend on the accumulated
    // cacheability of those decisions.
    $cacheability->applyTo($build);

    return $build;
  }

}
