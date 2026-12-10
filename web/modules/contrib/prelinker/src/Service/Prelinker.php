<?php

namespace Drupal\prelinker\Service;

use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Path\CurrentPathStack;
use Drupal\Core\Path\PathMatcherInterface;
use Drupal\path_alias\AliasManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Service for path and page matching utilities.
 */
class Prelinker {

  /**
   * The current path service.
   *
   * @var \Drupal\Core\Path\CurrentPathStack
   */
  protected $currentPath;

  /**
   * The request stack service.
   *
   * @var \Symfony\Component\HttpFoundation\RequestStack
   */
  protected $requestStack;

  /**
   * The path matcher service.
   *
   * @var \Drupal\Core\Path\PathMatcherInterface
   */
  protected $pathMatcher;

  /**
   * The path alias manager service.
   *
   * @var \Drupal\path_alias\AliasManagerInterface
   */
  protected $aliasManager;

  /**
   * The language manager service.
   *
   * @var \Drupal\Core\Language\LanguageManagerInterface
   */
  protected $languageManager;

  /**
   * Constructs a Prelinker object.
   *
   * @param \Drupal\Core\Path\CurrentPathStack $currentPath
   *   The current path service.
   * @param \Symfony\Component\HttpFoundation\RequestStack $requestStack
   *   The request stack service.
   * @param \Drupal\Core\Path\PathMatcherInterface $pathMatcher
   *   The path matcher service.
   * @param \Drupal\path_alias\AliasManagerInterface $aliasManager
   *   The path alias manager service.
   * @param \Drupal\Core\Language\LanguageManagerInterface $languageManager
   *   The language manager service.
   */
  public function __construct(
    CurrentPathStack $currentPath,
    RequestStack $requestStack,
    PathMatcherInterface $pathMatcher,
    AliasManagerInterface $aliasManager,
    LanguageManagerInterface $languageManager,
  ) {
    $this->currentPath = $currentPath;
    $this->requestStack = $requestStack;
    $this->pathMatcher = $pathMatcher;
    $this->aliasManager = $aliasManager;
    $this->languageManager = $languageManager;
  }

  /**
   * Gets current node path.
   *
   * @return string
   *   The current path.
   */
  public function getNodeId() {
    return $this->currentPath->getPath();
  }

  /**
   * Gets the current page alias path.
   *
   * @return string
   *   The current alias path.
   */
  public function getPath() {
    $nodeId = $this->getNodeId();
    $parameter = $this->requestStack->getCurrentRequest()->query->get('q') ?? '';

    $path = explode('/', trim($parameter, '/'));
    if ($path[0] == "" && $this->pathMatcher->isFrontPage() != TRUE) {
      $path = explode('/', trim($this->aliasManager->getAliasByPath($nodeId), '/'));
    }

    $language = $this->languageManager->getCurrentLanguage()->getId();

    // Unset language id if present in path.
    if ($path[0] == $language) {
      unset($path[0]);
    }

    // Join paths.
    return "/" . implode("/", $path);
  }

  /**
   * Checks if this entity belongs on the current page.
   *
   * @param string $pages
   *   Newline-separated list of path patterns to match.
   *
   * @return bool
   *   TRUE if the current page matches, FALSE otherwise.
   */
  public function checkPage($pages) {
    $nodeId = $this->getNodeId();
    $path = $this->getPath();

    $pages = explode("\n", $pages);
    $pages = array_map(function ($p) {
      return trim($p);
    }, $pages);

    if (count($pages) > 0 && $pages[0] != '') {
      foreach ($pages as $p) {
        if ($this->pathMatcher->matchPath($nodeId, $p) || $this->pathMatcher->matchPath($path, $p)) {
          return TRUE;
        }
      }

      return FALSE;
    }

    return TRUE;
  }

}
