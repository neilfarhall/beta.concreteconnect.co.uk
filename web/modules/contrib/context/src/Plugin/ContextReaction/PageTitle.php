<?php

namespace Drupal\context\Plugin\ContextReaction;

use Drupal\context\Attribute\ContextReaction;
use Drupal\context\ContextReactionPluginBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Provides a reaction that changes page title.
 */
#[ContextReaction(
  id: 'page_title',
  label: new TranslatableMarkup('Page title'),
)]
class PageTitle extends ContextReactionPluginBase {

  /**
   * {@inheritDoc}
   */
  public function summary() {
    return $this->t('Lets you override the page title');
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return [
      'page_title' => '',
    ] + parent::defaultConfiguration();
  }

  /**
   * {@inheritDoc}
   */
  public function execute() {
    $config = $this->getConfiguration();
    return $config['page_title'];
  }

  /**
   * {@inheritDoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $config = $this->getConfiguration();
    $form['page_title'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Page title'),
      '#default_value' => $config['page_title'] ?? '',
      '#description' => $this->t('Enter the title you wish to display.'),
    ];

    return $form;
  }

  /**
   * {@inheritDoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    $config['page_title'] = $form_state->getValue('page_title');
    $this->setConfiguration($config);
  }

}
