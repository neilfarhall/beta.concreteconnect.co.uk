<?php

namespace Drupal\context\Hook;

use Drupal\Component\Utility\NestedArray;
use Drupal\Core\Cache\Cache;
use Drupal\context\ContextInterface;
use Drupal\context\ContextManager;
use Drupal\context\ContextMenuActiveTrail;
use Drupal\context\Plugin\ContextReaction\Blocks;
use Drupal\context\ProxyClass\ContextMenuActiveTrail as ContextMenuActiveTrailProxy;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Menu\MenuActiveTrailInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Theme\ThemeManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Hook implementations for context.
 */
class ContextHooks {

  use StringTranslationTrait;

  public function __construct(
    #[Autowire(service: 'context.manager')]
    protected readonly ContextManager $contextManager,
    protected readonly ThemeManagerInterface $themeManager,
    protected readonly MenuActiveTrailInterface $menuActiveTrail,
    protected readonly MessengerInterface $messenger,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help($route_name, RouteMatchInterface $route_match) {
    switch ($route_name) {
      case 'help.page.context':
        $output = '';
        $output .= '<h3>' . $this->t('About') . '</h3>';
        $output .= '<p>' . $this->t('The Context module lets users define conditions for when certain reactions should take place.') . '</p>';
        $output .= '<p>' . $this->t('An example of a condition could be when viewing a certain node type and blocks should be placed as a reaction when viewing a page with this node type.') . '</p>';
        $output .= '<h3>' . $this->t('Uses') . '</h3>';
        $output .= '<dl>';
        $output .= '<dt>' . $this->t('Managing context') . '</dt>';
        $output .= '<dd>' . $this->t('Users with <em>Administer contexts</em> permission can add contextual conditions and reactions for different portions of their site. For each context, they can choose the conditions that trigger this context to be active and choose different aspects of their site that should react to this active context.') . '</dd>';
        $output .= '<dt>' . $this->t('Adding new custom reactions') . '</dt>';
        $output .= '<dd>' . $this->t('Reactions for the context module are defined trough the new <a href=":link">Drupal 8 Plugin API</a>.', [
          ':link' => 'https://www.drupal.org/developing/api/8/plugins',
        ]) . '</dd>';
        $output .= '<dd>' . $this->t('The Context module defines a plugin type named ContextReaction that users can extend when creating their own plugins.') . '</dd>';
        $output .= '<dd>' . $this->t('A context reaction requires a configuration form and execute method. The execution of the plugin is also something that will have to be handled by the author of the reaction.') . '</dd>';
        $output .= '</dl>';
        return $output;
    }
  }

  /**
   * Implements hook_page_attachments().
   *
   * Adds the context list cache tag to every page, so that creating, saving
   * or deleting any context invalidates every cached page.
   *
   * Every page depends on every context: each request evaluates the
   * conditions of all contexts, and reactions such as Theme, Regions, Body
   * class and Page title change the page without adding cache tags of their
   * own. A narrower set of tags would leave pages stale, for example when a
   * context's conditions change so that it matches a page it did not match
   * before. Core does the same for blocks: BlockPageVariant adds
   * config:block_list to every page.
   *
   * @see \Drupal\block\Plugin\DisplayVariant\BlockPageVariant::build()
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments) {
    $attachments['#cache']['tags'] = Cache::mergeTags(
      $attachments['#cache']['tags'] ?? [],
      $this->entityTypeManager->getDefinition('context')->getListCacheTags(),
    );
  }

  /**
   * Implements hook_preprocess_HOOK().
   *
   * Run the body class context reactions if there are any and let them add
   * classes to the page body.
   */
  #[Hook('preprocess_html')]
  public function preprocessHtml(&$variables) {
    // Active theme.
    $current_theme = $this->themeManager->getActiveTheme()->getName();

    foreach ($this->contextManager->getActiveReactions('body_class') as $reaction) {
      $variables['attributes'] = NestedArray::mergeDeep($variables['attributes'], $reaction->execute());
    }

    foreach ($this->contextManager->getActiveReactions('page_title') as $reaction) {
      $title = trim(strip_tags((string) $reaction->execute()));
      // An unconfigured reaction must not blank out the existing title.
      if ($title !== '') {
        $variables['head_title']['title'] = Markup::create($title);
      }
    }

    // Disable regions based on regions reaction.
    foreach ($this->contextManager->getActiveReactions('regions') as $region_reaction) {
      $configuration = $region_reaction->getConfiguration();
      if (isset($configuration['regions'][$current_theme])) {
        foreach ($configuration['regions'][$current_theme] as $region) {
          unset($variables['page'][$region]);
        }
      }
    }
  }

  /**
   * Implements hook_preprocess_HOOK().
   */
  #[Hook('preprocess_page_title')]
  public function preprocessPageTitle(&$variables) {
    foreach ($this->contextManager->getActiveReactions('page_title') as $reaction) {
      $title = (string) $reaction->execute();
      // An unconfigured reaction must not blank out the existing title.
      if (trim($title) !== '') {
        $variables['title'] = $title;
      }
    }
  }

  /**
   * Implements hook_theme_suggestions_page_alter().
   */
  #[Hook('theme_suggestions_page_alter')]
  public function themeSuggestionsPageAlter(array &$suggestions, array $variables) {
    foreach ($this->contextManager->getActiveReactions('page_template_suggestions') as $reaction) {
      // Split on any line ending and drop blank lines, so an empty or
      // unconfigured reaction adds no suggestions.
      $template_suggestions = array_filter(array_map('trim', preg_split('/\R/', (string) $reaction->execute())));
      $suggestions = array_merge($suggestions, $template_suggestions);
    }
  }

  /**
   * Implements hook_form_alter().
   */
  #[Hook('form_alter')]
  public function formAlter(&$form, FormStateInterface $form_state, $form_id) {
    // If this is Context form.
    if ($form_id !== 'context_edit_form') {
      return;
    }
    $reactions = $form['reactions']['#process'];
    foreach ($reactions as $reaction) {
      foreach ($reaction as $react) {
        if (is_object($react) && property_exists($react, 'entity') && $react->getEntity()->getEntityTypeId() === 'context') {
          // If menu reaction is selected.
          $entity = $react->getEntity();
          if (!empty($entity->get('reactions')) && array_key_exists('menu', $entity->get('reactions'))) {
            // Verify the menu active trail service is the one context provides.
            // The core service is lazy, so it is normally injected as the
            // proxy class, which only exists when Context's override applied.
            if (!$this->menuActiveTrail instanceof ContextMenuActiveTrail
              && !$this->menuActiveTrail instanceof ContextMenuActiveTrailProxy) {
              // Warn users about this skip.
              $this->messenger->addWarning($this->t('@module will not work because @service has a different menu service provider.', [
                '@module' => 'Context module: "Menu Reactions"',
                '@service' => 'menu.active_trail',
              ]));
              $form_state->disableRedirect();
            }
          }
        }
      }
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_presave().
   */
  #[Hook('context_presave')]
  public function contextPresave(ContextInterface $context) {
    $context_id = $context->id();

    // Update the 'context_id' from block reactions.
    foreach ($context->getReactions() as $reaction) {
      if ($reaction instanceof Blocks) {
        foreach ($reaction->getBlocks() as $block) {
          $config = $block->getConfiguration();
          if (isset($config['context_id']) && $config['context_id'] != $context_id) {
            $config['context_id'] = $context_id;
            $block->setConfiguration($config);
            $context->save();
          }
        }
      }
    }
  }

}
