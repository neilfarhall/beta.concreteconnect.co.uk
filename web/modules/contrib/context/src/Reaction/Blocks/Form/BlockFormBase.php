<?php

namespace Drupal\context\Reaction\Blocks\Form;

use Drupal\block\Entity\Block;
use Drupal\Component\Utility\Html;
use Drupal\context\Form\AjaxFormTrait;
use Drupal\context\ContextInterface;
use Drupal\context\SystemRegionListTrait;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\CloseModalDialogCommand;
use Drupal\Core\Ajax\MessageCommand;
use Drupal\Core\Ajax\RemoveCommand;
use Drupal\Core\Ajax\ReplaceCommand;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormState;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Form\SubformState;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Plugin\ContextAwarePluginInterface;
use Drupal\Core\Render\Element\StatusMessages;
use Drupal\Core\Url;
use Drupal\Core\Block\BlockManagerInterface;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\Form\FormBuilderInterface;
use Drupal\Core\Plugin\Context\ContextRepositoryInterface;
use Drupal\context\ContextManager;
use Drupal\context\ContextReactionManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Provides a Block Form Base for blocks reactions.
 */
abstract class BlockFormBase extends FormBase {

  use AjaxFormTrait;
  use AutowireTrait;
  use SystemRegionListTrait;

  /**
   * The plugin being configured.
   *
   * @var \Drupal\Core\Block\BlockPluginInterface
   */
  protected $block;

  /**
   * The context entity the reaction belongs to.
   *
   * @var \Drupal\context\ContextInterface
   */
  protected $context;

  /**
   * The blocks reaction this block should be added to.
   *
   * @var \Drupal\context\Plugin\ContextReaction\Blocks
   */
  protected $reaction;

  /**
   * The block manager.
   *
   * @var \Drupal\Core\Block\BlockManagerInterface
   */
  protected $blockManager;

  /**
   * The Drupal context repository.
   *
   * @var \Drupal\Core\Plugin\Context\ContextRepositoryInterface
   */
  protected $contextRepository;

  /**
   * The handler of the available themes.
   *
   * @var \Drupal\Core\Extension\ThemeHandlerInterface
   */
  protected $themeHandler;

  /**
   * The form builder.
   *
   * @var \Drupal\Core\Form\FormBuilderInterface
   */
  protected $formBuilder;

  /**
   * The context reaction manager.
   *
   * @var \Drupal\context\ContextReactionManager
   */
  protected $contextReactionManager;

  /**
   * The Context modules context manager.
   *
   * @var \Drupal\context\ContextManager
   */
  protected $contextManager;

  /**
   * The current request.
   *
   * @var \Symfony\Component\HttpFoundation\Request
   */
  protected $request;

  /**
   * The module handler.
   *
   * @var \Drupal\Core\Extension\ModuleHandlerInterface
   */
  protected $moduleHandler;

  /**
   * Constructs a new BlockFormBase.
   *
   * @param \Drupal\Core\Block\BlockManagerInterface $blockManager
   *   The block manager.
   * @param \Drupal\Core\Plugin\Context\ContextRepositoryInterface $contextRepository
   *   The Drupal context repository.
   * @param \Drupal\Core\Extension\ThemeHandlerInterface $themeHandler
   *   The handler of the available themes.
   * @param \Drupal\Core\Form\FormBuilderInterface $formBuilder
   *   The form builder.
   * @param \Drupal\context\ContextReactionManager $contextReactionManager
   *   The context reaction manager.
   * @param \Drupal\context\ContextManager $contextManager
   *   The Context modules context manager.
   * @param \Symfony\Component\HttpFoundation\RequestStack $requestStack
   *   The request stack.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler.
   */
  public function __construct(
    BlockManagerInterface $blockManager,
    ContextRepositoryInterface $contextRepository,
    ThemeHandlerInterface $themeHandler,
    FormBuilderInterface $formBuilder,
    #[Autowire(service: 'plugin.manager.context_reaction')]
    ContextReactionManager $contextReactionManager,
    #[Autowire(service: 'context.manager')]
    ContextManager $contextManager,
    RequestStack $requestStack,
    ModuleHandlerInterface $moduleHandler,
  ) {
    $this->blockManager = $blockManager;
    $this->contextRepository = $contextRepository;
    $this->themeHandler = $themeHandler;
    $this->formBuilder = $formBuilder;
    $this->contextReactionManager = $contextReactionManager;
    $this->contextManager = $contextManager;
    $this->request = $requestStack->getCurrentRequest();
    $this->moduleHandler = $moduleHandler;
  }

  /**
   * Prepares the block plugin based on the block ID.
   *
   * @param string $block_id
   *   Either a block ID, or the plugin ID used to create a new block.
   *
   * @return \Drupal\Core\Block\BlockPluginInterface
   *   The block plugin.
   */
  abstract protected function prepareBlock($block_id);

