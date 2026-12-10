<?php

declare(strict_types=1);

namespace Drupal\Tests\media_entity_facebook\Unit;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\MemoryBackend;
use Drupal\Core\Language\Language;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\media_entity_facebook\FacebookFetcher;
use Drupal\Tests\UnitTestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the Facebook fetcher without contacting Facebook.
 *
 * The HTTP client is backed by a Guzzle mock handler, so no real Facebook app
 * credentials are needed.
 */
#[CoversClass(FacebookFetcher::class)]
#[Group('media_entity_facebook')]
class FacebookFetcherTest extends UnitTestCase {

  /**
   * A Facebook post URL.
   */
  protected const POST_URL = 'https://www.facebook.com/FacebookForDevelopers/posts/10151471074398553';

  /**
   * The requests sent through the mocked HTTP client.
   *
   * @var array
   */
  protected array $history = [];

  /**
   * The error messages logged by the fetcher.
   *
   * @var string[]
   */
  protected array $loggedErrors = [];

  /**
   * Creates a fetcher with mocked dependencies.
   *
   * @param array $settings
   *   The media_entity_facebook.settings values.
   * @param array $responses
   *   Responses or exceptions the mocked HTTP client returns, in order. A
   *   request beyond these makes the mock handler throw an exception.
   * @param string $langcode
   *   The current language code.
   */
  protected function createFetcher(array $settings, array $responses = [], string $langcode = 'en'): FacebookFetcher {
    $settings += [
      'facebook_app_id' => '',
      'facebook_app_secret' => '',
      'use_embedded_posts' => TRUE,
    ];

    $this->history = [];
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($this->history));
    $client = new Client(['handler' => $stack]);

    $this->loggedErrors = [];
    $logger = $this->createStub(LoggerChannelInterface::class);
    $logger->method('error')->willReturnCallback(function ($message, array $context = []): void {
      $this->loggedErrors[] = strtr((string) $message, $context);
    });
    $logger_factory = $this->createStub(LoggerChannelFactoryInterface::class);
    $logger_factory->method('get')->willReturnCallback(fn (string $channel) => $channel === 'media_entity_facebook' ? $logger : NULL);

    $language_manager = $this->createStub(LanguageManagerInterface::class);
    $language_manager->method('getCurrentLanguage')->willReturn(new Language(['id' => $langcode]));

    $time = $this->createStub(TimeInterface::class);
    $time->method('getRequestTime')->willReturn(1_700_000_000);
    $time->method('getCurrentTime')->willReturn(1_700_000_000);

