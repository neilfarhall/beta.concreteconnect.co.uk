<?php

namespace Drupal\prelinker\Render;

use Drupal\Component\Plugin\Exception\ContextException;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\CacheableResponseInterface;
use Drupal\Core\Condition\ConditionAccessResolverTrait;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\Context\ContextHandlerInterface;
use Drupal\Core\Plugin\Context\ContextRepositoryInterface;
use Drupal\Core\Plugin\ContextAwarePluginInterface;
use Drupal\Core\Render\AttachmentsInterface;
use Drupal\Core\Render\AttachmentsResponseProcessorInterface;
use Drupal\Core\Routing\AdminContext;

/**
 * Adds Server Push link headers.
 */
class HeaderProcessor implements AttachmentsResponseProcessorInterface {
  use ConditionAccessResolverTrait;

  /**
   * The inner attachments processor being decorated.
   *
   * @var \Drupal\Core\Render\AttachmentsResponseProcessorInterface
   */
  protected $attachmentsProcessor;

  /**
   * The context repository service.
   *
   * @var \Drupal\Core\Plugin\Context\ContextRepositoryInterface
   */
  protected $contextRepository;

  /**
   * The context handler service.
   *
   * @var \Drupal\Core\Plugin\Context\ContextHandlerInterface
   */
  protected $contextHandler;

  /**
   * The config factory service.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected $configFactory;

  /**
   * The entity type manager service.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The router admin context service.
   *
   * @var \Drupal\Core\Routing\AdminContext
   */
  protected $adminContext;

  /**
   * Constructs a HeaderProcessor object.
   *
   * @param \Drupal\Core\Render\AttachmentsResponseProcessorInterface $attachmentsProcessor
   *   The decorated attachments processor.
   * @param \Drupal\Core\Plugin\Context\ContextRepositoryInterface $contextRepository
   *   The context repository service.
   * @param \Drupal\Core\Plugin\Context\ContextHandlerInterface $contextHandler
   *   The context handler service.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager service.
   * @param \Drupal\Core\Routing\AdminContext $adminContext
   *   The router admin context service.
   */
  public function __construct(
    AttachmentsResponseProcessorInterface $attachmentsProcessor,
    ContextRepositoryInterface $contextRepository,
    ContextHandlerInterface $contextHandler,
    ConfigFactoryInterface $configFactory,
    EntityTypeManagerInterface $entityTypeManager,
    AdminContext $adminContext,
  ) {
    $this->attachmentsProcessor = $attachmentsProcessor;
    $this->contextRepository = $contextRepository;
    $this->contextHandler = $contextHandler;
    $this->configFactory = $configFactory;
    $this->entityTypeManager = $entityTypeManager;
    $this->adminContext = $adminContext;
  }

