<?php

namespace Drupal\prelinker\Form;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Condition\ConditionManager;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityForm;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Form\SubformState;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Plugin\Context\ContextRepositoryInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The form to add/edit preconnect domains.
 */
class PreconnectForm extends EntityForm {

  /**
   * Cache object from dependency injection.
   *
   * @var \Drupal\Core\Cache\CacheBackendInterface
   */
  protected $cache;

  /**
   * Entity type manager object from dependency injection.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The condition plugin manager.
   *
   * @var \Drupal\Core\Condition\ConditionManager
   */
  protected $conditionManager;

  /**
   * The context repository service.
   *
   * @var \Drupal\Core\Plugin\Context\ContextRepositoryInterface
   */
  protected $contextRepository;

  /**
   * The language manager service.
   *
   * @var \Drupal\Core\Language\LanguageManagerInterface
   */
  protected $languageManager;

  /**
   * The config factory service.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected $configFactory;

  /**
   * Constructs a PreconnectForm object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Cache\CacheBackendInterface $cache
   *   The cache service.
   * @param \Drupal\Core\Condition\ConditionManager $conditionManager
   *   The condition plugin manager.
   * @param \Drupal\Core\Plugin\Context\ContextRepositoryInterface $contextRepository
   *   The context repository service.
   * @param \Drupal\Core\Language\LanguageManagerInterface $languageManager
   *   The language manager service.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory service.
   */
  public function __construct(
    EntityTypeManagerInterface $entityTypeManager,
    CacheBackendInterface $cache,
    ConditionManager $conditionManager,
    ContextRepositoryInterface $contextRepository,
    LanguageManagerInterface $languageManager,
    ConfigFactoryInterface $configFactory,
  ) {
    $this->entityTypeManager = $entityTypeManager;
    $this->cache = $cache;
    $this->conditionManager = $conditionManager;
    $this->contextRepository = $contextRepository;
    $this->languageManager = $languageManager;
    $this->configFactory = $configFactory;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('cache.data'),
      $container->get('plugin.manager.condition'),
      $container->get('context.repository'),
      $container->get('language_manager'),
      $container->get('config.factory'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state) {
    $form = parent::form($form, $form_state);

    $preconnect = $this->entity;

    if ($this->operation == 'edit') {
      $form['#title'] = $this->t('Edit Preconnect Domain: @name', ['@name' => $preconnect->label()]);
    }
    else {
      $form['#title'] = $this->t('Add Preconnect Domain');
    }

    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Name'),
      '#maxlength' => 255,
      '#default_value' => $preconnect->get('label'),
      '#placeholder' => $this->t("Description"),
      '#required' => TRUE,
    ];

    $form['domain'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Domain'),
      '#description' => $this->t('Enter the domain without http:// or https://'),
      '#maxlength' => 255,
      '#default_value' => $preconnect->get('domain'),
      '#placeholder' => $this->t("Domain without http:// or https://"),
      '#required' => TRUE,
    ];

    $form['id'] = [
      '#type' => 'machine_name',
      '#default_value' => $preconnect->id(),
      '#machine_name' => [
        'exists' => [$this, 'exist'],
        'source' => ['label'],
      ],
      '#disabled' => !$preconnect->isNew(),
    ];

    $form['visibility'] = [
      '#type' => 'details',
      '#title' => $this->t('Visibility'),
      '#open' => TRUE,
      '#tree' => TRUE,
    ];

    $stored_visibility = $preconnect->get('visibility') ?? [];
    $gathered_contexts = $this->contextRepository->getAvailableContexts();
    $definitions = $this->conditionManager->getFilteredDefinitions('prelinker', $gathered_contexts);

    $default_theme = $this->configFactory->get('system.theme')->get('default');
    foreach ($definitions as $condition_id => $definition) {
      if ($condition_id === 'language' && !$this->languageManager->isMultilingual()) {
        continue;
      }
      try {
        $initial_config = $stored_visibility[$condition_id] ?? [];
        if ($condition_id === 'current_theme' && empty($initial_config)) {
          $initial_config = ['theme' => $default_theme];
        }
        $condition = $this->conditionManager->createInstance($condition_id, $initial_config);
      }
      catch (\Exception $e) {
        continue;
      }
      $form_state->set(['conditions', $condition_id], $condition);
      $form['visibility'][$condition_id] = [];
      $subform_state = SubformState::createForSubform($form['visibility'][$condition_id], $form, $form_state);
      $form['visibility'][$condition_id] = $condition->buildConfigurationForm($form['visibility'][$condition_id], $subform_state);
      $form['visibility'][$condition_id]['#type'] = 'details';
      $form['visibility'][$condition_id]['#title'] = $definition['label'];
      $form['visibility'][$condition_id]['#open'] = isset($stored_visibility[$condition_id]);
    }

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state) {
    try {
      $preconnect = $this->entity;

      $preconnect->clearVisibilityConditions();
      $default_theme = $this->configFactory->get('system.theme')->get('default');
      foreach (($form_state->getValue('visibility') ?? []) as $condition_id => $values) {
        $condition = $form_state->get(['conditions', $condition_id]);
        if ($condition === NULL) {
          continue;
        }
        $condition->submitConfigurationForm(
          $form['visibility'][$condition_id],
          SubformState::createForSubform($form['visibility'][$condition_id], $form, $form_state)
        );
        $config = $condition->getConfiguration();
        if ($condition_id === 'current_theme' && ($config['theme'] ?? '') === $default_theme) {
          continue;
        }
        $preconnect->getVisibilityConditions()->addInstanceId($condition_id, $config);
      }

      $status = $preconnect->save();

      if ($status) {
        $this->messenger()->addMessage(
          $this->t(
            'Saved the %label Preconnect Domain.',
            ['%label' => $preconnect->label()]
          )
        );
      }
      else {
        $this->messenger()->addMessage(
          $this->t(
            'The %label Preconnect Domain was not saved.',
            ['%label' => $preconnect->label()]
          )
        );
      }
      $this->cache->delete('prelinker_config');
      $form_state->setRedirect('entity.preconnect.collection');
      return SAVED_UPDATED;
    }
    catch (EntityStorageException $ex) {
      $this->messenger()->addMessage(
        $this->t(
          'The %label Preconnect Domain Already Exist.',
          ['%label' => $preconnect->label()]
        )
      );
      $form_state->setRedirect('entity.preconnect.collection');
      return -1;
    }
  }

  /**
   * Helper function to check whether an entity exists.
   *
   * @param string $id
   *   The Preconnect entity machine name.
   *
   * @return bool
   *   Returns true if machine name already exist.
   *
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   * @throws \Drupal\Component\Plugin\Exception\PluginNotFoundException
   */
  public function exist($id) {
    $entity = $this->entityTypeManager->getStorage('preconnect')->getQuery()
      ->condition('id', $id)
      ->accessCheck(FALSE)
      ->execute();
    return (bool) $entity;
  }

}
