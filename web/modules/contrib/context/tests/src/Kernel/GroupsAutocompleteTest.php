<?php

namespace Drupal\Tests\context\Kernel;

use Drupal\context\Entity\Context;
use Drupal\context_ui\Controller\ContextUIController;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the context group autocomplete.
 *
 * @group context
 */
#[Group('context')]
#[RunTestsInSeparateProcesses]
class GroupsAutocompleteTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['context', 'context_ui'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    Context::create([
      'name' => 'grouped',
      'label' => 'Grouped',
      'group' => 'Marketing',
    ])->save();
    Context::create([
      'name' => 'also_grouped',
      'label' => 'Also grouped',
      'group' => 'Marketing',
    ])->save();
    Context::create([
      'name' => 'other_group',
      'label' => 'Other group',
      'group' => 'Sales',
    ])->save();
    Context::create([
      'name' => 'ungrouped',
      'label' => 'Ungrouped',
    ])->save();
  }

  /**
   * Tests that matching groups are returned and ungrouped contexts skipped.
   */
  public function testGroupsAutocomplete(): void {
    $this->assertNull(Context::load('ungrouped')->getGroup());

    $this->assertSame(['Marketing'], $this->getSuggestions('mar'));
    $this->assertSame(['Marketing', 'Sales'], $this->getSuggestions(''));
    $this->assertSame([], $this->getSuggestions('none'));
  }

  /**
   * Gets the autocomplete suggestions for a query.
   *
   * Fails the test if the controller triggers a PHP deprecation, such as
   * passing NULL to stripos() for a context without a group.
   *
   * @param string $query
   *   The text typed into the autocomplete field.
   *
   * @return string[]
   *   The suggested group names, sorted.
   */
  protected function getSuggestions(string $query): array {
    $controller = $this->container->get('class_resolver')
      ->getInstanceFromDefinition(ContextUIController::class);

    $deprecations = [];
    set_error_handler(function (int $errno, string $errstr) use (&$deprecations): bool {
      $deprecations[] = $errstr;
      return TRUE;
    }, E_DEPRECATED);
    try {
      $response = $controller->groupsAutocomplete(new Request(['q' => $query]));
    }
    finally {
      restore_error_handler();
    }
    $this->assertSame([], $deprecations);

    $suggestions = array_column(json_decode($response->getContent(), TRUE), 'value');
    sort($suggestions);
    return $suggestions;
  }

}