  /**
   * Get the value to use for the submit button.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   An object that, when cast to a string, returns the translated string.
   */
  abstract protected function getSubmitValue();

  /**
   * Form constructor.
   *
   * @param array $form
   *   An associative array containing the structure of the form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   * @param \Drupal\context\ContextInterface $context
   *   The context the reaction belongs to.
   * @param string|null $reaction_id
   *   The ID of the blocks reaction the block should be added to.
   * @param string|null $block_id
   *   The ID of the block to show a configuration form for.
   *
   * @return array
   *   The form structure.
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?ContextInterface $context = NULL, $reaction_id = NULL, $block_id = NULL) {
    $this->context = $context;

    $this->reaction = $this->context->getReaction($reaction_id);
    $this->block = $this->prepareBlock($block_id);

    // If a theme was defined in the query use this theme for the block
    // otherwise use the default theme.
    $theme = $this->getRequest()->query->get('theme', $this->themeHandler->getDefault());

    // Some blocks require the theme name in the form state like Site Branding.
    $form_state->set('block_theme', $theme);

    // Some blocks require contexts, set a temporary value with gathered
    // contextual values.
    $form_state->setTemporaryValue('gathered_contexts', $this->contextRepository->getAvailableContexts());

    $configuration = $this->block->getConfiguration();

    $form['#tree'] = TRUE;

    $form['settings'] = $this->block->buildConfigurationForm([], $form_state);

    $form['settings']['id'] = [
      '#type' => 'value',
      '#value' => $this->block->getPluginId(),
    ];

    $form['custom_id'] = [
      '#type' => 'machine_name',
      '#maxlength' => 64,
      '#description' => $this->t('A unique name for this block instance. Must be alpha-numeric and underscore separated.'),
      '#default_value' => $configuration['custom_id'] ?? preg_replace("/\W+/", "_", $this->block->getPluginId()),
      '#machine_name' => [
        'source' => ['settings', 'label'],
        'exists' => [$this, 'customIdExists'],
      ],
      '#required' => TRUE,
    ];

    $form['region'] = [
      '#type' => 'select',
      '#title' => $this->t('Region'),
      '#description' => $this->t('Select the region where this block should be displayed.'),
      '#options' => $this->getSystemRegionList($theme),
      '#default_value' => $configuration['region'] ?? '',
    ];

    $form['unique'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Unique'),
      '#description' => $this->t('Check if the block should be uniquely placed. This means that the block can not be overridden by other blocks of the same type in the selected region. Most often you want this checked if a block unintentionally contains the same content as another block on the same page.'),
      '#default_value' => $configuration['unique'] ?? FALSE,
    ];

    $form['theme'] = [
      '#type' => 'value',
      '#value' => $theme,
    ];

    $form['css_class'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Block Class'),
      '#default_value' => $configuration['css_class'] ?? '',
    ];

    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->getSubmitValue(),
      '#button_type' => 'primary',
      '#ajax' => [
        'callback' => '::submitFormAjax',
      ],
    ];

    // Remove ajax from submit, if this is not ajax request.
    if (!$this->request->isXmlHttpRequest()) {
      unset($form['actions']['submit']['#ajax']);
    }

    // Disable cache on form to prevent ajax forms from failing.
    $form_state->disableCache();

    // Call hook_form_alter and hook_form_block_form_alter so form alter hooks
    // changing the block_form will also be called here for e.g. adding
    // third party settings.
    $dummy_form_id = 'block_form';
    $form['#form_id'] = $this->getFormId();
    $form['#id'] = Html::getUniqueId($form['#form_id']);
    $this->moduleHandler->alter(['form', 'form_block_form'], $form, $form_state, $dummy_form_id);

    return $form;
  }

  /**
   * Form validation handler.
   *
   * @param array $form
   *   An associative array containing the structure of the form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    $settings = (new FormState())->setValues($form_state->getValue('settings'));

    // Call the plugin validate handler.
    $this->block->validateConfigurationForm($form['settings'], $settings);

    // Update the original form values, including errors.
    $form_state->setValue('settings', $settings->getValues());
    foreach ($settings->getErrors() as $name => $error) {
      $form_state->setErrorByName($name, $error);
    }
  }

  /**
   * Form submission handler.
   *
   * @param array $form
   *   An associative array containing the structure of the form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $settings = SubformState::createForSubform($form['settings'], $form, $form_state);

    // Call the plugin submit handler.
    $this->block->submitConfigurationForm($form, $settings);

    // Update the original form values.
    $form_state->setValue('settings', $settings->getValues());

    // Add available contexts if this is a context aware block.
    if ($this->block instanceof ContextAwarePluginInterface) {
      $this->block->setContextMapping($form_state->getValue(['settings', 'context_mapping'], []));
    }

    $configuration = array_merge($this->block->getConfiguration(), [
      'custom_id' => $form_state->getValue('custom_id'),
      'region' => $form_state->getValue('region'),
      'theme' => $form_state->getValue('theme'),
      'css_class' => $form_state->getValue('css_class'),
      'unique' => $form_state->getValue('unique'),
      'context_id' => $this->context->id(),
      'third_party_settings' => $form_state->getValue('third_party_settings', []),
    ]);

    // Add/Update the block.
    if (!isset($configuration['uuid'])) {
      $this->reaction->addBlock($configuration);
    }
    else {
      $this->reaction->updateBlock($configuration['uuid'], $configuration);
    }

    $this->context->save();

    // A machine name shared with a block in another context is allowed, since
    // the contexts may never be active on the same page. Warn so the user can
    // check, because if they are, the blocks can get the same HTML ID.
    $contexts = $this->getOtherContextsUsingCustomId($configuration['custom_id'], $configuration['theme']);
    if ($contexts) {
      $this->messenger()->addWarning($this->t('The machine name %name is also used by a block for the same theme in: %contexts. If these contexts can be active on the same page as %context, the blocks may get the same HTML ID.', [
        '%name' => $configuration['custom_id'],
        '%contexts' => implode(', ', $contexts),
        '%context' => $this->context->label(),
      ]));
    }

    $form_state->setRedirectUrl(Url::fromRoute('entity.context.edit_form', [
      'context' => $this->context->id(),
    ]));
  }

  /**
   * Handle when the form is submitted trough AJAX.
   *
   * @return \Drupal\Core\Ajax\AjaxResponse
   *   An AJAX response.
   */
  public function submitFormAjax(array &$form, FormStateInterface $form_state) {
    $response = new AjaxResponse();

    if ($form_state->getErrors()) {
      $messages = StatusMessages::renderMessages(NULL);
      $output[] = $messages;
      $output[] = $form;
      $form_class = '.' . str_replace('_', '-', $form_state->getFormObject()->getFormId());
      // Remove any previously added error messages.
      $response->addCommand(new RemoveCommand('#drupal-modal .messages--error'));
      // Replace old form with new one and with error message.
      $response->addCommand(new ReplaceCommand($form_class, $output));
    }
    else {
      $form = $this->contextManager->getForm($this->context, 'edit');
      $response->addCommand(new CloseModalDialogCommand());
      $response->addCommand(new ReplaceCommand('#context-reactions', $form['reactions']));

      // The page is not reloaded, so show any warnings now instead of leaving
      // them for the next page view.
      $warnings = $this->messenger()->deleteByType(MessengerInterface::TYPE_WARNING);
      foreach ($warnings as $delta => $warning) {
        $response->addCommand(new MessageCommand($warning, NULL, ['type' => 'warning'], $delta === 0));
      }
    }

    return $response;
  }

