<?php

/**
 * @file
 * Reapply Redis compression tuning after installing project dependencies.
 *
 * Run with CLI PHP from this checkout. Credentials, cache namespaces, enabled
 * backends, mail settings and scheduler configuration are left unchanged.
 */
if (PHP_SAPI !== 'cli') {
  throw new RuntimeException('Run this setup with CLI PHP.');
}
$root = dirname(__DIR__);
$paths = [
  'backend' => $root . '/web/modules/contrib/redis/src/Cache/CacheBase.php',
  'settings' => $root . '/web/sites/default/settings.php',
];
$before = [];
foreach ($paths as $name => $path) {
  if (!is_file($path) || !is_readable($path) || !is_writable($path)) {
    throw new RuntimeException('Missing or unwritable ' . $name . ' file.');
  }
  $before[$name] = file_get_contents($path);
}
$after = $before;
$needle = "      'valid' => 1,\n      'checksum' =>";
$replacement = "      'valid' => 1,\n      // Reset compression metadata when overwriting a shorter cached value.\n      'gz' => FALSE,\n      'checksum' =>";
if (!str_contains($after['backend'], "      'gz' => FALSE,")) {
  if (substr_count($after['backend'], $needle) !== 1) {
    throw new RuntimeException('Redis backend changed; review the compression fix before applying it.');
  }
  $after['backend'] = str_replace($needle, $replacement, $after['backend']);
}
$start = '// BEGIN Concrete Connect Redis cache tuning';
$end = '// END Concrete Connect Redis cache tuning';
$block = $start . <<<'SETTINGS'

// Compress larger values at low CPU cost. Retain expired items for one hour.
$settings['redis_compress_length'] = 1000;
$settings['redis_compress_level'] = 1;
$settings['redis_ttl_offset'] = 3600;
SETTINGS;
$block .= "\n" . $end;
if (str_contains($after['settings'], $start)) {
  $pattern = '/' . preg_quote($start, '/') . '.*?' . preg_quote($end, '/') . '/s';
  if (substr_count($after['settings'], $start) !== 1 || substr_count($after['settings'], $end) !== 1) {
    throw new RuntimeException('Unexpected Redis settings markers; no files changed.');
  }
  $after['settings'] = preg_replace($pattern, $block, $after['settings'], 1);
}
else {
  foreach (token_get_all($after['settings']) as $token) {
    if (is_array($token) && $token[0] === T_CLOSE_TAG) {
      throw new RuntimeException('Settings contains a closing PHP tag; add the settings block manually.');
    }
  }
  $after['settings'] = rtrim($after['settings']) . "\n\n" . $block . "\n";
}
foreach ($after as $source) {
  token_get_all($source, TOKEN_PARSE);
}
$changed = array_keys(array_filter($after, static fn($source, $name) => $source !== $before[$name], ARRAY_FILTER_USE_BOTH));
if (!$changed) {
  print "Redis cache tuning is already applied.\n";
  return;
}
$backup = sys_get_temp_dir() . '/cc-redis-before-' . bin2hex(random_bytes(8));
if (!mkdir($backup, 0700)) {
  throw new RuntimeException('Could not create the private backup directory.');
}
foreach ($changed as $name) {
  $saved = $backup . '/' . $name . '.php';
  $handle = fopen($saved, 'x');
  if (!$handle || !chmod($saved, 0600) || fwrite($handle, $before[$name]) !== strlen($before[$name])) {
    throw new RuntimeException('Could not back up ' . $name . '; no configuration files changed.');
  }
  fclose($handle);
}
foreach ($changed as $name) {
  if (file_put_contents($paths[$name], $after[$name], LOCK_EX) !== strlen($after[$name])) {
    throw new RuntimeException('Could not write ' . $name . '; restore the private backup at ' . $backup);
  }
}
print 'Redis tuning applied; private backups: ' . $backup . PHP_EOL;
