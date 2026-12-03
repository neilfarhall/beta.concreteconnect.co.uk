<?php

namespace Drupal\cc_registration\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;

/**
 * Explains the next step without exposing registration details in the URL.
 */
final class RegistrationController extends ControllerBase {

  public function checkEmail(): array {
    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['registration-check-email']],
      'intro' => ['#markup' => '<p>' . $this->t('Your free Concrete Connect account has been created. We have sent you an email with a secure link to set your password.') . '</p>'],
      'steps' => [
        '#theme' => 'item_list',
        '#list_type' => 'ol',
        '#items' => [
          $this->t('Open the welcome email from Concrete Connect. Check your junk or spam folder if you cannot see it.'),
          $this->t('Follow the link and select “Set your password”.'),
          $this->t('Choose and save your password. If you registered from an article, we will take you back to it.'),
        ],
      ],
      'help' => ['#markup' => '<p>' . $this->t('Still waiting? Allow a few minutes and check that you entered the correct email address. You do not need to create another account.') . '</p>'],
      'reset' => [
        '#type' => 'link',
        '#title' => $this->t('Request a new password link'),
        '#url' => Url::fromRoute('user.pass'),
      ],
      '#cache' => ['max-age' => 0],
    ];
  }

}
