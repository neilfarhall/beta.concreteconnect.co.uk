<?php

namespace Drupal\context\Plugin\ContextReaction;

use Drupal\context\Attribute\ContextReaction;
use Drupal\context\ContextReactionPluginBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a reaction that sets the active menu link in one or more menus.
 *
 * The active link, and its parents, form the menu active trail. Themes use
 * the trail to highlight menu items, and menu blocks use it to decide which
 * items to expand. Each selected link applies only to its own menu, so at
 * most one link per menu can be selected.
 *
 * @see \Drupal\context\ContextMenuActiveTrail
 */
#[ContextReaction(
  id: 'menu',
  label: new TranslatableMarkup('Menu'),
)]
class Menu extends ContextReactionPluginBase {

  /**
   * The menu parent form selector service.
   *
   * @var \Drupal\Core\Menu\MenuParentFormSelector
   */
  protected $menuParentFormSelector;

  /**
   * The menu link plugin manager.
   *
   * @var \Drupal\Core\Menu\MenuLinkManagerInterface
   */
  protected $menuLinkManager;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->menuParentFormSelector = $container->get('menu.parent_form_selector');
    $instance->menuLinkManager = $container->get('plugin.manager.menu.link');
    $instance->entityTypeManager = $container->get('entity_type.manager');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function summary() {
    return $this->t('Sets the active menu item, at most one per menu, when this context is active.');
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return [
      'menu' => [],
    ] + parent::defaultConfiguration();
  }

  /**
   * {@inheritdoc}
   */
  public function execute(array &$vars = []) {
    $config = $this->getConfiguration();
    return $config['menu'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $config = $this->getConfiguration();
    $form['menu_items'] = [
      '#title' => $this->t('Menu'),
      '#type' => 'select',
      '#options' => $this->getMenuItemOptions(),
      '#multiple' => TRUE,
      '#default_value' => $config['menu'] ?? '',
      '#size' => 15,
      '#description' => $this->t('Choose the menu item to treat as the current page while this context is active. The item and its parents are marked as the active trail, so themes can highlight them and menu blocks expand to show them. Select at most one item per menu; to set the active item in several menus, select one in each.'),
    ];

    return $form;
  }

  /**
   * Gets the menu item options, grouped by menu.
   *
   * @return array
   *   Options for a select element, keyed by menu label. Each group holds
   *   that menu's items, keyed by "menu_name:menu_link_id". Menus themselves
   *   are group labels, not options, since a menu can't be the active link.
   */
  protected function getMenuItemOptions(): array {
    $menus = [];
    foreach ($this->entityTypeManager->getStorage('menu')->loadMultiple() as $menu) {
      $menus[$menu->id()] = $menu->label();
    }
    natcasesort($menus);

    $options = [];
    foreach ($menus as $menu_name => $menu_label) {
      $menu_options = $this->menuParentFormSelector->getParentSelectOptions('', [$menu_name => $menu_label]);
      // Remove the menu root, which core offers as a possible parent.
      unset($menu_options[$menu_name . ':']);
      if ($menu_options) {
        $options[$menu_label] = $menu_options;
      }
    }
    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function validateConfigurationForm(array &$form, FormStateInterface $form_state) {
    // Only one link per menu can be the active link, so reject selections
    // with more than one link in the same menu.
    $links_by_menu = [];
    foreach (array_keys($form_state->getValue('menu_items') ?: []) as $menu_item) {
      $menu_name = strtok($menu_item, ':');
      $plugin_id = substr($menu_item, strlen($menu_name) + 1);
      // Menu roots are not offered as options, but skip them in case one is
      // submitted from code.
      if ($plugin_id !== '') {
        $links_by_menu[$menu_name][] = $plugin_id;
      }
    }

    $menu_storage = $this->entityTypeManager->getStorage('menu');
    foreach ($links_by_menu as $menu_name => $plugin_ids) {
      if (count($plugin_ids) < 2) {
        continue;
      }
      $titles = [];
      foreach ($plugin_ids as $plugin_id) {
        $titles[] = $this->menuLinkManager->hasDefinition($plugin_id)
          ? $this->menuLinkManager->createInstance($plugin_id)->getTitle()
          : $plugin_id;
      }
      $menu = $menu_storage->load($menu_name);
      $form_state->setErrorByName('menu_items', $this->t('Select only one menu item per menu. @menu has more than one selected: @items.', [
        '@menu' => $menu ? $menu->label() : $menu_name,
        '@items' => implode(', ', $titles),
      ]));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    $values = array_keys($form_state->getValue('menu_items'));

    $this->setConfiguration([
      'menu' => $values,
    ]);
  }

}
