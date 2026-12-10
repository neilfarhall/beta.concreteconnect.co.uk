<?php

namespace Drupal\Tests\context\Kernel;

use Drupal\Core\Routing\RouteObjectInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\context\Entity\Context;
use Drupal\system\Tests\Routing\MockAliasManager;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Route;

/**
 * Tests ContextManager::getContext() with "context" route parameters.
 *
 * @group context
 */
class ContextManagerRouteParameterTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'context',
    'context_all_any_test',
  ];

  /**
   * The request stack used for testing.
   *
   * @var \Symfony\Component\HttpFoundation\RequestStack
   */
  protected $requestStack;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // The test contexts have request path conditions.
    $this->container->set('path_alias.manager', new MockAliasManager());
    $this->requestStack = $this->container->get('request_stack');
    $this->installConfig('context_all_any_test');
  }

  /**
   * Makes a request the current one, keeping the session of the test.
   */
  protected function pushRequest(Request $request): void {
    $request->setSession($this->requestStack->getCurrentRequest()->getSession());
    $this->requestStack->push($request);
  }

  /**
   * Sets the current route, with a "context" route parameter.
   *
   * @param mixed $context
   *   The value of the "context" route parameter.
   */
  protected function setRouteContextParameter($context): void {
    $request = Request::create('/test/context');
    $request->attributes->add([
      RouteObjectInterface::ROUTE_NAME => 'context_test.route',
      RouteObjectInterface::ROUTE_OBJECT => new Route('/test/{context}'),
      'context' => $context,
      '_raw_variables' => new InputBag(['context' => is_object($context) ? $context->id() : $context]),
    ]);
    $this->pushRequest($request);
  }

  /**
   * A "context" route parameter that is not a context entity is ignored.
   *
   * Field Group's "Add field group" form, for example, has a "context"
   * route parameter with the string "form".
   */
  public function testStringRouteParameter(): void {
    $this->setRouteContextParameter('form');
    $manager = $this->container->get('context.manager');

    $contexts = $manager->getContext('*');
    $this->assertEqualsCanonicalizing(['test', 'another_context'], array_keys($contexts));
    $this->assertInstanceOf(Context::class, $manager->getContext('test'));
  }

  /**
   * The context of the current route is left out of wildcard matches.
   */
  public function testContextRouteParameter(): void {
    $this->setRouteContextParameter(Context::load('test'));
    $manager = $this->container->get('context.manager');

    $this->assertSame(['another_context'], array_keys($manager->getContext('*')));
    $this->assertInstanceOf(Context::class, $manager->getContext('test'));
  }

  /**
   * Routes without a "context" parameter return every match.
   */
  public function testNoRouteParameter(): void {
    $request = Request::create('/test');
    $request->attributes->add([
      RouteObjectInterface::ROUTE_NAME => 'context_test.other',
      RouteObjectInterface::ROUTE_OBJECT => new Route('/test'),
    ]);
    $this->pushRequest($request);

    $contexts = $this->container->get('context.manager')->getContext('*');
    $this->assertEqualsCanonicalizing(['test', 'another_context'], array_keys($contexts));
  }

}
