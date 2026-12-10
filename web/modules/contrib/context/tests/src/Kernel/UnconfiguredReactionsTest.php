<?php

namespace Drupal\Tests\context\Kernel;

use Drupal\context\Entity\Context;
use Drupal\context\Hook\ContextHooks;
use Drupal\Core\Routing\RouteObjectInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Route;

/**
 * Tests active reactions that were added but never configured.
 *
 * The Context UI saves a reaction as soon as it is added, before its form is
 * submitted, so the stored configuration holds only the plugin defaults. An
 * active context in that state must not raise warnings or change the page.
 *
 * @group context
 */
#[Group('context')]
#[RunTestsInSeparateProcesses]
class UnconfiguredReactionsTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'context',
    'context_menu_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['system']);
    $this->container->get('plugin.manager.menu.link')->rebuild();

    // A sitewide context, so it is active unless disabled.
    $context = Context::create([
      'name' => 'unconfigured',
      'label' => 'Unconfigured',
      'requireAllConditions' => FALSE,
      'disabled' => FALSE,
    ]);
    // Add each reaction the way the Context UI does.
    $reaction_manager = $this->container->get('plugin.manager.context_reaction');
    foreach (['page_title', 'page_template_suggestions', 'menu'] as $reaction_id) {
      $context->addReaction($reaction_manager->createInstance($reaction_id)->getConfiguration());
    }
    $context->save();

    // A route that no menu link points to.
    $request = Request::create('/context-menu-test');
    $request->attributes->add([
      RouteObjectInterface::ROUTE_NAME => 'context_menu_test.page',
      RouteObjectInterface::ROUTE_OBJECT => new Route('/context-menu-test'),
      '_raw_variables' => new InputBag([]),
    ]);
    $request_stack = $this->container->get('request_stack');
    $request->setSession($request_stack->getCurrentRequest()->getSession());
    $request_stack->push($request);
  }

  /**
   * Unconfigured reactions keep their keys once saved and reloaded.
   */
  public function testDefaultsAreStored(): void {
    $context = Context::load('unconfigured');
    $this->assertSame('', $context->getReaction('page_title')->getConfiguration()['page_title']);
    $this->assertSame('', $context->getReaction('page_template_suggestions')->getConfiguration()['suggestions']);
    $this->assertSame([], $context->getReaction('menu')->getConfiguration()['menu']);
  }

  /**
   * An unconfigured Page title reaction leaves the titles alone.
   */
  public function testPageTitle(): void {
    $hooks = $this->container->get(ContextHooks::class);

    $variables = ['head_title' => ['title' => 'Original']];
    $hooks->preprocessHtml($variables);
    $this->assertSame('Original', $variables['head_title']['title']);

    $variables = ['title' => 'Original'];
    $hooks->preprocessPageTitle($variables);
    $this->assertSame('Original', $variables['title']);
  }

  /**
   * An unconfigured Page template suggestions reaction adds no suggestions.
   */
  public function testPageTemplateSuggestions(): void {
    $suggestions = ['page__node'];
    $this->container->get(ContextHooks::class)->themeSuggestionsPageAlter($suggestions, []);
    $this->assertSame(['page__node'], $suggestions);
  }

  /**
   * Page template suggestions skip blank lines and accept any line ending.
   */
  public function testPageTemplateSuggestionsLineEndings(): void {
    $context = Context::load('unconfigured');
    $context->getReaction('page_template_suggestions')->setConfiguration([
      'suggestions' => "page__first\r\n\r\npage__second\n",
    ]);
    $context->save();

    $suggestions = [];
    $this->container->get(ContextHooks::class)->themeSuggestionsPageAlter($suggestions, []);
    $this->assertSame(['page__first', 'page__second'], array_values($suggestions));
  }

  /**
   * An unconfigured Menu reaction leaves core's active trail alone.
   */
  public function testMenu(): void {
    $active_trail = $this->container->get('menu.active_trail');
    $this->assertNull($active_trail->getActiveLink('main'));
    $this->assertSame(['' => ''], $active_trail->getActiveTrailIds('main'));
  }

}
