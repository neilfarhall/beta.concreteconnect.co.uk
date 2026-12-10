<?php

declare(strict_types=1);

namespace Drupal\Tests\media_entity_facebook\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use Drupal\media\MediaTypeInterface;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;

/**
 * Base class for Media Entity Facebook kernel tests.
 */
abstract class FacebookKernelTestBase extends KernelTestBase {

  use MediaTypeCreationTrait;
  use UserCreationTrait;

  /**
   * A Facebook post URL.
   */
  protected const POST_URL = 'https://www.facebook.com/FacebookForDevelopers/posts/10151471074398553';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'field',
    'file',
    'image',
    'media',
    'media_entity_facebook',
    'system',
    'user',
  ];

  /**
   * The Facebook media type.
   */
  protected MediaTypeInterface $mediaType;

  /**
   * The name of the source field.
   */
  protected string $sourceFieldName;

  /**
   * The requests sent through the mocked HTTP client.
   *
   * @var array
   */
  protected array $history = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installSchema('file', 'file_usage');
    $this->installEntitySchema('media');
    $this->installConfig(['field', 'system', 'image', 'file', 'media', 'media_entity_facebook']);

    // The fetcher must never reach the real Facebook API.
    $this->mockHttpClient([]);

    $this->mediaType = $this->createMediaType('facebook', ['id' => 'facebook']);
    $this->sourceFieldName = $this->mediaType->getSource()
      ->getSourceFieldDefinition($this->mediaType)
      ->getName();

    $this->setUpCurrentUser([], ['view media']);
  }

  /**
   * Replaces the HTTP client with one that returns the given responses.
   *
   * A request beyond the queued responses makes the mock handler throw an
   * exception, so unexpected API requests fail the test.
   *
   * @param array $responses
   *   Responses or exceptions to return, in order.
   */
  protected function mockHttpClient(array $responses): void {
    $this->history = [];
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($this->history));
    $this->container->set('http_client', new Client(['handler' => $stack]));
    $this->resetFetcher();
  }

  /**
   * Saves the module settings and makes the fetcher use them.
   *
   * @param array $settings
   *   The media_entity_facebook.settings values to set.
   */
  protected function setFacebookSettings(array $settings): void {
    $config = $this->config('media_entity_facebook.settings');
    foreach ($settings as $key => $value) {
      $config->set($key, $value);
    }
    $config->save();
    $this->resetFetcher();
  }

  /**
   * Makes the next use of the media source build a new fetcher.
   *
   * The fetcher reads its configuration and HTTP client when constructed, and
   * the media source plugin keeps the fetcher it was given.
   */
  protected function resetFetcher(): void {
    $this->container->set('media_entity_facebook.facebook_fetcher', NULL);
    $entity_type_manager = $this->container->get('entity_type.manager');
    $entity_type_manager->getStorage('media_type')->resetCache();
    $entity_type_manager->getStorage('media')->resetCache();
  }

  /**
   * Creates and saves a Facebook media item.
   *
   * @param string $value
   *   The source field value: a post URL or an embed code.
   */
  protected function createFacebookMedia(string $value = self::POST_URL): MediaInterface {
    $media = Media::create([
      'bundle' => $this->mediaType->id(),
      'name' => 'Facebook post',
      $this->sourceFieldName => $value,
    ]);
    $media->save();
    return $media;
  }

}
