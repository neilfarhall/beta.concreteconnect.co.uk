<?php

declare(strict_types=1);

namespace Drupal\Tests\prelinker\Unit;

use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\prelinker\Controller\PreloadListBuilder;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Unit tests for PreloadListBuilder::buildRow() visibility column rendering.
 *
 * The private buildVisibilitySummary() method is tested indirectly via the
 * public buildRow() method (Option A proxy approach). The SUT is instantiated
 * via getMockBuilder with disableOriginalConstructor to avoid the
 * DraggableListBuilder constructor's \Drupal::formBuilder() static call.
 * buildOperations() is also stubbed so the parent::buildRow() chain never
 * attempts real URL generation or access checks.
 * The stringTranslation service is injected manually so that $this->t() works.
 */
#[CoversClass(PreloadListBuilder::class)]
#[Group('prelinker')]
final class PreloadListBuilderTest extends UnitTestCase {

  /**
   * Creates a partially-mocked PreloadListBuilder SUT.
   *
   * The original constructor is disabled to avoid the \Drupal::formBuilder()
   * static call in DraggableListBuilder::__construct(). buildOperations() is
   * stubbed so that parent::buildRow() returns a bare operations placeholder
   * without triggering access checks, URL generation, or cache APIs.
   *
   * @return \Drupal\prelinker\Controller\PreloadListBuilder
   *   The partially mocked list builder.
   */
  private function createSut(): PreloadListBuilder {
    /** @var \Drupal\prelinker\Controller\PreloadListBuilder $sut */
    $sut = $this->getMockBuilder(PreloadListBuilder::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['buildOperations'])
      ->getMock();

    $sut->method('buildOperations')->willReturn([]);
    $sut->setStringTranslation($this->getStringTranslationStub());

    return $sut;
  }

  /**
   * Creates a mock entity for PreloadListBuilder::buildRow().
   *
   * @param array $visibility
   *   The visibility data to return from entity->get('visibility').
   *
   * @return \Drupal\Core\Config\Entity\ConfigEntityInterface
   *   The mocked entity.
   */
  private function createEntity(array $visibility): ConfigEntityInterface {
    $entity = $this->createMock(ConfigEntityInterface::class);

    $entity->method('get')->willReturnMap([
      ['label', 'Test Preload'],
      ['file', '/path/to/font.woff2'],
      ['as', 'font'],
      ['visibility', $visibility],
    ]);

    return $entity;
  }

  /**
   * Tests that an entity with no visibility conditions shows "All pages".
   */
  public function testBuildRowShowsAllPagesWhenNoVisibilityConditions(): void {
    $sut = $this->createSut();
    $entity = $this->createEntity([]);

    $row = $sut->buildRow($entity);

    $this->assertArrayHasKey('visibility', $row);
    $this->assertSame('All pages', (string) $row['visibility']['#markup']);
  }

  /**
   * Tests the request_path condition summary without negation.
   */
  public function testBuildRowShowsPathSummaryForRequestPath(): void {
    $sut = $this->createSut();
    $entity = $this->createEntity([
      'request_path' => [
        'id' => 'request_path',
        'negate' => FALSE,
        'pages' => "/node/1\n/node/2",
      ],
    ]);

    $row = $sut->buildRow($entity);

    $markup = (string) $row['visibility']['#markup'];
    $this->assertStringContainsString('/node/1', $markup);
    $this->assertStringContainsString('/node/2', $markup);
    $this->assertStringStartsWith('Path:', $markup);
  }

  /**
   * Tests that request_path with negate=true shows "Path (except): ..." prefix.
   */
  public function testBuildRowShowsNegatedPathSummary(): void {
    $sut = $this->createSut();
    $entity = $this->createEntity([
      'request_path' => [
        'id' => 'request_path',
        'negate' => TRUE,
        'pages' => '/node/1',
      ],
    ]);

    $row = $sut->buildRow($entity);

    $markup = (string) $row['visibility']['#markup'];
    $this->assertStringStartsWith('Path (except):', $markup);
  }

  /**
   * Tests that more than two request_path pages appends an ellipsis.
   */
  public function testBuildRowTruncatesRequestPathBeyondTwoPages(): void {
    $sut = $this->createSut();
    $entity = $this->createEntity([
      'request_path' => [
        'id' => 'request_path',
        'negate' => FALSE,
        'pages' => "/node/1\n/node/2\n/node/3",
      ],
    ]);

    $row = $sut->buildRow($entity);

    $markup = (string) $row['visibility']['#markup'];
    // Third page must not appear literally; only an ellipsis indicator.
    $this->assertStringNotContainsString('/node/3', $markup);
    $this->assertStringContainsString('…', $markup);
  }

