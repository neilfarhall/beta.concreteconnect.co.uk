<?php

namespace Drupal\context\Plugin\ContextReaction;

use Drupal\context\Attribute\ContextReaction;
use Drupal\context\ContextReactionPluginBase;
use Drupal\context\SystemRegionListTrait;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a content reaction that will let you disable regions.
 */
#[ContextReaction(
  id: 'regions',
  label: new TranslatableMarkup('Regions'),
)]
class Regions extends ContextReactionPluginBase {

  use SystemRegionListTrait;

  /**
   * An array of regions to be disabled with this reaction.
   *
   * @var array
   */
  protected $regions = [];

  /**
   * The theme manager.
   *
   * @var \Drupal\Core\Theme\ThemeManagerInterface
   */
  protected $themeManager;

  /**
   * The handler of the available themes.
   *
   * @var \Drupal\Core\Extension\ThemeHandlerInterface
   */
  protected $themeHandler;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->themeManager = $container->get('theme.manager');
    $instance->themeHandler = $container->get('theme_handler');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function summary() {
    return $this->t('Lets you remove regions from selected theme.');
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

    // Build configuration form for each installed theme.
    foreach ($themes as $theme_id => $theme) {
      if ($theme_id == $default_theme) {
        $title = $this->t('Disable Regions in %theme (Default)', [
          '%theme' => $theme->info['name'],
        ]);
      }
      else {
        $title = $this->t('Disable Regions in %theme', [
          '%theme' => $theme->info['name'],
        ]);
      }

      $form[$theme_id] = [
        '#type' => 'details',
        '#title' => $title,
        '#weight' => 5,
        '#open' => FALSE,
      ];

      // Get regions of the theme.
      $regions = $this->getSystemRegionList($theme_id);

      // Get disabled regions.
      $disabled_regions = $this->getDisabledRegions();

      $form[$theme_id]['regions'] = [
        '#type' => 'checkboxes',
        '#options' => $regions,
        '#title' => $this->t('Disable the following'),
        '#default_value' => $disabled_regions[$theme_id] ?? [],
      ];
    }
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    $themes = $form_state->getValues();
    if (is_array($themes)) {
      foreach ($themes as $theme_name => $region) {
        $disabled_regions = array_keys(array_filter($region['regions']));
        if (!empty($disabled_regions)) {
          $configuration['regions'][$theme_name] = $disabled_regions;
          $configuration += $this->getConfiguration();
        }
        else {
          $configuration['regions'][$theme_name] = [];
          $configuration += $this->getConfiguration();
        }
        $this->setConfiguration($configuration);
      }
    }
  }

  /**
   * Get disabled regions.
   */
  protected function getDisabledRegions() {
    $configurations = $this->getConfiguration();
    return $configurations['regions'] ?? [];
  }

}
