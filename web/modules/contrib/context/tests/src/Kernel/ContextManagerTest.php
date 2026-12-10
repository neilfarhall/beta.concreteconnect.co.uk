<?php

namespace Drupal\Tests\context\Kernel;

use Drupal\context\ContextInterface;
use Drupal\context\Entity\Context;
use Drupal\context_manager_test\Plugin\Condition\Reentrant;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests for ContextManager class.
 *
 * @package Drupal\Tests\context\Kernel
 *
 * @group context
 */
#[Group('context')]
#[RunTestsInSeparateProcesses]
class ContextManagerTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'context', 'context_manager_test'];

  /**
   * The context manager.
   *
   * @var \Drupal\context\ContextManager
   */
  protected $contextManager;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('context');

    $this->contextManager = $this->container->get('context.manager');
  }

  /**
   * Tests the setActiveContexts() method.
   */
  public function testSetActiveContexts() {
    $context1 = $this->createInactiveContext('test_context_1');
    $this->assertSame([], $this->contextManager->getActiveContexts(), 'A context is active before it is set.');

    $this->contextManager->setActiveContexts([$context1->getName()]);

    $active_contexts = $this->contextManager->getActiveContexts();
    $this->assertSame([$context1->id()], array_keys($active_contexts), 'The set context is not the only active context.');
    $this->assertSame($context1->id(), $active_contexts[$context1->id()]->id(), 'The active context is not keyed by its ID.');
  }

  /**
   * Tests the unsetActiveContexts() method.
   */
  public function testUnsetActiveContexts() {
    // A context with no conditions is active on every page.
    $context1 = Context::create([
      'name' => 'test_context_1',
    ]);
    $context1->save();
    $context2 = $this->createInactiveContext('test_context_2');

    $this->contextManager->setActiveContexts([$context2->getName()]);
    $this->assertSame([$context1->id(), $context2->id()], array_keys($this->contextManager->getActiveContexts()), 'The contexts are not active before they are unset.');

    $this->contextManager->unsetActiveContexts([$context1->getName(), $context2->getName()]);

    $active_contexts = $this->contextManager->getActiveContexts();
    $this->assertCount(0, $active_contexts, 'There are active contexts.');
  }

  /**
   * Tests the isActiveContexts() method.
   */
  public function testIsActiveContexts() {
    $context1 = $this->createInactiveContext('test_context_1');
    $context2 = $this->createInactiveContext('test_context_2');
    $this->assertFalse($this->contextManager->isActiveContext($context1->getName()), 'A context is active before it is set.');

    $this->contextManager->setActiveContexts([$context1->getName(), $context2->getName()]);
    $this->contextManager->unsetActiveContexts([$context2->getName()]);

    $this->assertTrue($this->contextManager->isActiveContext($context1->getName()), 'The set context is not active.');
    $this->assertFalse($this->contextManager->isActiveContext($context2->getName()), 'The unset context is active.');
    $active_contexts = $this->contextManager->getActiveContexts();
    $this->assertSame([$context1->id()], array_keys($active_contexts), 'The set context is not the only active context.');
  }

  /**
   * Disabled contexts and names that match no context are not set.
   */
  public function testSetActiveContextsIgnoresDisabledAndUnknown() {
    $disabled = $this->createInactiveContext('test_disabled');
    $disabled->set('disabled', TRUE)->save();
    $enabled = $this->createInactiveContext('test_enabled');

    $this->contextManager->setActiveContexts([
      $disabled->getName(),
      'test_missing',
      $enabled->getName(),
    ]);

    $this->assertSame([$enabled->id()], array_keys($this->contextManager->getActiveContexts()), 'Only the enabled context is active.');
  }

  /**
   * The active contexts stay sorted by weight after contexts are set.
   *
   * Reactions such as Theme use the first active context that has them, so a
   * context set in code must not always come last.
   */
  public function testSetActiveContextsKeepsWeightOrder() {
    $sitewide = Context::create([
      'name' => 'test_sitewide',
      'weight' => 10,
    ]);
    $sitewide->save();
    $heavy = $this->createInactiveContext('test_heavy', 20);
    $light = $this->createInactiveContext('test_light', -10);

    $this->contextManager->setActiveContexts([$heavy->getName(), $light->getName()]);

    $this->assertSame([
      $light->id(),
      $sitewide->id(),
      $heavy->id(),
    ], array_keys($this->contextManager->getActiveContexts()));
  }

  /**
   * A context unset before the evaluation is not made active by it.
   */
  public function testUnsetActiveContextsBeforeEvaluation() {
    $sitewide = Context::create([
      'name' => 'test_sitewide',
    ]);
    $sitewide->save();

    $this->assertFalse($this->contextManager->conditionsHasBeenEvaluated());
    $this->contextManager->unsetActiveContexts([$sitewide->getName()]);

    $this->assertSame([], $this->contextManager->getActiveContexts(), 'The unset context is active.');
  }

  /**
   * The methods can't be called while the conditions are being evaluated.
   *
   * Asking for the active contexts then would start the evaluation again,
   * without end.
   */
  public function testCalledDuringEvaluation() {
    $context = Context::create([
      'name' => 'test_reentrant',
    ]);
    $context->addCondition([
      'id' => 'context_manager_test_reentrant',
    ]);
    $context->save();

    $active_contexts = $this->contextManager->getActiveContexts();

    $this->assertInstanceOf(\LogicException::class, Reentrant::$exception);
    $this->assertStringContainsString('isActiveContext() cannot be called while the context conditions are being evaluated', Reentrant::$exception->getMessage());
    $this->assertSame([$context->id()], array_keys($active_contexts));
  }

  /**
   * Creates a context that its conditions do not make active.
   *
   * The context has a "Request domain" condition for a domain other than the
   * one of the test request.
   *
   * @param string $name
   *   The name of the context.
   * @param int $weight
   *   The weight of the context.
   *
   * @return \Drupal\context\ContextInterface
   *   The saved context.
   */
  protected function createInactiveContext(string $name, int $weight = 0): ContextInterface {
    $context = Context::create([
      'name' => $name,
      'weight' => $weight,
    ]);
    $context->addCondition([
      'id' => 'request_domain',
      'domains' => 'example.com',
    ]);
    $context->save();
    return $context;
  }

}
