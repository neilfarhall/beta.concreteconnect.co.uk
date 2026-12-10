<?php

namespace Drupal\paragraph_blocks\Hook;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\paragraph_blocks\Entity\ParagraphBlocksEntity;
use Drupal\paragraph_blocks\Plugin\Field\FieldWidget\ParagraphBlocksInlineParagraphsWidget;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;

/**
 * Hook implementations for paragraph_blocks.
 */
class ParagraphBlocksHooks {
  use StringTranslationTrait;

  /**
   * Constructs a new ParagraphBlocksHooks object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler.
   * @param \Closure $labeller
   *   Returns the paragraph blocks labeller service.
   * @param \Closure $presaveHelper
   *   Returns the paragraph blocks entity presave helper service.
   */
  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected ModuleHandlerInterface $moduleHandler,
    // Closures keep these services from loading on every hook in this class:
    // the labeller reads the request and loads an entity when constructed.
    #[AutowireServiceClosure('paragraph_blocks.labeller')]
    protected \Closure $labeller,
    #[AutowireServiceClosure('paragraph_blocks.entity_presave_helper')]
    protected \Closure $presaveHelper,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help($route_name, RouteMatchInterface $route_match) {
    switch ($route_name) {
      // Main module help for the paragraph_blocks module.
      case 'help.page.paragraph_blocks':
        $output = '<h3>' . $this->t('About') . '</h3>';
        $output .= '<p>' . $this->t('The Paragraph Blocks module allows you to place each value of a multi-value paragraph field into a different block. And further it allows you to place paragraph fields from related entities in a similar manner. It does so by extending both paragraphs with an admin title that is only used in the UI for layout and extending layout builder by providing the blocks for placement.') . '</p>';
        return $output;
    }
  }

