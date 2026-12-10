<?php

declare(strict_types=1);

namespace Drupal\Tests\context\Kernel;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Plugin\Context\EntityContext;
use Drupal\Core\Routing\CurrentRouteMatch;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Route;

/**
 * Tests the cache contexts and tags that Context's conditions declare.
 *
 * Code that caches a condition's result, such as a render array, varies only
 * by what the condition declares. A condition that reads something without
 * declaring it lets one request's result be served to another.
 */
#[Group('context')]
#[RunTestsInSeparateProcesses]
final class ConditionCacheabilityTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['context', 'path_alias', 'system', 'user'];

  /**
   * The condition plugin manager.
   *
   * @var \Drupal\Core\Condition\ConditionManager
   */
  private $pluginManager;

  /**
   * The request stack the conditions read.
   */
  private RequestStack $requestStack;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->setUpCurrentUser(['uid' => 2]);
    $this->pluginManager = $this->container->get('plugin.manager.condition');
    $this->requestStack = new RequestStack();
    $this->container->set('request_stack', $this->requestStack);
    $this->container->set('current_route_match', new CurrentRouteMatch($this->requestStack));
  }

  /**
   * Makes a request for a route the current one.
   *
   * @param string $route_name
   *   The route name.
   * @param array<string, string> $raw_parameters
   *   The raw route parameters. RouteMatch keeps only those in the path.
   */
  private function pushRoute(string $route_name, array $raw_parameters = []): void {
    $path = '/' . implode('/', array_map(static fn (string $name): string => '{' . $name . '}', array_keys($raw_parameters)));
    $request = Request::create('/');
    $request->setSession(new Session(new MockArraySessionStorage()));
    $request->attributes->set('_route', $route_name);
    $request->attributes->set('_route_object', new Route($path));
    $request->attributes->set('_raw_variables', new InputBag($raw_parameters));
    $this->requestStack->push($request);
  }

  /**
   * Creates a user_status condition with the given options checked.
   *
   * @param string[] $options
   *   The checked options.
   *
   * @return \Drupal\context\Plugin\Condition\UserProfilePage
   *   The condition.
   */
  private function userStatus(array $options) {
    return $this->pluginManager->createInstance('user_status', [
      'user_status' => array_combine($options, $options) ?: [],
      'user_fields' => 'uid',
    ]);
  }

  /**
   * Request domain and request path exclusion declare what they read.
   */
  public function testRequestConditions(): void {
    $this->pushRoute('entity.node.canonical');
    $domain = $this->pluginManager->createInstance('request_domain', ['domains' => 'example.com']);
    $this->assertContains('url.site', $domain->getCacheContexts());
    // Inherited from core's RequestPath condition.
    $exclusion = $this->pluginManager->createInstance('request_path_exclusion', ['pages' => '/blog/*']);
    $this->assertContains('url.path', $exclusion->getCacheContexts());
  }

  /**
   * User profile page conditions declare only what each option reads.
   */
  public function testUserStatus(): void {
    // Not on a profile.
    $this->pushRoute('entity.node.canonical', ['node' => '1']);
    $this->assertSame([], $this->userStatus([])->getCacheContexts(), 'Nothing checked: always TRUE, depends on nothing.');
    $this->assertSame(['route'], $this->userStatus(['viewing_profile', 'own_page_true'])->getCacheContexts(), 'Viewing any profile decides before the other options.');
    $this->assertEqualsCanonicalizing(['route', 'user.roles:authenticated'], $this->userStatus(['logged_viewing_profile'])->getCacheContexts());
    $this->assertSame(['route'], $this->userStatus(['own_page_true'])->getCacheContexts(), 'Off a profile, the result never depends on the current user.');
    $this->assertNotContains('user:2', $this->userStatus(['field_value'])->getCacheTags());

    // On a profile.
    $this->pushRoute('entity.user.canonical', ['user' => '2']);
    $this->assertEqualsCanonicalizing(['route', 'user'], $this->userStatus(['own_page_true'])->getCacheContexts());
    $this->assertNotContains('user', $this->userStatus(['logged_viewing_profile'])->getCacheContexts());
    $field_value = $this->userStatus(['field_value']);
    $this->assertSame(['route'], $field_value->getCacheContexts());
    $this->assertContains('user:2', $field_value->getCacheTags(), "Saving the profile's user invalidates the result.");
  }

  /**
   * A mapped current-user context doesn't add the "user" cache context.
   *
   * Sites that saved the condition with its "user" context mapped to the
   * current user (#3364375) otherwise had "user" on every page, which stops
   * Dynamic Page Cache.
   */
  public function testUserStatusMappedContext(): void {
    $this->pushRoute('entity.node.canonical', ['node' => '1']);
    $condition = $this->userStatus(['logged_viewing_profile']);
    // As CurrentUserContext provides it: the user, varying by "user".
    $context = EntityContext::fromEntity($this->container->get('entity_type.manager')->getStorage('user')->load(2));
    $context->addCacheableDependency((new CacheableMetadata())->addCacheContexts(['user']));
    $condition->setContext('user', $context);
    $this->assertNotContains('user', $condition->getCacheContexts());
  }

}
