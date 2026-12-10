<?php

namespace Drupal\node_access_rebuild_progressive\Commands;

use Consolidation\AnnotatedCommand\CommandResult;
use Consolidation\SiteAlias\SiteAliasManagerAwareInterface;
use Consolidation\SiteAlias\SiteAliasManagerAwareTrait;
use Drush\Commands\DrushCommands;

/**
 * A Drush command file.
 */
class NodeAccessRebuildProgressiveCommands extends DrushCommands implements SiteAliasManagerAwareInterface {

  use SiteAliasManagerAwareTrait;

  /**
   * Fully rebuild node access.
   *
   * @command node-access-rebuild-progressive:rebuild
   * @aliases node-access-rebuild-progressive
   * @option force Rebuild access even if not needed.
   * @option resume Resume from the last processed position instead of starting fresh.
   * @option bundle Comma-separated list of content types to rebuild (e.g., 'article,page'). If not specified, all content types will be rebuilt.
   */
  public function accessRebuildProgressive(array $options = ['force' => FALSE, 'resume' => FALSE, 'bundle' => NULL]): CommandResult {
    $bundles = [];
    if (!empty($options['bundle'])) {
      $bundles = array_map('trim', explode(',', $options['bundle']));
    }

    if ($options['force'] || $options['resume'] || node_access_needs_rebuild()) {
      return _drush_node_access_rebuild_progressive_rebuild($this->siteAliasManager(), $options['resume'], $bundles);
    }

    // Nothing to rebuild.
    return CommandResult::exitCode(0);
  }

}
