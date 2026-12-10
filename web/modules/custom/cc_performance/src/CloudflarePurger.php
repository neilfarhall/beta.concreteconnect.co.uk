<?php

namespace Drupal\cc_performance;

use Drupal\Core\Database\Connection;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Queue\QueueInterface;
use Drupal\Core\Site\Settings;
use Drupal\Core\State\StateInterface;
use GuzzleHttp\ClientInterface;

/**
 * Clears public HTML after committed edits; failed requests remain queued.
 */
final class CloudflarePurger {

  private bool $scheduled = FALSE;

  public function __construct(
    private ClientInterface $client,
    private Connection $database,
    private QueueInterface $queue,
    private LockBackendInterface $lock,
    private StateInterface $state,
    private LoggerChannelFactoryInterface $loggerFactory,
  ) {}

  public function enabled(): bool {
    $settings = Settings::get('cc_performance_cloudflare', []);
    return !empty($settings['enabled'])
      && preg_match('/^[a-f0-9]{32}$/', $settings['zone_id'] ?? '')
      && strlen($settings['api_token'] ?? '') > 20;
  }

  /**
   * Coalesces saves in a transaction and does nothing after a rollback.
   */
  public function schedule(): void {
    if (!$this->enabled() || $this->scheduled) {
      return;
    }
    $this->scheduled = TRUE;
    $callback = function (bool $success): void {
      $this->scheduled = FALSE;
      if ($success) {
        $this->queue->createItem(['created' => time()]);
        $this->purgePending();
      }
    };
    if ($this->database->inTransaction()) {
      $this->database->transactionManager()->addPostTransactionCallback($callback);
    }
    else {
      $callback(TRUE);
    }
  }

  /**
   * Batches queued changes. New items arriving during a purge remain queued.
   */
  public function purgePending(): bool {
    if (!$this->enabled() || !$this->queue->numberOfItems()) {
      return TRUE;
    }
    if (!$this->lock->acquire('cc_performance.cloudflare_purge', 30)) {
      return FALSE;
    }
    $items = [];
    try {
      while (count($items) < 100 && ($item = $this->queue->claimItem(30))) {
        $items[] = $item;
      }
      if (!$items) {
        return TRUE;
      }
      $settings = Settings::get('cc_performance_cloudflare', []);
      $response = $this->client->request('POST', 'https://api.cloudflare.com/client/v4/zones/' . $settings['zone_id'] . '/purge_cache', [
        'headers' => ['Authorization' => 'Bearer ' . $settings['api_token']],
        'json' => ['tags' => [$settings['tag'] ?? 'cc_public_html']],
        'connect_timeout' => 3,
        'timeout' => 8,
        'http_errors' => FALSE,
      ]);
      $result = json_decode((string) $response->getBody(), TRUE);
      if ($response->getStatusCode() !== 200 || empty($result['success'])) {
        throw new \RuntimeException('Purge returned HTTP ' . $response->getStatusCode());
      }
      foreach ($items as $item) {
        $this->queue->deleteItem($item);
      }
      $this->state->set('cc_performance.cloudflare_last_success', time());
      $this->state->delete('cc_performance.cloudflare_last_failure');
      return TRUE;
    }
    catch (\Throwable $exception) {
      foreach ($items as $item) {
        $this->queue->releaseItem($item);
      }
      // Never log request headers, credentials, or a full HTTP exception.
      $this->state->set('cc_performance.cloudflare_last_failure', time());
      $this->loggerFactory->get('cc_performance')->warning('Cloudflare public HTML purge failed; the pending change will be retried by cron.');
      return FALSE;
    }
    finally {
      $this->lock->release('cc_performance.cloudflare_purge');
    }
  }

}
