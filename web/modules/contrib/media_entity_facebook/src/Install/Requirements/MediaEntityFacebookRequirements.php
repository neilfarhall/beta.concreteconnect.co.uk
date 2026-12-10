<?php

namespace Drupal\media_entity_facebook\Install\Requirements;

use Drupal\Core\Extension\InstallRequirementsInterface;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Install time requirements for the Media Entity Facebook module.
 */
class MediaEntityFacebookRequirements implements InstallRequirementsInterface {

  /**
   * {@inheritdoc}
   */
  public static function getRequirements(): array {
    $requirements = [];

    $destination = 'public://media-icons/generic';
    \Drupal::service('file_system')->prepareDirectory($destination, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS);
    $is_directory = is_dir($destination);
    if ($is_directory && is_writable($destination)) {
      return $requirements;
    }

    if (!$is_directory) {
      $error = new TranslatableMarkup('The directory %directory does not exist.', ['%directory' => $destination]);
    }
    else {
      $error = new TranslatableMarkup('The directory %directory is not writable.', ['%directory' => $destination]);
    }
    $description = new TranslatableMarkup('An automated attempt to create this directory failed, possibly due to a permissions problem. To proceed with the installation, either create the directory and modify its permissions manually or ensure that the installer has the permissions to create it automatically. For more information, see INSTALL.txt or the <a href=":handbook_url">online handbook</a>.', [':handbook_url' => 'https://www.drupal.org/server-permissions']);

    $requirements['media_entity_facebook'] = [
      'title' => new TranslatableMarkup('Media Entity Facebook'),
      'description' => $error . ' ' . $description,
      'severity' => RequirementSeverity::Error,
    ];
    return $requirements;
  }

}
