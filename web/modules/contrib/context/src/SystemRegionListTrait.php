<?php

namespace Drupal\context;

use Drupal\Component\Utility\DeprecationHelper;
use Drupal\block\BlockRepositoryInterface;

/**
 * Provides a shared wrapper around the list of a theme's regions.
 */
trait SystemRegionListTrait {

  /**
   * Gets the regions of a theme.
   *
   * @param string $theme
   *   The theme to get a list of regions for.
   * @param string $show
   *   What type of regions that should be returned, defaults to all regions.
   *
   * @return array
   *   An array of available regions from a specified theme.
   *
   * @todo Remove the system_region_list() fallback and the
   *   BlockRepositoryInterface constants when support for <11.4 is dropped.
   */
  // @phpstan-ignore-next-line classConstant.deprecated
  protected function getSystemRegionList($theme, $show = BlockRepositoryInterface::REGIONS_ALL) {
    return DeprecationHelper::backwardsCompatibleCall(
      \Drupal::VERSION,
      '11.4.0',
      static function () use ($theme, $show): array {
        /** @var \Drupal\Core\Extension\ThemeHandlerInterface $theme_handler */
        $theme_handler = \Drupal::service('theme_handler');
        if (!$theme_handler->themeExists($theme)) {
          return [];
        }
        $extension = $theme_handler->getTheme($theme);
        // @phpstan-ignore-next-line classConstant.deprecated
        return $show === BlockRepositoryInterface::REGIONS_VISIBLE
          ? $extension->listVisibleRegions()
          : $extension->listAllRegions();
      },
      // @phpstan-ignore-next-line function.deprecated
      static fn () => system_region_list($theme, $show),
    );
  }

}
