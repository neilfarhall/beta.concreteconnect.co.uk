<?php

/**
 * @file
 * Use dedicated CLI scheduling instead of browser-triggered Ultimate Cron.
 *
 * Run through Drush after configuring the minute-by-minute CLI worker.
 * Changes only the scheduler_cron job, and saves its prior configuration.
 */
if (PHP_SAPI !== 'cli') {
  throw new \RuntimeException('Run this setup through Drush CLI.');
}
if (!\Drupal::moduleHandler()->moduleExists('scheduler')) {
  throw new \RuntimeException('The Scheduler module must be enabled.');
}
$config = \Drupal::configFactory()->getEditable('ultimate_cron.job.scheduler_cron');
if ($config->isNew() || !$config->get('status')) {
  print "Browser scheduler is already disabled or not configured.\n";
  return;
}
$before = $config->getRawData();
$backup = tempnam(sys_get_temp_dir(), 'cc-scheduler-job-before-');
if (!$backup || !chmod($backup, 0600)
  || file_put_contents($backup, json_encode($before, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)) === FALSE) {
  throw new \RuntimeException('Could not back up the scheduler job; no settings changed.');
}
$config->set('status', FALSE)->save();
$after = $config->getRawData();
$after['status'] = $before['status'];
if ($after !== $before) {
  throw new \RuntimeException('Unexpected scheduler configuration change.');
}
print 'Disabled browser scheduler; previous settings saved to ' . $backup . PHP_EOL;
