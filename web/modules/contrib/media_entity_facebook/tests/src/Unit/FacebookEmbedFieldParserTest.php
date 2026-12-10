<?php

declare(strict_types=1);

namespace Drupal\Tests\media_entity_facebook\Unit;

use Drupal\media_entity_facebook\Plugin\media\Source\Facebook;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests extracting the Facebook post URL from the source field value.
 */
#[CoversClass(Facebook::class)]
#[Group('media_entity_facebook')]
class FacebookEmbedFieldParserTest extends UnitTestCase {

  /**
   * Tests that valid post URLs and embed codes are recognized.
   */
  #[DataProvider('providerValidInput')]
  public function testValidInput(string $input, string $expected): void {
    $this->assertSame($expected, Facebook::parseFacebookEmbedField($input));
  }

  /**
   * Data provider for testValidInput().
   */
  public static function providerValidInput(): array {
    $post = 'https://www.facebook.com/FacebookForDevelopers/posts/10151471074398553';
    return [
      'post URL' => [$post, $post],
      'post URL without www' => [
        'https://facebook.com/FacebookForDevelopers/posts/10151471074398553',
        'https://facebook.com/FacebookForDevelopers/posts/10151471074398553',
      ],
      'video URL' => [
        'https://www.facebook.com/facebook/videos/10153231379946729/',
        'https://www.facebook.com/facebook/videos/10153231379946729/',
      ],
      'permalink URL with query string' => [
        'https://www.facebook.com/permalink.php?story_fbid=123&id=456',
        'https://www.facebook.com/permalink.php?story_fbid=123&id=456',
      ],
      'uppercase domain' => [
        'https://WWW.FACEBOOK.COM/FacebookForDevelopers/posts/1',
        'https://WWW.FACEBOOK.COM/FacebookForDevelopers/posts/1',
      ],
      'shortened fb.watch URL' => [
        'https://fb.watch/abcDEF123/',
        'https://fb.watch/abcDEF123/',
      ],
      'surrounding whitespace is trimmed' => ["  $post \n", $post],
      'iframe embed code' => [
        '<iframe src="https://www.facebook.com/plugins/post.php?href=' . urlencode($post) . '&show_text=true&width=500" width="500" height="498" style="border:none;overflow:hidden" scrolling="no" frameborder="0" allowfullscreen="true"></iframe>',
        $post,
      ],
      'video iframe embed code' => [
        '<iframe src="https://www.facebook.com/plugins/video.php?height=314&href=' . urlencode('https://www.facebook.com/facebook/videos/10153231379946729/') . '&show_text=false&width=560"></iframe>',
        'https://www.facebook.com/facebook/videos/10153231379946729/',
      ],
    ];
  }

  /**
   * Tests that invalid values are rejected.
   */
  #[DataProvider('providerInvalidInput')]
  public function testInvalidInput(string $input): void {
    $this->assertFalse(Facebook::parseFacebookEmbedField($input));
  }

  /**
   * Data provider for testInvalidInput().
   */
  public static function providerInvalidInput(): array {
    return [
      'empty string' => [''],
      'whitespace only' => ['   '],
      'plain text' => ['Hello world'],
      'insecure http URL' => ['http://www.facebook.com/FacebookForDevelopers/posts/1'],
      'other domain' => ['https://www.example.com/FacebookForDevelopers/posts/1'],
      'look-alike domain' => ['https://facebook.com.example.com/posts/1'],
      'facebook in path only' => ['https://www.example.com/https://www.facebook.com/'],
      'iframe without src' => ['<iframe width="500"></iframe>'],
      'iframe without href parameter' => ['<iframe src="https://www.facebook.com/plugins/post.php?width=500"></iframe>'],
      'iframe with foreign href' => [
        '<iframe src="https://www.facebook.com/plugins/post.php?href=' . urlencode('https://www.example.com/posts/1') . '"></iframe>',
      ],
      'non-iframe markup' => ['<div data-href="https://www.facebook.com/FacebookForDevelopers/posts/1"></div>'],
    ];
  }

}