  /**
   * Tests the language condition summary without negation.
   */
  public function testBuildRowShowsLanguageSummary(): void {
    $sut = $this->createSut();
    $entity = $this->createEntity([
      'language' => [
        'id' => 'language',
        'negate' => FALSE,
        'langcodes' => ['el' => 'el', 'en' => 'en'],
      ],
    ]);

    $row = $sut->buildRow($entity);

    $markup = (string) $row['visibility']['#markup'];
    $this->assertStringStartsWith('Language:', $markup);
    $this->assertStringContainsString('el', $markup);
  }

  /**
   * Tests the language condition summary with negation.
   */
  public function testBuildRowShowsNegatedLanguageSummary(): void {
    $sut = $this->createSut();
    $entity = $this->createEntity([
      'language' => [
        'id' => 'language',
        'negate' => TRUE,
        'langcodes' => ['el' => 'el'],
      ],
    ]);

    $row = $sut->buildRow($entity);

    $markup = (string) $row['visibility']['#markup'];
    $this->assertStringStartsWith('Language (except):', $markup);
  }

  /**
   * Tests the node_type condition summary without negation.
   */
  public function testBuildRowShowsNodeTypeSummary(): void {
    $sut = $this->createSut();
    $entity = $this->createEntity([
      'node_type' => [
        'id' => 'node_type',
        'negate' => FALSE,
        'bundles' => ['article' => 'article', 'page' => 'page'],
      ],
    ]);

    $row = $sut->buildRow($entity);

    $markup = (string) $row['visibility']['#markup'];
    $this->assertStringStartsWith('Content type:', $markup);
    $this->assertStringContainsString('article', $markup);
  }

  /**
   * Tests the current_theme condition summary.
   */
  public function testBuildRowShowsThemeSummary(): void {
    $sut = $this->createSut();
    $entity = $this->createEntity([
      'current_theme' => [
        'id' => 'current_theme',
        'negate' => FALSE,
        'theme' => 'stark',
      ],
    ]);

    $row = $sut->buildRow($entity);

    $markup = (string) $row['visibility']['#markup'];
    $this->assertStringStartsWith('Theme:', $markup);
    $this->assertStringContainsString('stark', $markup);
  }

  /**
   * Tests an unknown condition ID falls through to the default label.
   */
  public function testBuildRowShowsDefaultLabelForUnknownCondition(): void {
    $sut = $this->createSut();
    $entity = $this->createEntity([
      'some_custom_condition' => [
        'id' => 'some_custom_condition',
        'negate' => FALSE,
      ],
    ]);

    $row = $sut->buildRow($entity);

    $markup = (string) $row['visibility']['#markup'];
    // The default branch converts underscores to spaces and ucfirst.
    $this->assertStringContainsString('Some custom condition', $markup);
  }

  /**
   * Tests an unknown negated condition appends "(negated)".
   */
  public function testBuildRowShowsNegatedDefaultLabelForUnknownCondition(): void {
    $sut = $this->createSut();
    $entity = $this->createEntity([
      'some_custom_condition' => [
        'id' => 'some_custom_condition',
        'negate' => TRUE,
      ],
    ]);

    $row = $sut->buildRow($entity);

    $markup = (string) $row['visibility']['#markup'];
    $this->assertStringContainsString('(negated)', $markup);
  }

  /**
   * Tests that multiple conditions are joined by the HTML line-break separator.
   */
  public function testBuildRowJoinsMultipleConditionsWithBr(): void {
    $sut = $this->createSut();
    $entity = $this->createEntity([
      'request_path' => [
        'id' => 'request_path',
        'negate' => FALSE,
        'pages' => '/node/1',
      ],
      'language' => [
        'id' => 'language',
        'negate' => FALSE,
        'langcodes' => ['en' => 'en'],
      ],
    ]);

    $row = $sut->buildRow($entity);

    $markup = (string) $row['visibility']['#markup'];
    $this->assertStringContainsString('<br>', $markup);
    $this->assertStringContainsString('Path:', $markup);
    $this->assertStringContainsString('Language:', $markup);
  }

}
