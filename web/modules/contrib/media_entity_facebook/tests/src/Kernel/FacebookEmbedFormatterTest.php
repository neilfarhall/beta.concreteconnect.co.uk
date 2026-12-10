<?php

declare(strict_types=1);

namespace Drupal\Tests\media_entity_facebook\Kernel;

use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use Drupal\media_entity_facebook\Plugin\Field\FieldFormatter\FacebookEmbedFormatter;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that the Facebook embed formatter renders Facebook media.
 */
#[CoversClass(FacebookEmbedFormatter::class)]
#[Group('media_entity_facebook')]
#[RunTestsInSeparateProcesses]
class FacebookEmbedFormatterTest extends FacebookKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['media_test_source'];

  /**
   * Renders the source field of a media item with the formatter.
   *
   * @param \Drupal\media\MediaInterface $media
   *   The media item. It is loaded again so that the current settings apply.
   *
   * @return array
   *   The render array of the field.
   */
  protected function renderSourceField(MediaInterface $media): array {
    $media = Media::load($media->id());
    $build = $media->get($this->sourceFieldName)->view([
      'type' => 'facebook_embed',
      'label' => 'hidden',
    ]);
    $this->render($build);
    return $build;
  }

  /**
   * Asserts that the embedded post markup points to the given URL.
   *
   * @param string $url
   *   The expected Facebook post URL.
   * @param string $sdk_locale
   *   The expected Facebook SDK locale.
   */
  protected function assertEmbeddedPost(string $url, string $sdk_locale = 'en_US'): void {
    $this->assertCount(1, $this->cssSelect('.facebook-embedded-content'));

    $posts = $this->cssSelect('.facebook-embedded-content div.fb-post');
    $this->assertCount(1, $posts);
    $this->assertSame($url, (string) $posts[0]['data-href']);
    $this->assertSame('500', (string) $posts[0]['data-width']);

    $scripts = $this->cssSelect('.facebook-embedded-content script[src]');
    $this->assertCount(1, $scripts);
    $this->assertSame("https://connect.facebook.net/$sdk_locale/sdk.js#xfbml=1&version=v11.0", (string) $scripts[0]['src']);

    $placeholders = $this->cssSelect('.facebook-embedded-content .fb-media-placeholder-loading');
    $this->assertCount(1, $placeholders);
    $this->assertSame($url, trim((string) $placeholders[0]));
  }

  /**
   * Tests rendering a post URL in embedded posts mode.
   */
  public function testEmbeddedPostFromUrl(): void {
    $media = $this->createFacebookMedia(static::POST_URL);
    $this->renderSourceField($media);

    $this->assertEmbeddedPost(static::POST_URL);
    $this->assertSame([], $this->history, 'Embedded posts mode does not call the Facebook API.');
  }

  /**
   * Tests that the post URL is extracted from an iframe embed code.
   */
  public function testEmbeddedPostFromIframeEmbedCode(): void {
    $embed_code = '<iframe src="https://www.facebook.com/plugins/post.php?href=' . urlencode(static::POST_URL) . '&show_text=true&width=500" width="500" height="498" frameborder="0"></iframe>';
    $media = $this->createFacebookMedia($embed_code);
    $this->renderSourceField($media);

    $this->assertEmbeddedPost(static::POST_URL);
    $this->assertEmpty($this->cssSelect('iframe'), 'The iframe embed code is not output.');
  }

  /**
   * Tests rendering a shortened fb.watch video URL.
   */
  public function testEmbeddedPostFromFbWatchUrl(): void {
    $url = 'https://fb.watch/abcDEF123/';
    $media = $this->createFacebookMedia($url);
    $this->renderSourceField($media);

    $this->assertEmbeddedPost($url);
  }

  /**
   * Tests that the post URL is escaped in the output.
   */
  public function testPostUrlIsEscaped(): void {
    $url = 'https://www.facebook.com/"><script>alert(1)</script>';
    $media = $this->createFacebookMedia($url);
    $this->renderSourceField($media);

    $this->assertEmbeddedPost($url);
    $this->assertNoRaw('<script>alert(1)</script>');
  }

  /**
   * Tests the cache metadata of the rendered field.
   */
  public function testCacheMetadata(): void {
    $media = $this->createFacebookMedia();
    $build = $this->renderSourceField($media);

    $this->assertContains('media:' . $media->id(), $build[0]['#cache']['tags']);
    $this->assertContains('languages', $build[0]['#cache']['contexts']);
  }

  /**
   * Tests the full media view after the media type set up its display.
   */
  public function testMediaEntityView(): void {
    $display = $this->container->get('entity_display.repository')
      ->getViewDisplay('media', $this->mediaType->id());
    $this->mediaType->getSource()->prepareViewDisplay($this->mediaType, $display);
    $display->save();

    $component = $display->getComponent($this->sourceFieldName);
    $this->assertSame('facebook_embed', $component['type']);
    $this->assertSame('visually_hidden', $component['label']);

    $media = $this->createFacebookMedia();
    $build = $this->container->get('entity_type.manager')
      ->getViewBuilder('media')
      ->view($media);
    $this->render($build);

    $this->assertEmbeddedPost(static::POST_URL);
  }

  /**
   * Tests rendering the HTML returned by the oEmbed API.
   *
   * The API is mocked, so no real Facebook app credentials are needed.
   */
  public function testOembed(): void {
    // Media is saved in embedded posts mode, so that saving does not call the
    // API to get the default name and thumbnail.
    $media = $this->createFacebookMedia();

    $html = '<iframe class="oembed-test" src="https://www.facebook.com/plugins/post.php?href=test"></iframe>';
    $this->setFacebookSettings([
      'facebook_app_id' => 'test-app-id',
      'facebook_app_secret' => 'test-app-secret',
      'use_embedded_posts' => FALSE,
    ]);
    $this->mockHttpClient([
      new Response(200, ['Content-Type' => 'application/json'], json_encode([
        'author_name' => 'Facebook for Developers',
        'width' => 552,
        'height' => 400,
        'html' => $html,
      ])),
    ]);
    $this->renderSourceField($media);

    $this->assertCount(1, $this->history);
    $this->assertCount(1, $this->cssSelect('.facebook-embedded-content iframe.oembed-test'));
    $this->assertEmpty($this->cssSelect('div.fb-post'));
    $this->assertEmpty($this->cssSelect('.facebook-embedded-content script'));
  }

  /**
   * Tests that nothing is rendered in oEmbed mode without app credentials.
   */
  public function testOembedWithoutCredentials(): void {
    $media = $this->createFacebookMedia();
    $this->setFacebookSettings(['use_embedded_posts' => FALSE]);
    $this->renderSourceField($media);

    $this->assertSame([], $this->history);
    $this->assertEmpty($this->cssSelect('.facebook-embedded-content'));
  }

  /**
   * Tests that nothing is rendered when the oEmbed API cannot be reached.
   */
  public function testOembedApiError(): void {
    $media = $this->createFacebookMedia();
    $this->setFacebookSettings([
      'facebook_app_id' => 'test-app-id',
      'facebook_app_secret' => 'test-app-secret',
      'use_embedded_posts' => FALSE,
    ]);
    $this->mockHttpClient([
      new ConnectException('Connection timed out', new Request('GET', 'https://graph.facebook.com')),
    ]);
    $this->renderSourceField($media);

    $this->assertCount(1, $this->history);
    $this->assertEmpty($this->cssSelect('.facebook-embedded-content'));
  }

  /**
   * Tests that the formatter renders nothing for other media sources.
   */
  public function testNonFacebookMedia(): void {
    $media_type = $this->createMediaType('test');
    $source_field = $media_type->getSource()->getSourceFieldDefinition($media_type)->getName();
    $media = Media::create([
      'bundle' => $media_type->id(),
      'name' => 'Test media',
      $source_field => static::POST_URL,
    ]);
    $media->save();

    $build = $media->get($source_field)->view(['type' => 'facebook_embed']);
    $this->render($build);

    $this->assertEmpty($this->cssSelect('.facebook-embedded-content'));
  }

  /**
   * Tests that the formatter is only available for media fields.
   */
  public function testIsApplicable(): void {
    $media_field = BaseFieldDefinition::create('string_long')->setTargetEntityTypeId('media');
    $this->assertTrue(FacebookEmbedFormatter::isApplicable($media_field));

    $user_field = BaseFieldDefinition::create('string_long')->setTargetEntityTypeId('user');
    $this->assertFalse(FacebookEmbedFormatter::isApplicable($user_field));
  }

}
