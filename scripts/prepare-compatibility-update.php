<?php

/**
 * @file
 * Prepare the CURRENT checkout before deploying the compatibility dependency update.
 *
 * Back up the database first, then run with drush php:script before git pull.
 * This script can be copied outside the checkout from the fetched target commit.
 */
if (PHP_SAPI !== 'cli' || !defined('DRUPAL_ROOT')) {
  throw new \RuntimeException('Run through Drush CLI against the current checkout.');
}
if (version_compare(\Drupal::VERSION, '10.3.0', '<')) {
  throw new \RuntimeException('Update Drupal to at least 10.3 and finish its database updates before preparing the Drupal 11 upgrade.');
}
$obsolete = ['advagg_validator', 'advagg_ext_minify', 'advagg_css_minify', 'advagg_js_minify', 'advagg'];
$themes = \Drupal::config('core.extension')->get('theme') ?? [];
$remove_themes = array_values(array_intersect(['pinkdexo_admin', 'seven'], array_keys($themes)));
foreach ($remove_themes as $name) {
  if (in_array($name, [\Drupal::config('system.theme')->get('default'), \Drupal::config('system.theme')->get('admin')], TRUE)) {
    throw new \RuntimeException('Select an appropriate replacement for active theme ' . $name . ' before continuing.');
  }
}
$registry = \Drupal::service('update.update_hook_registry');
$bridge_needed = \Drupal::moduleHandler()->moduleExists('quicktabs') && $registry->getInstalledVersion('quicktabs') < 103001;
$snapshot = [
  'extensions' => \Drupal::config('core.extension')->getRawData(),
  'performance' => \Drupal::config('system.performance')->getRawData(),
  'quicktabs_schema' => $registry->getInstalledVersion('quicktabs'),
];
$backup = tempnam(sys_get_temp_dir(), 'cc-compat-preparation-');
if (!$backup || !chmod($backup, 0600) || file_put_contents($backup, json_encode($snapshot, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)) === FALSE) {
  throw new \RuntimeException('Could not save preparation metadata; no changes made.');
}
print 'Preparation metadata: ' . $backup . PHP_EOL;

$temporary_cookie_dir = NULL;
if ($bridge_needed) {
  if (!class_exists(\ZipArchive::class)) {
    throw new \RuntimeException('The PHP ZIP extension is required for the verified intermediate migration.');
  }
  // Execute the actual 4.2.1 update hook. It only enables js_cookie; no Quick Tabs
  // application files, Composer constraints or unrelated update hooks are changed.
  $archives = [
    'quicktabs' => ['https://ftp.drupal.org/files/projects/quicktabs-4.2.1.zip', '7bb495c71a93d811175e8080055881ee049f5fca00c4822e3d1148dc2cb7a568'],
    'js_cookie' => ['https://ftp.drupal.org/files/projects/js_cookie-1.0.2.zip', '0271c58eebfbc7283109349b4207f56da078ee42351193dbd0106965c98afefa'],
  ];
  $cookie_dir = DRUPAL_ROOT . '/modules/contrib/js_cookie';
  $cookie_existed = is_dir($cookie_dir) || is_link($cookie_dir);
  $cookie_enabled = \Drupal::moduleHandler()->moduleExists('js_cookie');
  $zip_files = [];
  $hook_file = NULL;
  $cookie_created = FALSE;
  try {
    foreach ($archives as $name => [$url, $sha256]) {
      if ($name === 'js_cookie' && $cookie_existed) {
        continue;
      }
      $bytes = (string) \Drupal::httpClient()->get($url, ['connect_timeout' => 10, 'timeout' => 60, 'verify' => TRUE, 'allow_redirects' => ['protocols' => ['https']]])->getBody();
      if (!hash_equals($sha256, hash('sha256', $bytes))) {
        throw new \RuntimeException('Official archive checksum mismatch: ' . $name);
      }
      $file = tempnam(sys_get_temp_dir(), 'cc-compat-archive-');
      if (!$file || !chmod($file, 0600) || file_put_contents($file, $bytes) === FALSE) {
        throw new \RuntimeException('Could not save verified archive.');
      }
      $zip_files[$name] = $file;
    }
    $zip = new \ZipArchive();
    if ($zip->open($zip_files['quicktabs']) !== TRUE) {
      throw new \RuntimeException('Could not open verified Quick Tabs archive.');
    }
    $hook = $zip->getFromName('quicktabs/quicktabs.install');
    $zip->close();
    if ($hook === FALSE || !str_contains($hook, 'function quicktabs_update_103001()')) {
      throw new \RuntimeException('Expected intermediate update hook not found.');
    }
    if (!$cookie_existed) {
      $zip = new \ZipArchive();
      if ($zip->open($zip_files['js_cookie']) !== TRUE) {
        throw new \RuntimeException('Could not open verified js_cookie archive.');
      }
      // Validate every path and reject links before extracting the temporary module.
      for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);
        $zip->getExternalAttributesIndex($i, $os, $attributes);
        if (!str_starts_with($name, 'js_cookie/') || in_array('..', explode('/', $name), TRUE) || str_contains($name, '\\') || (($attributes >> 16) & 0170000) === 0120000) {
          throw new \RuntimeException('Unsafe path in verified module archive.');
        }
      }
      $cookie_created = TRUE;
      if (!$zip->extractTo(DRUPAL_ROOT . '/modules/contrib')) {
        throw new \RuntimeException('Could not extract temporary js_cookie module.');
      }
      $zip->close();
    }
    if (!function_exists('quicktabs_update_103001')) {
      $hook_file = tempnam(sys_get_temp_dir(), 'cc-quicktabs-update-');
      if (!$hook_file || !chmod($hook_file, 0600) || file_put_contents($hook_file, $hook) === FALSE) {
        throw new \RuntimeException('Could not save intermediate update hook.');
      }
      require $hook_file;
    }
    \Drupal::service('extension.list.module')->reset();
    quicktabs_update_103001();
    // Advance only after the genuine upstream migration succeeded.
    $registry->setInstalledVersion('quicktabs', 103001);
    print "Completed the upstream Quick Tabs 103001 intermediate migration.\n";
  }
  finally {
    if (!$cookie_enabled && \Drupal::moduleHandler()->moduleExists('js_cookie')) {
      \Drupal::service('module_installer')->uninstall(['js_cookie']);
    }
    if ($cookie_created) {
      // Keep discovery paths valid until all module/theme uninstalls have finished.
      $temporary_cookie_dir = $cookie_dir;
    }
    foreach ($zip_files as $file) {
      unlink($file);
    }
    if ($hook_file) {
      unlink($hook_file);
    }
  }
}
$remove_modules = array_values(array_filter($obsolete, static fn($name) => \Drupal::moduleHandler()->moduleExists($name)));
if ($remove_modules) {
  $problems = \Drupal::service('module_installer')->validateUninstall($remove_modules);
  if ($problems) {
    throw new \RuntimeException('Obsolete module uninstall validation failed: ' . json_encode($problems));
  }
  \Drupal::service('module_installer')->uninstall($remove_modules);
}
if ($remove_themes) {
  \Drupal::service('theme_installer')->uninstall($remove_themes);
}
\Drupal::configFactory()->getEditable('system.performance')->set('css.preprocess', TRUE)->set('js.preprocess', TRUE)->save();
if ($temporary_cookie_dir) {
  \Drupal::service('extension.list.module')->reset();
  \Drupal::service('file_system')->deleteRecursive($temporary_cookie_dir);
}
print "Compatibility preparation complete. Deploy the new manifest/source, install Composer dependencies, then run database updates.\n";
