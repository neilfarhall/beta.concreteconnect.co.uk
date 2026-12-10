<?php

namespace Drupal\cc_performance\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Lets Drupal's tagged page cache handle HTML freshness after editorial changes.
 */
final class HtmlFreshnessSubscriber implements EventSubscriberInterface {

  public function onRespond(ResponseEvent $event): void {
    $response = $event->getResponse();
    if ($event->isMainRequest()
      && $response->getStatusCode() === 200
      && str_contains($response->headers->get('Content-Type', ''), 'text/html')
      && $response->headers->hasCacheControlDirective('public')
      && !$response->headers->hasCacheControlDirective('private')
      && !$response->headers->hasCacheControlDirective('no-store')) {
      // Internal Page Cache still stores this response with its cache tags.
      // Browser/proxy revalidation makes published edits visible on the next GET.
      $response->setMaxAge(0);
      $response->headers->addCacheControlDirective('must-revalidate');
    }
  }

  public static function getSubscribedEvents(): array {
    // Run after Drupal's normal cache/security policy, without overriding it.
    return [KernelEvents::RESPONSE => ['onRespond', -10]];
  }

}
