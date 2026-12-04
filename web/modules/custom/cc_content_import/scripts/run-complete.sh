#!/usr/bin/env bash
# Run from the project root with migrate_source configured. Use separate PHP
# processes so a full refresh does not retain every entity in memory.
set -euo pipefail
DRUSH=(php vendor/bin/drush)
"${DRUSH[@]}" php:script web/modules/custom/cc_content_import/scripts/prepare-complete.php
mapfile -t migrations < <("${DRUSH[@]}" php:eval '
$ids = array_keys(\Drupal::entityTypeManager()->getStorage("migration")->loadByProperties(["migration_group" => "cc_full"]));
sort($ids);
print implode(PHP_EOL, $ids) . PHP_EOL;
')
for migration in "${migrations[@]}"; do
  "${DRUSH[@]}" migrate:import "$migration" "$@"
done
"${DRUSH[@]}" cache:rebuild
