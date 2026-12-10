<?php

declare(strict_types=1);

namespace Drupal\Tests\media_entity_facebook\Kernel;

use Drupal\media\Entity\Media;
use Drupal\media_entity_facebook\Plugin\Validation\Constraint\FacebookEmbedCodeConstraintValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests validating the source field of Facebook media.
 */
#[CoversClass(FacebookEmbedCodeConstraintValidator::class)]
#[Group('media_entity_facebook')]
#[RunTestsInSeparateProcesses]
class FacebookEmbedCodeConstraintTest extends FacebookKernelTestBase {

  /**
   * Returns the source field violation messages for a value.
   *
   * @param string $value
   *   The source field value.
   *
   * @return string[]
   *   The violation messages.
   */
  protected function getSourceFieldViolations(string $value): array {
    $media = Media::create([
      'bundle' => $this->mediaType->id(),
      'name' => 'Facebook post',
      $this->sourceFieldName => $value,
    ]);
    $messages = [];
    foreach ($media->validate()->getByField($this->sourceFieldName) as $violation) {
      $messages[] = (string) $violation->getMessage();
    }
    return $messages;
  }

  /**
   * Tests that valid post URLs and embed codes pass validation.
   */
  #[DataProvider('providerValidValues')]
  public function testValidValues(string $value): void {
    $this->assertSame([], $this->getSourceFieldViolations($value));
  }

  /**
   * Data provider for testValidValues().
   */
  public static function providerValidValues(): array {
    return [
      'post URL' => [static::POST_URL],
      'video URL' => ['https://www.facebook.com/facebook/videos/10153231379946729/'],
      'fb.watch URL' => ['https://fb.watch/abcDEF123/'],
      'iframe embed code' => [
        '<iframe src="https://www.facebook.com/plugins/post.php?href=' . urlencode(static::POST_URL) . '&width=500"></iframe>',
      ],
    ];
  }

  /**
   * Tests that invalid values fail validation.
   */
  #[DataProvider('providerInvalidValues')]
  public function testInvalidValues(string $value): void {
    $this->assertContains('Not valid Facebook post URL/embed code.', $this->getSourceFieldViolations($value));
  }

  /**
   * Data provider for testInvalidValues().
   */
  public static function providerInvalidValues(): array {
    return [
      'plain text' => ['Hello world'],
      'other domain' => ['https://www.example.com/posts/1'],
      'insecure http URL' => ['http://www.facebook.com/FacebookForDevelopers/posts/1'],
      'iframe with foreign href' => [
        '<iframe src="https://www.facebook.com/plugins/post.php?href=' . urlencode('https://www.example.com/posts/1') . '"></iframe>',
      ],
    ];
  }

}