  /**
   * {@inheritdoc}
   */
  public function processAttachments(AttachmentsInterface $response) {
    $response = $this->attachmentsProcessor->processAttachments($response);

    // Don't add to admin pages.
    if ($this->adminContext->isAdminRoute()) {
      return $response;
    }

    $config = $this->configFactory->getEditable('prelinker.settings');
    $cache = new CacheableMetadata();
    $cache->addCacheableDependency($config);

    $links = [];

    // Preconnects.
    if ($config->get('preconnect_push') && !$config->get('preconnect_head')) {
      $storage = $this->entityTypeManager->getStorage('preconnect');
      $query = $storage->getQuery()
        ->sort('weight', 'ASC')
        ->accessCheck(FALSE)
        ->execute();

      $preconnects = $storage->loadMultiple($query);

      foreach ($preconnects as $preconnect) {
        if ($this->checkVisibility($preconnect, $cache)) {
          $links[] = '<//' . $preconnect->get('domain') . '>; rel="preconnect"';
        }
      }
    }

    // Preloads.
    if ($config->get('preload_push') && !$config->get('preload_head')) {
      $storage = $this->entityTypeManager->getStorage('preload');
      $query = $storage->getQuery()
        ->sort('weight', 'ASC')
        ->accessCheck(FALSE)
        ->execute();

      $preloads = $storage->loadMultiple($query);

      foreach ($preloads as $preload) {
        if ($this->checkVisibility($preload, $cache)) {
          $crossorigin = $preload->get('as') == 'font'
            ? '; crossorigin=crossorigin'
            : '';
          $fetchpriority = $preload->get('fetchpriority')
            ? '; fetchpriority=' . $preload->get('fetchpriority')
            : '';
          $links[] = '<' . $preload->get('file') . '>; rel="preload"; as="'
            . $preload->get('as') . '"' . $crossorigin . $fetchpriority;
        }
      }
    }

    // Assign config entries to variables to avoid repeated ->get() calls.
    $headImage = $config->get('preload_head_image');
    $pushImage = $config->get('preload_push_image');
    $pushCSS = $config->get('preload_push_css');
    $pushPreload = $config->get('preload_push_preload');
    $pushPreconnect = $config->get('preload_push_preconnect');

    if ($headImage || $pushImage || $pushCSS || $pushPreload || $pushPreconnect) {
      $html = $response->getContent();
      $content = new \DOMDocument();
      $content->loadHTML($html, LIBXML_NOWARNING | LIBXML_NOERROR);
      $xpath = new \DOMXPath($content);

      // Go through the content and look for data-preload-image="".
      if ($headImage || $pushImage) {
        $imagePush = [];
        $imageLinks = [];
        foreach ($xpath->query('///@data-preload-image') as $element) {
          $imagePush[] = '<' . $element->value . '>; rel="preload"; as="image"';
          $imageLinks[] = '<link rel="preload" href="'
            . $element->value . '" as="image">';
        }
        if ($pushImage && $imagePush) {
          $links = array_merge($links, $imagePush);
        }
        if ($headImage && $imageLinks) {
          $html = str_replace(
            '<head>',
            '<head>' . "\r\n" . implode("\r\n", $imageLinks),
            $html
          );
          $response->setContent($html);
        }
      }

      if ($pushCSS || $pushPreload || $pushPreconnect) {
        foreach ($content->getElementsByTagName('link') as $element) {
          $rel = $element->attributes->getNamedItem('rel')->value;
          $href = $element->attributes->getNamedItem('href')->value;
          // Add existing preload <link rel="preload"> to the response header.
          if ($pushPreload && $rel == 'preload') {
            $as = $element->attributes->getNamedItem('as')->value;
            $crossorigin = $element->attributes->getNamedItem('crossorigin')
              ? '; crossorigin=crossorigin'
              : '';
            $links[] = '<' . $href . '>; rel="preload"; as="'
              . $as . '"' . $crossorigin;
          }
          // Add existing preconnect <link rel="preconnect"> to the header.
          if ($pushPreconnect && $rel == 'preconnect') {
            $links[] = '<' . $href . '>; rel="preconnect"';
          }
          // Add existing stylesheets <link rel="stylesheet"> to the header.
          if ($pushCSS && $rel == 'stylesheet') {
            $links[] = '<' . $href . '>; rel="preload"; as="style"';
          }
        }
      }

      // Go through and add CSS files from @import.
      if ($pushCSS) {
        foreach ($xpath->query('//*[@media="all" or @media="screen"]') as $element) {
          $matches = [];
          preg_match_all(
            '/@import url\(["\']\/(.*)["\']\)/',
            $element->textContent,
            $matches
          );
          if (isset($matches[1])) {
            foreach ($matches[1] as $url) {
              $links[] = '</' . $url . '>; rel="preload"; as="style"';
            }
          }
        }
      }
    }

    // New links to add to the headers?
    if ($links) {
      $current = $response->headers->get('Link', NULL, FALSE);
      $merged = array_unique(array_merge($current, $links));
      $response->headers->set('Link', $merged, TRUE);
    }

    if ($response instanceof CacheableResponseInterface) {
      $response->addCacheableDependency($cache);
    }

    return $response;
  }

  /**
   * Checks whether an entity's visibility conditions are met.
   *
   * @param object $entity
   *   The config entity with visibility conditions.
   * @param \Drupal\Core\Cache\CacheableMetadata $cache
   *   Collects cacheability from the entity and its conditions.
   *
   * @return bool
   *   TRUE if conditions pass or none are configured, FALSE otherwise.
   */
  private function checkVisibility($entity, CacheableMetadata $cache): bool {
    $cache->addCacheableDependency($entity);
    $conditions = $entity->getVisibilityConditions();
    if (!$conditions->count()) {
      return TRUE;
    }
    foreach ($conditions as $condition) {
      $cache->addCacheableDependency($condition);
      if ($condition instanceof ContextAwarePluginInterface) {
        $context_mapping = $condition->getContextMapping();
        if (empty($context_mapping)) {
          $available = $this->contextRepository->getAvailableContexts();
          foreach ($condition->getContextDefinitions() as $ctx_id => $ctx_definition) {
            $matching = $this->contextHandler->getMatchingContexts($available, $ctx_definition);
            if ($matching) {
              $context_mapping[$ctx_id] = array_key_first($matching);
            }
          }
        }
        if (!empty($context_mapping)) {
          try {
            $contexts = $this->contextRepository->getRuntimeContexts(array_values($context_mapping));
            $this->contextHandler->applyContextMapping($condition, $contexts, $context_mapping);
          }
          catch (ContextException $e) {
            return FALSE;
          }
        }
      }
    }
    return $this->resolveConditions($conditions, 'and');
  }

}