  /**
   * Implements hook_entity_base_field_info().
   */
  #[Hook('entity_base_field_info')]
  public function entityBaseFieldInfo(EntityTypeInterface $entity_type) {
    $fields = [];
    if ($entity_type->id() === 'paragraph') {
      $fields['admin_title'] = BaseFieldDefinition::create('string')->setLabel($this->t('Admin title'))->setDescription($this->t('The admin title is used to help identify paragraphs when using them as blocks.'))->setTranslatable(TRUE)->setRevisionable(TRUE)->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -10,
      ])->setDisplayConfigurable('form', TRUE);
    }
    return $fields;
  }

  /**
   * Implements hook_plugin_filter_TYPE__CONSUMER_alter().
   */
  #[Hook('plugin_filter_block__layout_builder_alter')]
  public function pluginFilterBlockLayoutBuilderAlter(array &$definitions, array $extra) {
    // Remove unused paragraphs and update the layout builder title from the
    // paragraph.
    /** @var \Drupal\paragraph_blocks\ParagraphBlocksLabeller $labeller */
    $labeller = ($this->labeller)();
    $labeller->hookLayoutBuilderChooseBlocksAlter($definitions);
  }

  /**
   * Implements hook_field_widget_info_alter().
   */
  #[Hook('field_widget_info_alter')]
  public function fieldWidgetInfoAlter(&$info) {
    $info['entity_reference_paragraphs']['class'] = ParagraphBlocksInlineParagraphsWidget::class;
  }

  /**
   * Implements hook_entity_type_alter().
   */
  #[Hook('entity_type_alter')]
  public function entityTypeAlter(&$entity_types) {
    // @todo Allow multiple modules to override this class (with reflection)?
    /** @var \Drupal\Core\Entity\EntityTypeInterface[] $entity_types */
    $entity_types['paragraph']->setClass(ParagraphBlocksEntity::class);
  }

  /**
   * Implements hook_form_FORM_ID_alter().
   */
  #[Hook('form_field_config_edit_form_alter')]
  public function formFieldConfigEditFormAlter(&$form, FormStateInterface $form_state) {
    // Add a checkbox to field config form to enable/disable paragraph blocks
    // for a paragraph field.
    /** @var \Drupal\Core\Field\FieldConfigInterface $field_config */
    $field_config = $form_state->getFormObject()->getEntity();
    $settings = $field_config->getSettings();
    if (isset($settings['handler']) && $settings['handler'] == 'default:paragraph') {
      $form['third_party_settings']['paragraph_blocks']['status'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Enable Paragraph Blocks'),
        '#default_value' => $field_config->getThirdPartySetting('paragraph_blocks', 'status', TRUE),
      ];
    }
  }

  /**
   * Implements hook_form_FORM_ID_alter() for the entity view display edit form.
   */
  #[Hook('form_entity_view_display_edit_form_alter')]
  public function formEntityViewDisplayEditFormAlter(&$form, FormStateInterface $form_state, $form_id) {
    $config = $this->configFactory->get('paragraph_blocks.settings');
    /** @var \Drupal\paragraph_blocks\ParagraphBlocksLabeller $labeller */
    $labeller = ($this->labeller)();
    if (!$config->get('individual_block_ui') && isset($form['layout']['layout_builder_restrictions'])) {
      $validate_submit = FALSE;
      $view_display = $form_state->getFormObject()->getEntity();
      $target_type = $view_display->getTargetEntityTypeId();
      $target_bundle = $view_display->getTargetBundle();
      foreach ($form['layout']['layout_builder_restrictions']['allowed_blocks']['Paragraphs']['available_blocks'] ?? [] as $plugin_id => &$element) {
        $plugin_info = $labeller->getPluginInfo($plugin_id);
        if ($plugin_info['count'] < 5) {
          continue;
        }
        if (!$labeller->paragraphFieldIsEnabled($plugin_id) || is_null($labeller->getParagraph($plugin_id))) {
          unset($form['layout']['layout_builder_restrictions']['allowed_blocks']['Paragraphs']['available_blocks'][$plugin_id]);
          continue;
        }
        if ($labeller->isParagraphField($plugin_id)) {
          if ($plugin_info['plugin_entity_type_id'] === $target_type && $plugin_info['plugin_field_bundle'] === $target_bundle) {
            if ($plugin_info['plugin_field_delta'] == 0) {
              // Remove the delta number and present the user a general option
              // to show/hide all widgets in the field.
              $element['#title'] = str_replace("0", "", $element['#title']);
              $validate_submit = TRUE;
            }
            else {
              // Hide from view but leave in array so that it can be passed
              // later to the validator.
              $element['#access'] = FALSE;
            }
          }
          else {
            // This is for another bundle/entity type, remove it.
            unset($form['layout']['layout_builder_restrictions']['allowed_blocks']['Paragraphs']['available_blocks'][$plugin_id]);
          }
        }
      }
      // We have at least one valid paragraph block field, so turn on our
      // validator to handle it.
      if ($validate_submit) {
        $form['#validate'][] = '_paragraph_blocks_form_entity_view_display_edit_form_validate';
      }
    }
  }

  /**
   * Implements hook_field_widget_WIDGET_TYPE_form_alter().
   */
  #[Hook('field_widget_paragraphs_form_alter')]
  public function fieldWidgetParagraphsFormAlter(&$element, FormStateInterface $form_state, $context) {
    _paragraph_blocks_process_widget_form($element, $form_state, $context);
  }

  /**
   * Implements hook_field_widget_WIDGET_TYPE_form_alter().
   */
  #[Hook('field_widget_entity_reference_paragraphs_form_alter')]
  public function fieldWidgetEntityReferenceParagraphsFormAlter(&$element, FormStateInterface $form_state, $context) {
    _paragraph_blocks_process_widget_form($element, $form_state, $context);
  }

  /**
   * Implements hook_entity_presave().
   */
  #[Hook('entity_presave')]
  public function entityPresave(EntityInterface $entity) {
    if (method_exists($entity, 'isSyncing') && $entity->isSyncing()) {
      // For the case where we have Workspace being published, doing the logic
      // beyond this breaks the appearance of paragraphs in the page when it is
      // deployed to the Live workspace. Workspaces sets that it is syncing, and
      // we'll use that to prevent proceeding and causing our paragraphs to have
      // incorrect order in the layout.
      //
      // One thing I'm uncertain of is if using this flag causes issues in other
      // cases where the syncing flag might be used. Info on sync:
      // https://www.drupal.org/project/drupal/issues/2985297
      //
      return;
    }
    // Check if entity is using layout builder.
    if (method_exists($entity, 'hasField') && $entity->hasField('layout_builder__layout')) {
      /** @var \Drupal\paragraph_blocks\ParagraphBlocksEntityPresaveHelper $presave_helper */
      $presave_helper = ($this->presaveHelper)();
      $presave_helper->setEntity($entity);
      $presave_helper->updateLayoutBuilderConfiguration();
    }
  }

  /**
   * Implements hook_form_FORM_ID_alter().
   */
  #[Hook('form_paragraphs_type_form_alter')]
  public function formParagraphsTypeFormAlter(&$form, FormStateInterface $form_state) {
    // Adds paragraph type grouping to the form.
    /** @var \Drupal\paragraphs\ParagraphsTypeInterface $paragraph_type */
    $paragraph_type = $form_state->getFormObject()->getEntity();
    $form['#entity_builders'][] = 'paragraph_blocks_form_paragraphs_type_form_builder';
    $form['default_admin_title'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Default admin title'),
      '#description' => $this->t('Set a default admin title for this paragraph type. The total aggregated output of each admin title is truncated to 100 characters.'),
      '#default_value' => $paragraph_type->getThirdPartySetting('paragraph_blocks', 'default_admin_title', ''),
    ];
    if ($this->moduleHandler->moduleExists('token')) {
      $form['default_admin_title']['#element_validate'][] = 'token_element_validate';
      $form['default_admin_title']['#description'] .= ' ' . $this->t('You can use tokens such as [paragraph:field_text]. The replaced token values will be calculated when truncating the field and might be trimmed in the field output.');
      $form['default_admin_title_help'] = [
        '#theme' => 'token_tree_link',
        '#token_types' => 'all',
        '#global_types' => TRUE,
      ];
    }
  }

  /**
   * Implements hook_field_widget_complete_form_alter().
   */
  #[Hook('field_widget_complete_form_alter')]
  public function fieldWidgetCompleteFormAlter(&$field_widget_complete_form, FormStateInterface $form_state, $context) {
    if (!$this->moduleHandler->moduleExists('token')) {
      return;
    }
    if (isset($context['items']) && $context['items']->getName() === 'admin_title' && $context['items']->getEntity()->getEntityTypeId() === 'paragraph') {
      $field_widget_complete_form["widget"][0]["value"]['#element_validate'] = [
        'token_element_validate',
      ];
      $field_widget_complete_form["widget"][] = [
        '#theme' => 'token_tree_link',
        '#token_types' => 'all',
        '#global_types' => TRUE,
      ];
    }
  }

}
