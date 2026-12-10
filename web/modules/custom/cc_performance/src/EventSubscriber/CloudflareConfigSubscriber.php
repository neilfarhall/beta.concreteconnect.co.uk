<?php

namespace Drupal\cc_performance\EventSubscriber;

use Drupal\cc_performance\CloudflarePurger;
use Drupal\Core\Config\ConfigEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Refreshes public HTML when configuration affecting its output changes.
 */
final class CloudflareConfigSubscriber implements EventSubscriberInterface {

  public function __construct(private CloudflarePurger $purger) {}

  public function onChange(): void {
    $this->purger->schedule();
  }

  public static function getSubscribedEvents(): array {
    return [ConfigEvents::SAVE => ['onChange', -100], ConfigEvents::DELETE => ['onChange', -100]];
  }

}
