<?php

/**
 * @file
 * Finish compatibility cleanup after Composer installation and database updates.
 */
if (PHP_SAPI !== 'cli' || !defined('DRUPAL_ROOT')) {
  throw new \RuntimeException('Run through Drush CLI after database updates.');
}
if (\Drupal::moduleHandler()->moduleExists('quicktabs') && \Drupal::service('update.update_hook_registry')->getInstalledVersion('quicktabs') < 103001) {
  throw new \RuntimeException('Quick Tabs preparation is incomplete. Run the pre-deployment script against the previous checkout first.');
}
$names = ['jquery_ui_datepicker', 'jquery_ui_slider', 'jquery_ui_touch_punch', 'linked_field', 'php', 'sliderwidget', 'typed_data'];
$store = \Drupal::keyValue('system.schema');
$before = [];
foreach ($names as $name) {
  if (!\Drupal::moduleHandler()->moduleExists($name) && $store->get($name) !== NULL) {
    $before[$name] = $store->get($name);
  }
}
if ($before) {
  $backup = tempnam(sys_get_temp_dir(), 'cc-orphan-schema-');
  if (!$backup || !chmod($backup, 0600) || file_put_contents($backup, json_encode($before, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)) === FALSE) {
    throw new \RuntimeException('Could not back up orphan schema records; no records removed.');
  }
  foreach (array_keys($before) as $name) {
    $store->delete($name);
  }
  print 'Removed only disabled/missing legacy schema records; previous values: ' . $backup . PHP_EOL;
}
print "Compatibility cleanup complete. No content, mail transport, Cloudflare settings or scheduler jobs changed.\n";
