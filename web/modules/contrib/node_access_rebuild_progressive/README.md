# Node Access Rebuild Progressive

## INTRODUCTION

The Node Access Rebuild Progressive module provides a robust, scalable solution for rebuilding node access grants on sites with large numbers of nodes. Unlike Drupal's default node access rebuild process, which can cause timeouts and memory exhaustion on large sites, this module processes nodes progressively in configurable chunks.

This module is particularly useful for:
- Sites with hundreds of thousands or millions of nodes
- Sites using complex node access modules (Workbench Access, Group, Domain Access, etc.)
- Production environments where long-running processes need to be interruptible and resumable
- Sites where node access rebuilds need to be automated via cron

Key features:
- Progressive processing in configurable chunks to avoid memory/timeout issues
- Optional automated rebuilding via Drupal cron
- Drush command with resume capability for interrupted rebuilds
- Content type filtering to rebuild only specific bundles
- Comprehensive logging of progress
- Locking mechanism to prevent concurrent execution
- Proper cache invalidation during rebuild

## REQUIREMENTS

This module requires:
- Drupal 10.0 or higher
- Drush 10 or higher (for command-line rebuilding)

## INSTALLATION

Install as you would normally install a contributed Drupal module. Visit
https://www.drupal.org/node/1897420 for further information.

## CONFIGURATION

1. Navigate to Administration > Configuration > Content authoring >
   Node Access Rebuild Progressive settings

2. Configure the following settings:
   - **Enable cron processing**: Whether to automatically process node access
     rebuilds during cron runs
   - **Chunk size**: Number of nodes to process per batch (default: 200)
     - Larger values = faster processing but more memory usage
     - Smaller values = slower processing but safer for memory-constrained environments

## USAGE

### Triggering a Rebuild

When a node access rebuild is needed (e.g., after changing access rules), the module provides several options:

**Option 1: Drush Command (Recommended)**

Rebuild all nodes:
```bash
drush node-access-rebuild-progressive
```

Rebuild specific content types only:
```bash
drush node-access-rebuild-progressive --bundle=article
drush node-access-rebuild-progressive --bundle=article,page,event
```

Resume an interrupted rebuild:
```bash
drush node-access-rebuild-progressive --resume
```

Force a rebuild even if Drupal doesn't think one is needed:
```bash
drush node-access-rebuild-progressive --force
```

**Option 2: Automated via Cron**

If "Enable cron processing" is enabled in configuration, the module will:
1. Automatically detect when a node access rebuild is needed
2. Process a chunk of nodes on each cron run
3. Continue processing until all nodes are rebuilt

**Option 3: Default Drupal Form (Disabled)**

The standard Drupal node access rebuild form at
`/admin/reports/status/rebuild` is disabled by this module to prevent
timeout issues. The form will display instructions to use Drush instead.

### Monitoring Progress

Progress is logged to the Drupal watchdog log with the
`node_access_rebuild_progressive` channel. You can monitor progress via:

```bash
drush watchdog:show --type=node_access_rebuild_progressive
```

Or view Recent log messages at `/admin/reports/dblog`.

### Bundle-Specific Rebuilds

When rebuilding specific content types, be aware:

- The global "node access needs rebuild" flag will NOT be cleared after
  bundle-specific rebuilds
- This is intentional - you need to rebuild all necessary bundles before
  considering the rebuild complete
- If resuming a bundle-specific rebuild, the same bundles will automatically
  be used

### Concurrent Execution Prevention

The module uses Drupal's Lock API to prevent concurrent execution:
- If cron attempts to run while Drush is rebuilding, the cron run is skipped
- If Drush is executed while cron is rebuilding, Drush will exit with an error
- Locks automatically expire after 15 minutes (cron) or 1 hour (Drush)

## TROUBLESHOOTING

### Rebuild appears stuck

Check if a lock exists:
```bash
drush sqlq "SELECT * FROM semaphore WHERE name='node_access_rebuild_progressive_process'"
```

If a lock is stuck (process crashed), manually release it:
```bash
drush sqlq "DELETE FROM semaphore WHERE name='node_access_rebuild_progressive_process'"
```

Then resume the rebuild:
```bash
drush node-access-rebuild-progressive --resume
```

### Memory errors during processing

Reduce the chunk size in the module configuration. Start with 100 and adjust
as needed based on available memory.

### Duplicate key errors

This should not occur with the locking mechanism in place. If it does:
1. Ensure you're not running multiple Drush commands simultaneously
2. Check that cron and Drush aren't conflicting (the lock should prevent this)
3. Verify only one application server is running cron in multi-server setups

## TECHNICAL DETAILS

### Processing Algorithm

The module processes nodes in reverse order (highest node ID to lowest):
1. Query for the highest node ID
2. Process nodes in descending order in chunks
3. Track current position in Drupal state
4. New nodes created during rebuild are automatically processed on save

### Cache Handling

The module properly invalidates caches during rebuild:
- Entity storage cache is reset for each chunk via `resetCache($nids)`
- Cache tags are invalidated for processed nodes and list caches
- This ensures rendered output reflects updated access grants

### State Variables

The module uses the following Drupal state variables:
- `node_access_rebuild_progressive.current`: Current node ID position
- `node_access_rebuild_progressive.processed`: Count of nodes processed
- `node_access_rebuild_progressive.bundles`: Active content type filter (if any)

## MAINTAINERS

Current maintainers:
- Shelane French - [shelane](https://www.drupal.org/u/shelane)
- Dionisio Fernandez [dioni](https://www.drupal.org/u/dioni)
- Pascal Morin - [bellesmanieres](https://www.drupal.org/u/bellesmanieres)