    return new FacebookFetcher(
      $logger_factory,
      $client,
      $language_manager,
      $this->getConfigFactoryStub(['media_entity_facebook.settings' => $settings]),
      new MemoryBackend($time),
      $time,
    );
  }

  /**
   * Returns the settings for oEmbed API mode with fake credentials.
   */
  protected static function oembedSettings(): array {
    return [
      'facebook_app_id' => 'test-app-id',
      'facebook_app_secret' => 'test-app-secret',
      'use_embedded_posts' => FALSE,
    ];
  }

  /**
   * Returns a fake oEmbed API response.
   */
  protected static function oembedResponse(string $html = '<iframe src="https://www.facebook.com/plugins/post.php"></iframe>'): Response {
    return new Response(200, ['Content-Type' => 'application/json'], json_encode([
      'author_name' => 'Facebook for Developers',
      'author_url' => 'https://www.facebook.com/FacebookForDevelopers',
      'provider_name' => 'Facebook',
      'type' => 'rich',
      'version' => '1.0',
      'width' => 552,
      'height' => 400,
      'html' => $html,
    ]));
  }

  /**
   * Tests embedded posts mode, which does not call the API.
   */
  public function testEmbeddedPosts(): void {
    $fetcher = $this->createFetcher(['use_embedded_posts' => TRUE]);
    $data = $fetcher->getOembedData(self::POST_URL);

    $this->assertSame([], $this->history, 'No HTTP request is sent in embedded posts mode.');
    $this->assertSame('Facebook', $data['author_name']);
    $this->assertSame('500', $data['width']);
    $this->assertSame('auto', $data['height']);
    $this->assertSame(self::POST_URL, $data['url']);
    $this->assertSame('media_entity_facebook', $data['html']['#theme']);
    $this->assertSame(self::POST_URL, $data['html']['#url']);
    $this->assertFalse($data['html']['#is_iframe']);
    $this->assertSame('en_US', $data['html']['#fb_sdk_langcode']);
  }

  /**
   * Tests mapping the current language to a Facebook SDK locale.
   */
  #[DataProvider('providerSdkLangcode')]
  public function testSdkLangcode(string $langcode, string $expected): void {
    $fetcher = $this->createFetcher(['use_embedded_posts' => TRUE], [], $langcode);
    $data = $fetcher->getOembedData(self::POST_URL);
    $this->assertSame($expected, $data['html']['#fb_sdk_langcode']);
  }

  /**
   * Data provider for testSdkLangcode().
   */
  public static function providerSdkLangcode(): array {
    return [
      'English' => ['en', 'en_US'],
      'Hungarian' => ['hu', 'hu_HU'],
      'Slovak' => ['sk', 'sk_SK'],
      'Brazilian Portuguese' => ['pt-br', 'pt_BR'],
      'Traditional Chinese' => ['zh-hant', 'zh_CN'],
      'unmapped language falls back to English' => ['eo', 'en_US'],
      'unknown language falls back to English' => ['xx-unknown', 'en_US'],
    ];
  }

  /**
   * Tests the request sent to the oEmbed API and the returned data.
   */
  #[DataProvider('providerOembedEndpoint')]
  public function testOembedRequest(string $url, string $expected_path): void {
    $html = '<iframe src="https://www.facebook.com/plugins/post.php?href=test"></iframe>';
    $fetcher = $this->createFetcher(static::oembedSettings(), [static::oembedResponse($html)], 'hu');
    $data = $fetcher->getOembedData($url);

    $this->assertCount(1, $this->history);
    /** @var \Psr\Http\Message\RequestInterface $request */
    $request = $this->history[0]['request'];
    $this->assertSame('GET', $request->getMethod());
    $this->assertSame('https', $request->getUri()->getScheme());
    $this->assertSame('graph.facebook.com', $request->getUri()->getHost());
    $this->assertSame($expected_path, $request->getUri()->getPath());
    parse_str($request->getUri()->getQuery(), $query);
    $this->assertSame($url, $query['url']);
    $this->assertSame('test-app-id|test-app-secret', $query['access_token']);
    $this->assertSame('hu_HU', $query['sdklocale']);
    $this->assertSame(5, $this->history[0]['options']['timeout']);

    $this->assertSame('Facebook for Developers', $data['author_name']);
    $this->assertSame(552, $data['width']);
    $this->assertSame(400, $data['height']);
    $this->assertSame('media_entity_facebook', $data['html']['#theme']);
    $this->assertSame($html, $data['html']['#url']);
    $this->assertTrue($data['html']['#is_iframe']);
    $this->assertSame([], $this->loggedErrors);
  }

  /**
   * Data provider for testOembedRequest().
   */
  public static function providerOembedEndpoint(): array {
    return [
      'post' => [self::POST_URL, '/v11.0/oembed_post'],
      'video' => ['https://www.facebook.com/facebook/videos/10153231379946729/', '/v11.0/oembed_video'],
      'fb.watch video' => ['https://fb.watch/abcDEF123/', '/v11.0/oembed_video'],
    ];
  }

  /**
   * Tests that the oEmbed response is cached.
   */
  public function testOembedResponseIsCached(): void {
    // Only one response is queued: a second request would throw an exception.
    $fetcher = $this->createFetcher(static::oembedSettings(), [static::oembedResponse()]);
    $first = $fetcher->getOembedData(self::POST_URL);
    $second = $fetcher->getOembedData(self::POST_URL);

    $this->assertCount(1, $this->history);
    $this->assertEquals($first, $second);
  }

  /**
   * Tests that no request is sent without app credentials.
   */
  #[DataProvider('providerMissingCredentials')]
  public function testMissingCredentials(string $app_id, string $app_secret): void {
    $fetcher = $this->createFetcher([
      'facebook_app_id' => $app_id,
      'facebook_app_secret' => $app_secret,
      'use_embedded_posts' => FALSE,
    ]);

    $this->assertFalse($fetcher->getOembedData(self::POST_URL));
    $this->assertSame([], $this->history);
    $this->assertCount(1, $this->loggedErrors);
    $this->assertStringContainsString('app ID and/or app secret are missing', $this->loggedErrors[0]);
  }

  /**
   * Data provider for testMissingCredentials().
   */
  public static function providerMissingCredentials(): array {
    return [
      'both missing' => ['', ''],
      'secret missing' => ['test-app-id', ''],
      'app ID missing' => ['', 'test-app-secret'],
    ];
  }

  /**
   * Tests that an API error stops further requests in the same request.
   */
  public function testApiErrorAbortsSubsequentRequests(): void {
    $fetcher = $this->createFetcher(static::oembedSettings(), [
      new ConnectException('Connection timed out', new Request('GET', 'https://graph.facebook.com')),
      static::oembedResponse(),
    ]);

    $this->assertFalse($fetcher->getOembedData(self::POST_URL));
    $this->assertFalse($fetcher->getOembedData('https://www.facebook.com/FacebookForDevelopers/posts/2'));

    $this->assertCount(1, $this->history, 'No request is sent after an API error.');
    $this->assertCount(2, $this->loggedErrors);
    $this->assertStringContainsString('Connection timed out', $this->loggedErrors[0]);
    $this->assertStringContainsString('Aborting Facebook oembed API request', $this->loggedErrors[1]);
  }

}
