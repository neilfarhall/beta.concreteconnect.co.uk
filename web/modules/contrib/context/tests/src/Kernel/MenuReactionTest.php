<?php

namespace Drupal\Tests\context\Kernel;

use Drupal\context\ContextMenuActiveTrail;
use Drupal\context\Entity\Context;
use Drupal\context\ProxyClass\ContextMenuActiveTrail as ContextMenuActiveTrailProxy;
use Drupal\Core\Form\FormState;
use Drupal\Core\Routing\RouteObjectInterface;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Route;

/**
 * Tests that the Menu reaction changes the menu active trail.
 *
 * @group context
 */
#[Group('context')]
#[RunTestsInSeparateProcesses]
class MenuReactionTest extends KernelTestBase {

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
   * The context with a Menu reaction.
   *
   * @var \Drupal\context\ContextInterface
   */
  protected $context;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['system']);
    $this->container->get('plugin.manager.menu.link')->rebuild();

    // A sitewide context, so it is active unless disabled.
    $this->context = Context::create([
      'name' => 'menu_test',
      'label' => 'Menu test',
      'requireAllConditions' => FALSE,
      'disabled' => FALSE,
    ]);
    $this->context->addReaction([
      'id' => 'menu',
      'menu' => ['main:context_menu_test.child'],
    ]);
    $this->context->save();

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
   * Context replaces core's menu active trail service.
   */
  public function testServiceOverride(): void {
    $this->assertInstanceOf(ContextMenuActiveTrailProxy::class, $this->container->get('menu.active_trail'));
    $this->assertInstanceOf(ContextMenuActiveTrail::class, $this->container->get('drupal.proxy_original_service.menu.active_trail'));
  }

  /**
   * An active Menu reaction sets the active link and trail.
   */
  public function testActiveTrail(): void {
    $active_trail = $this->container->get('menu.active_trail');
    $this->assertSame('context_menu_test.child', $active_trail->getActiveLink('main')->getPluginId());
    $this->assertSame([
      'context_menu_test.child' => 'context_menu_test.child',
      'context_menu_test.parent' => 'context_menu_test.parent',
      '' => '',
    ], $active_trail->getActiveTrailIds('main'));

    // The reaction only applies to the menu it names.
    $this->assertNull($active_trail->getActiveLink('footer'));
    $this->assertSame(['' => ''], $active_trail->getActiveTrailIds('footer'));
  }

  /**
   * The cached active trail depends on the active Menu reactions.
   *
   * The trail is cached per route, so each context state is tested after the
   * other one has written the cache for the same route.
   */
  public function testActiveTrailCache(): void {
    $reaction_trail = [
      'context_menu_test.child' => 'context_menu_test.child',
      'context_menu_test.parent' => 'context_menu_test.parent',
      '' => '',
    ];

    $this->setContextDisabled(TRUE);
    $this->assertSame(['' => ''], $this->getCachedActiveTrailIds());

    $this->setContextDisabled(FALSE);
    $this->assertSame($reaction_trail, $this->getCachedActiveTrailIds());

    $this->setContextDisabled(TRUE);
    $this->assertSame(['' => ''], $this->getCachedActiveTrailIds());

    $this->setContextDisabled(FALSE);
    $this->assertSame($reaction_trail, $this->getCachedActiveTrailIds());
  }

  /**
   * A condition can read the active trail without endless recursion.
   *
   * While conditions are evaluated, the condition sees core's trail, since
   * Menu reactions can only apply once the active contexts are known. The
   * condition is tested both when the context manager is asked first and when
   * the active trail is asked first, as a menu block would.
   */
  public function testActiveTrailCondition(): void {
    $this->createTrailConditionContext();
    $reaction_trail = [
      'context_menu_test.child' => 'context_menu_test.child',
      'context_menu_test.parent' => 'context_menu_test.parent',
      '' => '',
    ];

    // The context manager is asked for the active contexts first.
    $this->getNewActiveTrail();
    $active_contexts = $this->container->get('context.manager')->getActiveContexts();
    $this->assertArrayHasKey('menu_test', $active_contexts);
    $this->assertArrayNotHasKey('trail_condition', $active_contexts);
    $this->assertSame($reaction_trail, $this->container->get('menu.active_trail')->getActiveTrailIds('main'));

    // The active trail is asked first.
    $active_trail = $this->getNewActiveTrail();
    $this->assertSame($reaction_trail, $active_trail->getActiveTrailIds('main'));
    $this->assertSame('context_menu_test.child', $active_trail->getActiveLink('main')->getPluginId());
    $active_contexts = $this->container->get('context.manager')->getActiveContexts();
    $this->assertArrayNotHasKey('trail_condition', $active_contexts);
  }

  /**
   * A condition can read the active trail when no context has a Menu reaction.
   */
  public function testActiveTrailConditionWithoutMenuReaction(): void {
    $this->context->delete();
    $this->createTrailConditionContext();

    $active_trail = $this->getNewActiveTrail();
    $this->assertSame(['' => ''], $active_trail->getActiveTrailIds('main'));
    $this->assertSame([], $this->container->get('context.manager')->getActiveContexts());
  }

  /**
   * The update hook lists the contexts that have a Menu reaction.
   */
  public function testUpdateMessage(): void {
    Context::create([
      'name' => 'no_menu',
      'label' => 'No menu',
    ])->save();
    $disabled = Context::create([
      'name' => 'disabled_menu',
      'label' => 'Disabled menu',
      'disabled' => TRUE,
    ]);
    $disabled->addReaction([
      'id' => 'menu',
      'menu' => ['main:context_menu_test.parent'],
    ]);
    $disabled->save();

    $this->container->get('module_handler')->loadInclude('context', 'install');
    $message = (string) context_update_8005();
    $this->assertStringContainsString('Menu test (menu_test)', $message);
    $this->assertStringContainsString('Disabled menu (disabled_menu), disabled', $message);
    $this->assertStringNotContainsString('No menu', $message);

    $this->context->delete();
    $disabled->delete();
    $this->assertSame('The Menu reaction now takes effect. No contexts have a Menu reaction.', (string) context_update_8005());
  }

  /**
   * Stored menu roots and missing links are ignored.
   *
   * The form doesn't offer them, but a context created from code or config
   * can store them.
   */
  public function testInvalidStoredItems(): void {
    $this->setMenuItems(['main:', 'main:context_menu_test.missing']);
    $active_trail = $this->getNewActiveTrail();
    $this->assertNull($active_trail->getActiveLink('main'));
    $this->assertSame(['' => ''], $active_trail->getActiveTrailIds('main'));

    // A valid item after the invalid ones is still used.
    $this->setMenuItems(['main:', 'main:context_menu_test.missing', 'main:context_menu_test.child']);
    $active_trail = $this->getNewActiveTrail();
    $this->assertSame('context_menu_test.child', $active_trail->getActiveLink('main')->getPluginId());
  }

  /**
   * Menu items are grouped by menu, and menus can't be selected.
   */
  public function testFormOptions(): void {
    $reaction = $this->container->get('plugin.manager.context_reaction')->createInstance('menu');
    $form = $reaction->buildConfigurationForm([], new FormState());
    $options = $form['menu_items']['#options'];

    // Menus without items, such as Tools, are left out.
    $this->assertArrayNotHasKey('Tools', $options);
    // No option is a menu root, such as "main:".
    foreach ($options as $group) {
      $this->assertIsArray($group);
      foreach (array_keys($group) as $key) {
        $this->assertStringEndsNotWith(':', $key);
      }
    }
    $this->assertSame(['footer:context_menu_test.footer'], array_keys($options['Footer']));
    $this->assertSame([
      'main:context_menu_test.parent',
      'main:context_menu_test.child',
    ], array_keys($options['Main navigation']));
  }

  /**
   * The reaction form accepts at most one menu item per menu.
   */
  public function testValidation(): void {
    $reaction = $this->container->get('plugin.manager.context_reaction')->createInstance('menu');
    $form = [];

    // One item in each of two menus is allowed.
    $form_state = (new FormState())->setValues([
      'menu_items' => [
        'main:context_menu_test.child' => 'main:context_menu_test.child',
        'footer:context_menu_test.footer' => 'footer:context_menu_test.footer',
      ],
    ]);
    $reaction->validateConfigurationForm($form, $form_state);
    $this->assertSame([], $form_state->getErrors());

    // Two items in the same menu are rejected.
    $form_state = (new FormState())->setValues([
      'menu_items' => [
        'main:context_menu_test.parent' => 'main:context_menu_test.parent',
        'main:context_menu_test.child' => 'main:context_menu_test.child',
        'footer:context_menu_test.footer' => 'footer:context_menu_test.footer',
      ],
    ]);
    $reaction->validateConfigurationForm($form, $form_state);
    $errors = $form_state->getErrors();
    $this->assertSame(['menu_items'], array_keys($errors));
    $this->assertSame('Select only one menu item per menu. Main navigation has more than one selected: Parent, Child.', (string) $errors['menu_items']);
  }

  /**
   * Creates a context whose condition reads the menu active trail.
   */
  protected function createTrailConditionContext(): void {
    $context = Context::create([
      'name' => 'trail_condition',
      'label' => 'Trail condition',
      'requireAllConditions' => FALSE,
      'disabled' => FALSE,
    ]);
    $context->addCondition(['id' => 'context_menu_test_in_trail']);
    $context->save();
  }

  /**
   * Enables or disables the test context.
   *
   * @param bool $disabled
   *   Whether the context is disabled.
   */
  protected function setContextDisabled(bool $disabled): void {
    $this->context->set('disabled', $disabled)->save();
  }

  /**
   * Sets the menu items of the test context's Menu reaction.
   *
   * @param string[] $menu_items
   *   Menu items, as "menu_name:menu_link_id".
   */
  protected function setMenuItems(array $menu_items): void {
    $this->context->getReaction('menu')->setConfiguration(['menu' => $menu_items]);
    $this->context->save();
  }

  /**
   * Gets a menu active trail service, as a new request would.
   *
   * @return \Drupal\Core\Menu\MenuActiveTrailInterface
   *   The menu active trail service.
   */
  protected function getNewActiveTrail() {
    // The context manager and active trail keep their state for the request,
    // so start with new instances of both.
    foreach (['context.manager', 'menu.active_trail', 'drupal.proxy_original_service.menu.active_trail'] as $service_id) {
      $this->container->set($service_id, NULL);
    }
    return $this->container->get('menu.active_trail');
  }

  /**
   * Gets the main menu trail as a new request would, then writes the cache.
   *
   * @return array
   *   The active trail IDs of the main menu.
   */
  protected function getCachedActiveTrailIds(): array {
    $active_trail = $this->getNewActiveTrail();
    $trail = $active_trail->getActiveTrailIds('main');
    $active_trail->destruct();
    return $trail;
  }

}
