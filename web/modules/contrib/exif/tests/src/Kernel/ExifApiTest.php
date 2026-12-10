<?php

namespace Drupal\Tests\exif\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\exif\ExifHelper;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Test certain APIs.
 */
#[Group('exif')]
#[RunTestsInSeparateProcesses]
class ExifApiTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    // Core modules.
    'system',

    // This module.
    'exif',
  ];

  /**
   * Test ExifHelper.
   */
  public function testExifHelper() {
    $module_service = \Drupal::service('extension.list.module');
    $module_path = $module_service->getPath('exif');

    $image_path = ExifHelper::sampleImagePath();
    $this->assertSame($image_path, $module_path . '/sample.jpg');

    $image_url = ExifHelper::sampleImageUrl();
    global $base_url;
    $this->assertSame($image_url, $base_url . '/' . $module_path . '/sample.jpg');

    $meta_data = ExifHelper::allMetaData();
    $expected_categories = [
      'computed',
      'exif',
      'file',
      'gps',
      'ifd0',
      'interop',
      'iptc',
      'thumbnail',
      'winxp',
    ];
    $this->assertSame(array_keys($meta_data), $expected_categories);
    $expected_iptc_keys = [
      'envelope_character_set',
      'record_version',
      'caption',
      'by_line',
      'object_name',
      'keywords',
    ];
    $this->assertSame(array_keys($meta_data['iptc']), $expected_iptc_keys);
  }

}
