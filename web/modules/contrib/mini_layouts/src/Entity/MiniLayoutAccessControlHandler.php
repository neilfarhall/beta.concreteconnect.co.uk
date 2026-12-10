<?php

namespace Drupal\mini_layouts\Entity;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Defines the access control handler for the mini layout entity type.
 *
 * Layout Builder checks access to inline (non-reusable) content blocks
 * against the entity that holds the layout, which for a mini layout is the
 * mini layout config entity itself. The "access content" permission grants
 * the "view" operation so those blocks render for users who cannot
 * administer mini layouts. All other operations require the admin permission.
 *
 * @see \Drupal\block_content\BlockContentAccessControlHandler::checkAccess()
 */
class MiniLayoutAccessControlHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResultInterface {
    if ($operation === 'view') {
      return AccessResult::allowedIfHasPermission($account, 'access content')
        ->orIf(parent::checkAccess($entity, $operation, $account));
    }
    return parent::checkAccess($entity, $operation, $account);
  }

}