  /**
   * Checks whether a block machine name is already used in this reaction.
   *
   * The machine name becomes the block's HTML ID, so it only has to be unique
   * among the other blocks placed for the same theme in this reaction.
   *
   * @param string $value
   *   The submitted machine name.
   * @param array $element
   *   The machine name form element.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   *
   * @return bool
   *   TRUE if another block in this reaction and theme uses the machine name.
   */
  public function customIdExists($value, array $element, FormStateInterface $form_state): bool {
    $current_uuid = $this->block->getConfiguration()['uuid'] ?? NULL;
    $theme = $form_state->getValue('theme');

    foreach ($this->reaction->getBlocks() as $block) {
      $configuration = $block->getConfiguration();
      if (($configuration['uuid'] ?? NULL) === $current_uuid) {
        continue;
      }
      if (($configuration['custom_id'] ?? NULL) === $value && ($configuration['theme'] ?? NULL) === $theme) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Gets the other contexts with a block using a machine name in a theme.
   *
   * @param string $custom_id
   *   The block machine name.
   * @param string $theme
   *   The theme the block is placed for.
   *
   * @return string[]
   *   The labels of the other contexts, keyed by context ID.
   */
  protected function getOtherContextsUsingCustomId(string $custom_id, string $theme): array {
    $labels = [];

    foreach ($this->contextManager->getContexts() as $context) {
      if ($context->id() === $this->context->id() || !$context->hasReaction('blocks')) {
        continue;
      }

      foreach ($context->getReaction('blocks')->getBlocks() as $block) {
        $configuration = $block->getConfiguration();
        if (($configuration['custom_id'] ?? NULL) === $custom_id && ($configuration['theme'] ?? NULL) === $theme) {
          $labels[$context->id()] = $context->label();
          break;
        }
      }
    }

    return $labels;
  }

  /**
   * Returns a block entity based on the configured values in context.
   *
   * Method that can be used by modules depending on
   * hook_form_block_form_alter(). Since that form is an entity form, the
   * getEntity method is available. Since hook_form_block_form_alter is also
   * called in this form, this will break modules depending on this method.
   *
   * @return \Drupal\block\BlockInterface
   *   A block entity.
   */
  public function getEntity() {
    return Block::create($this->block->getConfiguration() + ['plugin' => $this->block->getPluginId()]);
  }

}
