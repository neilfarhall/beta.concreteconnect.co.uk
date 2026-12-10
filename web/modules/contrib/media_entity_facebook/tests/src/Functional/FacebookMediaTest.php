<?php

declare(strict_types=1);

namespace Drupal\Tests\media_entity_facebook\Functional;

use Drupal\media\MediaTypeInterface;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests creating and viewing Facebook media and the settings form.
 *
 * The Facebook JavaScript SDK does not run in these tests, so they check the
 * markup the module outputs, not the post Facebook would load into it.
 */
#[Group('media_entity_facebook')]
#[RunTestsInSeparateProcesses]
class FacebookMediaTest extends BrowserTestBase {

  use MediaTypeCreationTrait;

  /**
   * A Facebook post URL.
   */
  protected const POST_URL = 'https://www.facebook.com/FacebookForDevelopers/posts/10151471074398553';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['media', 'media_entity_facebook'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * The Facebook media type.
   */
  protected MediaTypeInterface $mediaType;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->mediaType = $this->createMediaType('facebook', [
      'id' => 'facebook',
      'label' => 'Facebook',
    ]);

    // The media type form sets up the view display like this.
    $display = $this->container->get('entity_display.repository')
      ->getViewDisplay('media', $this->mediaType->id());
    $this->mediaType->getSource()->prepareViewDisplay($this->mediaType, $display);
    $display->save();

    // Media items have their own page only when standalone URLs are enabled.
    $this->config('media.settings')->set('standalone_url', TRUE)->save();
    $this->container->get('router.builder')->rebuild();
  }

  /**
   * Tests creating Facebook media through the UI and viewing it.
   */
  public function testCreateAndViewFacebookMedia(): void {
    $this->drupalLogin($this->drupalCreateUser([
      'create facebook media',
      'view media',
    ]));
    $source_field = $this->mediaType->getSource()
      ->getSourceFieldDefinition($this->mediaType)
      ->getName();

    // An invalid value is rejected.
    $this->drupalGet('media/add/facebook');
    $this->submitForm([
      'name[0][value]' => 'Invalid post',
      $source_field . '[0][value]' => 'https://www.example.com/posts/1',
    ], 'Save');
    $this->assertSession()->statusMessageContains('Not valid Facebook post URL/embed code.', 'error');

    // A valid post URL is saved.
    $this->submitForm([
      'name[0][value]' => 'Facebook post',
      $source_field . '[0][value]' => static::POST_URL,
    ], 'Save');
    $this->assertSession()->statusMessageContains('Facebook Facebook post has been created.', 'status');

    $media_items = $this->container->get('entity_type.manager')
      ->getStorage('media')
      ->loadByProperties(['name' => 'Facebook post']);
    $this->assertCount(1, $media_items);
    $media = reset($media_items);

    // The media page contains the embedded post markup.
    $this->drupalGet($media->toUrl());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementAttributeContains('css', '.facebook-embedded-content div.fb-post', 'data-href', static::POST_URL);
    $this->assertSession()->elementAttributeContains('css', '.facebook-embedded-content script[src^="https://connect.facebook.net/"]', 'src', 'https://connect.facebook.net/en_US/sdk.js');
  }

  /**
   * Tests the settings form.
   */
  public function testSettingsForm(): void {
    $this->drupalGet('admin/config/media/facebook-settings');
    $this->assertSession()->statusCodeEquals(403);

    $this->drupalLogin($this->drupalCreateUser(['administer media']));
    $this->drupalGet('admin/config/media/facebook-settings');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->fieldValueEquals('facebook_app_id', '');
    $this->assertSession()->fieldValueEquals('facebook_app_secret', '');
    $this->assertSession()->checkboxChecked('use_embedded_posts');

    $this->submitForm([
      'facebook_app_id' => 'test-app-id',
      'facebook_app_secret' => 'test-app-secret',
      'use_embedded_posts' => FALSE,
    ], 'Save configuration');
    $this->assertSession()->statusMessageContains('The configuration options have been saved.', 'status');
    $this->assertSession()->fieldValueEquals('facebook_app_id', 'test-app-id');
    $this->assertSession()->fieldValueEquals('facebook_app_secret', 'test-app-secret');
    $this->assertSession()->checkboxNotChecked('use_embedded_posts');

    $this->container->get('config.factory')->reset('media_entity_facebook.settings');
    $config = $this->config('media_entity_facebook.settings');
    $this->assertSame('test-app-id', $config->get('facebook_app_id'));
    $this->assertSame('test-app-secret', $config->get('facebook_app_secret'));
    $this->assertFalse($config->get('use_embedded_posts'));
  }

}
