<?php

namespace Drupal\context\Plugin\ContextReaction;

use Drupal\context\Attribute\ContextReaction;
use Drupal\context\ContextReactionPluginBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a content reaction that will let you change theme.
 */
#[ContextReaction(
  id: 'theme',
  label: new TranslatableMarkup('Theme'),
)]
class Theme extends ContextReactionPluginBase {

  /**
   * The name of the admin theme.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected $configFactory;

  /**
   * The handler of the available themes.
   *
   * @var \Drupal\Core\Extension\ThemeHandlerInterface
   */
  protected $themeHandler;

  /**
   * The theme manager.
   *
   * @var \Drupal\Core\Theme\ThemeManagerInterface
   */
  protected $themeManager;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->configFactory = $container->get('config.factory');
    $instance->themeHandler = $container->get('theme_handler');
    $instance->themeManager = $container->get('theme.manager');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function summary() {
    return $this->t('Gives you ability to change theme.');
  }

  /**
   * Executes the plugin.
   */
  public function execute() {
    // @todo Implement execute() method.
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {

    $themes = $this->themeHandler->listInfo();
    $default_theme = $this->themeHandler->getDefault();
    $admin_theme = $this->configFactory->get('system.theme')->get('admin');

    $theme_options = [
      '_default' => $this->t('Default theme (@name)', ['@name' => $this->themeHandler->getName($default_theme)]),
      '_admin' => $this->t('Admin theme (@name)', ['@name' => $this->themeHandler->getName($admin_theme)]),
    ];

    foreach ($themes as $theme_id => $theme) {
      $theme_options[$theme_id] = $theme->info['name'];
    }
    $configuration = $this->getConfiguration();

    $form['theme'] = [
      '#type' => 'radios',
      '#options' => $theme_options,
      '#title' => $this->t('Select theme'),
      '#default_value' => $configuration['theme'] ?? $default_theme,
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    $configuration['theme'] = $form_state->getValue('theme');
    $configuration += $this->getConfiguration();
    $this->setConfiguration($configuration);
  }

}
