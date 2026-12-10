<?php

namespace Drupal\Tests\exif\Functional;

use Drupal\exif\ExifHelper;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the file upload functionality.
 */
#[Group('exif')]
#[RunTestsInSeparateProcesses]
class MediaImageUploaderTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Modules to enable.
   *
   * @var array
   */
  protected static $modules = ['exif_test_helper'];

  /**
   * Tests that media form.
   */
  public function testMediaEditForm() {
    // Login as user 1.
    $this->drupalLogin($this->rootUser);

    // A video media type doesn't have the EXIF field.
    $this->drupalGet('admin/structure/media/manage/remote_video');
    $session_assert = $this->assertSession();
    $session_assert->statusCodeEquals(200);
    $session_assert->fieldNotExists('exif_image_field');

    // The Image media type has the EXIF field visible.
    $this->drupalGet('admin/structure/media/manage/image');
    $session_assert = $this->assertSession();
    $session_assert->statusCodeEquals(200);
    $session_assert->fieldExists('exif_image_field');
    $session_assert->fieldExists('exif_alt');
    $session_assert->pageTextContains('If other fields are available they can have meta data automatically loaded into them when images are uploaded.');
    $session_assert->fieldNotExists('exif_map_field_string');

    // Save the form just to make sure there are no schema errors.
    $this->submitForm([], 'Save');
    $session_assert = $this->assertSession();
    $session_assert->statusCodeEquals(200);
    $session_assert->pageTextContains('The media type Image has been updated.');

    // Add an extra text field.
    $field_storage = FieldStorageConfig::create([
      'field_name' => 'field_string',
      'entity_type' => 'media',
      'type' => 'text',
      'cardinality' => 1,
      'locked' => FALSE,
      'indexes' => [],
      'settings' => [],
    ]);
    $field_storage->save();
    $field_instance = FieldConfig::create([
      'field_storage' => $field_storage,
      'bundle' => 'image',
      'label' => 'Test string',
      'settings' => [],
    ]);
    $field_instance->save();

    // Reload the Image media type edit form and confirm new settings are
    // available.
    $this->drupalGet('admin/structure/media/manage/image');
    $session_assert = $this->assertSession();
    $session_assert->statusCodeEquals(200);
    $session_assert->pageTextNotContains('If other fields are available they can have meta data automatically loaded into them when images are uploaded.');
    $session_assert->selectExists('exif_map_field_string');

    // Verify all of the expected fields are available in the selector.
    foreach (ExifHelper::allMetaDataAsElements() as $group) {
      foreach ($group as $item) {
        $session_assert->optionExists('exif_map_field_string', $item);
      }
    }

    // Select an option and confirm that the value saves.
    $edit = [
      'exif_map_field_string' => 'iptc:object_name',
    ];
    $this->submitForm($edit, 'Save');
    $session_assert = $this->assertSession();
    $session_assert->statusCodeEquals(200);
    $session_assert->pageTextContains('The media type Image has been updated.');

    // Reload the Image media type edit form and confirm new settings are
    // available.
    $this->drupalGet('admin/structure/media/manage/image');
    $session_assert = $this->assertSession();
    $session_assert->statusCodeEquals(200);
    $session_assert->optionExists('exif_map_field_string', 'iptc:object_name');
  }

}
