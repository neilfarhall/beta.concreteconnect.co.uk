<?php

namespace Drupal\Tests\context\Kernel;

use Drupal\Core\Path\CurrentPathStack;
use Drupal\Core\Routing\CurrentRouteMatch;
use Drupal\KernelTests\KernelTestBase;
use Drupal\system\Tests\Routing\MockAliasManager;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\ParameterBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Route;

/**
 * Tests the context all condition plugin.
 *
 * @package Drupal\Tests\context\Kernel
 *
 * @group context
 */
#[Group('context')]
#[RunTestsInSeparateProcesses]
class ContextAllAnyTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'context',
    'context_all_any_test',
  ];

  /**
   * The condition plugin manager used for testing.
   *
   * @var \Drupal\Core\Condition\ConditionManager
   */
  protected $pluginManager;

  /**
   * The path alias manager used for testing.
   *
   * @var \Drupal\path_alias\AliasManagerInterface
   */
  protected $aliasManager;

  /**
   * The request stack used for testing.
   *
   * @var \Symfony\Component\HttpFoundation\RequestStack
   */
  protected $requestStack;

  /**
   * The current path.
   *
   * @var \Drupal\Core\Path\CurrentPathStack
   */
  protected $currentPath;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->pluginManager = $this->container->get('plugin.manager.condition');

    // Set a mock alias manager in the container.
    $this->aliasManager = new MockAliasManager();
    $this->container->set('path_alias.manager', $this->aliasManager);
    // Set the test request stack in the container.
    $this->requestStack = new RequestStack();
    $this->container->set('request_stack', $this->requestStack);
    $this->currentPath = new CurrentPathStack($this->requestStack);
    $this->container->set('path.current', $this->currentPath);
    $this->container->set('current_route_match', new CurrentRouteMatch($this->requestStack));

    // Set test module configuration.
    $this->installConfig('context_all_any_test');

  }

  /**
   * Tests the context all condition against a path/route.
   */
  public function testContextAll(): void {

    $request = Request::create('/node/22');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $this->requestStack->push($request);
    /** @var \Drupal\context\Plugin\Condition\RequestDomain $condition */
    $condition = $this->pluginManager->createInstance('context_all');

    $this->aliasManager->addAlias('/node/22', '/node/22');

    // Test if condition is true for one context.
    $condition->setConfig('values', 'another_context');
    $this->assertTrue($condition->evaluate(), 'All contexts are active');
    $this->assertEquals($condition->summary(), 'Return true on the basis of other active contexts: another_context', 'Context applied.');

    $condition->setConfig('values', 'test');
    $this->assertTrue($condition->evaluate(), 'All contexts are active');
    $this->assertEquals($condition->summary(), 'Return true on the basis of other active contexts: test', 'Context applied.');

    // Test if condition is true for two contexts.
    $condition->setConfig('values', "another_context\r\ntest");
    $this->assertTrue($condition->evaluate(), 'All contexts are active');
    $this->assertEquals($condition->summary(), 'Return true on the basis of other active contexts: another_context, test', 'Context applied.');

    // Test if condition is true for one context with an asterisks.
    $condition->setConfig('values', 'ano*');
    $this->assertTrue($condition->evaluate(), 'All contexts are active');
    $this->assertEquals($condition->summary(), 'Return true on the basis of other active contexts: ano*', 'Context applied.');

    $condition->setConfig('values', 'te*');
    $this->assertTrue($condition->evaluate(), 'All contexts are active');
    $this->assertEquals($condition->summary(), 'Return true on the basis of other active contexts: te*', 'Context applied.');

    // Test that condition is false on specific route for one context and true
    // for the other.
    $request = Request::create('/user/2');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $request->attributes->set('_route', 'entity.user.canonical');
    $request->request->set('user', 2);
    $request->attributes->set('_raw_variables', new ParameterBag(['user' => 2]));
    $request->attributes->set('_route_object', new Route('/user/{user}'));
    $this->requestStack->push($request);
    $condition->setConfig('values', 'another_context');
    $this->aliasManager->addAlias('/user/2', '/user/2');
    $this->assertFalse($condition->evaluate(), 'All contexts are not active');

    $condition->setConfig('values', 'another_co*');
    $this->assertFalse($condition->evaluate(), 'All contexts are not active');

    $condition->setConfig('values', "another_context\r\ntest");
    $this->assertFalse($condition->evaluate(), 'All contexts are not active');

    $condition->setConfig('values', 'test');
    $this->assertTrue($condition->evaluate(), 'All contexts are active');
    $this->assertEquals($condition->summary(), 'Return true on the basis of other active contexts: test', 'Context applied.');

    $condition->setConfig('values', 'te*');
    $this->assertTrue($condition->evaluate(), 'All contexts are active');
    $this->assertEquals($condition->summary(), 'Return true on the basis of other active contexts: te*', 'Context applied.');

    // Test that condition is true with the tilde.
    $condition->setConfig('values', "~another_context\r\ntest");
    $this->assertTrue($condition->evaluate(), 'All contexts are active');
    $this->assertEquals($condition->summary(), 'Return true on the basis of other active contexts: ~another_context, test', 'Context applied.');

    // Test that a non-existent context evaluates to false.
    $condition->setConfig('values', 'does_not_exist');
    $this->assertFalse($condition->evaluate(), 'All contexts are not active');

    $condition->setConfig('values', "another_context\r\ndoes_not_exist");
    $this->assertFalse($condition->evaluate(), 'All contexts are not active');

  }

  /**
   * Tests the context any condition against a path/route.
   */
  public function testContextAny(): void {
    $request = Request::create('/node/2');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $this->requestStack->push($request);
    /** @var \Drupal\context\Plugin\Condition\RequestDomain $condition */
    $condition = $this->pluginManager->createInstance('context');

    $this->aliasManager->addAlias('/node/2', '/node/2');

    // Test if condition is true for one context.
    $condition->setConfig('values', 'another_context');
    $this->assertTrue($condition->evaluate(), 'All contexts are active');
    $this->assertEquals($condition->summary(), 'Return true on the basis of other active contexts: another_context', 'Context applied.');

    $condition->setConfig('values', 'test');
    $this->assertTrue($condition->evaluate(), 'All contexts are active');
    $this->assertEquals($condition->summary(), 'Return true on the basis of other active contexts: test', 'Context applied.');

    // Test if condition is true for two contexts.
    $condition->setConfig('values', "another_context\r\ntest");
    $this->assertTrue($condition->evaluate(), 'All contexts are active');
    $this->assertEquals($condition->summary(), 'Return true on the basis of other active contexts: another_context, test', 'Context applied.');

    // Test if condition is true for one context with an asterisks.
    $condition->setConfig('values', 'anoth*');
    $this->assertTrue($condition->evaluate(), 'All contexts are active');
    $this->assertEquals($condition->summary(), 'Return true on the basis of other active contexts: anoth*', 'Context applied.');

    $condition->setConfig('values', 'tes*');
    $this->assertTrue($condition->evaluate(), 'All contexts are active');
    $this->assertEquals($condition->summary(), 'Return true on the basis of other active contexts: tes*', 'Context applied.');

    // Test that condition is false on specific route for one context and true
    // for the other.
    $request = Request::create('/user/3');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $request->attributes->set('_route', 'entity.user.canonical');
    $request->request->set('user', 3);
    $request->attributes->set('_raw_variables', new ParameterBag(['user' => 3]));
    $request->attributes->set('_route_object', new Route('/user/{user}'));
    $this->requestStack->push($request);
    $condition->setConfig('values', 'another_context');
    $this->aliasManager->addAlias('/user/3', '/user/3');
    $this->assertFalse($condition->evaluate(), 'Any context is not active');

    $condition->setConfig('values', 'another_co*');
    $this->assertFalse($condition->evaluate(), 'Any context is not active');

    $condition->setConfig('values', "another_context\r\ntest");
    $this->assertTrue($condition->evaluate(), 'Any context is active');
    $this->assertEquals($condition->summary(), 'Return true on the basis of other active contexts: another_context, test', 'Context applied.');

    $condition->setConfig('values', 'test');
    $this->assertTrue($condition->evaluate(), 'Any context is active');
    $this->assertEquals($condition->summary(), 'Return true on the basis of other active contexts: test', 'Context applied.');

    $condition->setConfig('values', 'tes*');
    $this->assertTrue($condition->evaluate(), 'Any context is active');
    $this->assertEquals($condition->summary(), 'Return true on the basis of other active contexts: tes*', 'Context applied.');

    // Test that condition is false with the tilde.
    $condition->setConfig('values', "another_context\r\n~test");
    $this->assertFalse($condition->evaluate(), 'Any context is not active');

  }

  /**
   * Tests negated wildcards for both the context all and any conditions.
   */
  public function testNegatedWildcard(): void {
    foreach (['context_all', 'context'] as $plugin_id) {
      $request = Request::create('/node/2');
      $request->setSession(new Session(new MockArraySessionStorage()));
      $this->requestStack->push($request);
      $this->aliasManager->addAlias('/node/2', '/node/2');

      /** @var \Drupal\Core\Condition\ConditionInterface $condition */
      $condition = $this->pluginManager->createInstance($plugin_id);

      // "another_context" is active here, so negating it must fail.
      $condition->setConfig('values', "~ano*\r\ntest");
      $this->assertFalse($condition->evaluate(), "$plugin_id: negated wildcard matching an active context fails.");

      // A negated wildcard that matches nothing is ignored.
      $condition->setConfig('values', "~does_not_exist*\r\ntest");
      $this->assertTrue($condition->evaluate(), "$plugin_id: negated wildcard matching nothing is ignored.");

      // On a user page "another_context" is inactive, so the negation passes.
      $request = Request::create('/user/3');
      $request->setSession(new Session(new MockArraySessionStorage()));
      $request->attributes->set('_route', 'entity.user.canonical');
      $request->attributes->set('_raw_variables', new ParameterBag(['user' => 3]));
      $request->attributes->set('_route_object', new Route('/user/{user}'));
      $this->requestStack->push($request);
      $this->aliasManager->addAlias('/user/3', '/user/3');

      $condition->setConfig('values', "~ano*\r\ntest");
      $this->assertTrue($condition->evaluate(), "$plugin_id: negated wildcard matching an inactive context passes.");
    }
  }

  /**
   * Tests cache contexts for both the context all and any conditions.
   *
   * Both referenced test contexts use conditions that vary by "url.path".
   */
  public function testCacheContexts(): void {
    foreach (['context_all', 'context'] as $plugin_id) {
      /** @var \Drupal\Core\Condition\ConditionInterface $condition */
      $condition = $this->pluginManager->createInstance($plugin_id);

      // Existing contexts contribute their conditions' cache contexts.
      $condition->setConfig('values', 'test');
      $this->assertContains('url.path', $condition->getCacheContexts(), "$plugin_id: existing context.");

      $condition->setConfig('values', '~another_context');
      $this->assertContains('url.path', $condition->getCacheContexts(), "$plugin_id: negated context.");

      // Wildcards contribute the cache contexts of every match.
      $condition->setConfig('values', 'te*');
      $this->assertContains('url.path', $condition->getCacheContexts(), "$plugin_id: wildcard.");

      $condition->setConfig('values', '~ano*');
      $this->assertContains('url.path', $condition->getCacheContexts(), "$plugin_id: negated wildcard.");

      // Missing contexts and wildcards with no match are skipped.
      $condition->setConfig('values', 'does_not_exist');
      $this->assertSame([], $condition->getCacheContexts(), "$plugin_id: missing context.");

      $condition->setConfig('values', "~does_not_exist\r\nnone*");
      $this->assertSame([], $condition->getCacheContexts(), "$plugin_id: missing negated context and unmatched wildcard.");

      $condition->setConfig('values', "does_not_exist\r\ntest");
      $this->assertContains('url.path', $condition->getCacheContexts(), "$plugin_id: missing context alongside an existing one.");
    }
  }

}
