<?php

namespace Drupal\cc_performance\EventSubscriber;

use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\Site\Settings;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Lets Drupal's tagged page cache handle HTML freshness after editorial changes.
 */
final class HtmlFreshnessSubscriber implements EventSubscriberInterface {

  public function __construct(private ?AccountProxyInterface $currentUser = NULL) {}

  public function onRespond(ResponseEvent $event): void {
    if (!$event->isMainRequest()) {
      return;
    }
    $request = $event->getRequest();
    $response = $event->getResponse();
    $public_html = $response->getStatusCode() === 200
      && str_contains($response->headers->get('Content-Type', ''), 'text/html')
      && $response->headers->hasCacheControlDirective('public')
      && !$response->headers->hasCacheControlDirective('private')
      && !$response->headers->hasCacheControlDirective('no-store');
    if ($public_html) {
      // Internal Page Cache still stores this response with its cache tags.
      // Browser/proxy revalidation makes published edits visible on the next GET.
      $response->setMaxAge(0);
      $response->headers->addCacheControlDirective('must-revalidate');
    }

    $settings = Settings::get('cc_performance_cloudflare', []);
    if (empty($settings['enabled'])) {
      return;
    }
    $response->headers->set('Cloudflare-CDN-Cache-Control', 'private, no-store');
    $route = (string) $request->attributes->get('_route', '');
    $route_object = $request->attributes->get('_route_object');
    $content_route = in_array($route, ['entity.node.canonical', 'entity.taxonomy_term.canonical'], TRUE)
      || str_starts_with($route, 'view.');
    $session_cookie = FALSE;
    foreach (array_keys($request->cookies->all()) as $name) {
      if (preg_match('/SESS|NO_CACHE/i', $name)) {
        $session_cookie = TRUE;
        break;
      }
    }
    if ($public_html && $content_route
      && !$route_object?->getOption('_admin_route')
      && $request->getHost() === ($settings['host'] ?? 'www.concreteconnect.co.uk')
      && in_array($request->getMethod(), ['GET', 'HEAD'], TRUE)
      && $request->getQueryString() === NULL
      && trim((string) $request->headers->get('Authorization', '')) === ''
      && !$response->headers->getCookies()
      && !$session_cookie
      && ($this->currentUser ?? \Drupal::currentUser())->isAnonymous()) {
      $ttl = max(1, min(300, (int) ($settings['edge_ttl'] ?? 300)));
      $response->headers->set('Cloudflare-CDN-Cache-Control', 'public, max-age=' . $ttl);
      $response->headers->set('Cache-Tag', $settings['tag'] ?? 'cc_public_html');
    }
  }

  public static function getSubscribedEvents(): array {
    // Run after Drupal's normal cache/security policy, without overriding it.
    return [KernelEvents::RESPONSE => ['onRespond', -10]];
  }

}
