<?php

namespace Drupal\cc_performance\Controller;

use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\HtmlCommand;
use Drupal\Core\Controller\ControllerBase;
use Drupal\poll\PollInterface;

/**
 * Returns the original Poll form/results for the current visitor only.
 */
class PollWidgetController extends ControllerBase {

  /**
   * Builds the widget through Poll's normal permission and voting logic.
   */
  public function view(PollInterface $poll): AjaxResponse {
    $build = $this->entityTypeManager()->getViewBuilder('poll')->view($poll, 'block');
    $response = new AjaxResponse();
    $response->addCommand(new HtmlCommand('[data-cc-poll="' . (int) $poll->id() . '"]', $build));
    $response->setPrivate();
    $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
    return $response;
  }

}
