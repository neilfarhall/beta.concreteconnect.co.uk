#!/usr/bin/env bash
# Run from server cron, or as a supervised DDEV worker with --loop.
set -euo pipefail
site_uri=${1:?Usage: run-scheduler.sh SITE_URI [--loop]}
mode=${2:---once}
case "$mode" in --once|--loop) ;; *) echo 'Expected --once or --loop' >&2; exit 2 ;; esac
project_root=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)
runtime_dir=${CC_SCHEDULER_RUNTIME_DIR:-/tmp/concreteconnect-scheduler}
umask 077
mkdir -p "$runtime_dir"
run_once() {
  # Exit 75 is reserved for an overlapping worker; do not report it as success.
  local result=0
  flock -n -E 75 "$runtime_dir/lock" php "$project_root/vendor/drush/drush/drush.php" \
    --root="$project_root/web" --uri="$site_uri" scheduler:cron --nomsg --nolog || result=$?
  if [[ $result -eq 0 ]]; then
    date -u --iso-8601=seconds > "$runtime_dir/last-success.txt" || result=$?
  fi
  return "$result"
}
if [[ $mode == --once ]]; then
  run_once
  exit $?
fi
# DDEV may start the worker before the database is ready.
until php "$project_root/vendor/drush/drush/drush.php" --root="$project_root/web" --uri="$site_uri" \
  php:script "$project_root/scripts/configure-scheduler.php"; do
  echo "Waiting to configure the CLI scheduler; retrying in five seconds." >&2
  sleep 5
done
while true; do
  result=0
  run_once || result=$?
  if [[ $result -ne 0 && $result -ne 75 ]]; then
    echo "Scheduler failed with exit status $result; retrying next minute." >&2
  fi
  # Align checks to minute boundaries rather than adding execution-time drift.
  sleep "$((60 - $(date +%s) % 60))"
done
