<?php

namespace Drupal\prelinker\Controller;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Config\Entity\DraggableListBuilder;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Render\Markup;

/**
 * Provides a listing of preload files.
 */
class PreloadListBuilder extends DraggableListBuilder {
  /**
   * {@inheritdoc}
   */
  protected $weightKey = 'weight';

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'preload_list';
  }

  /**
   * {@inheritdoc}
   */
  public function buildHeader() {
    $header['label'] = $this->t('Name');
    $header['file'] = $this->t('File');
    $header['as'] = $this->t('As');
    $header['visibility'] = $this->t('Visibility');

    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   *
   * ! Having to use ['#markup'] may change in a future version.
   *
   * @see https://www.drupal.org/node/2514970
   */
  public function buildRow(EntityInterface $entity) {
    $row['label'] = $entity->get('label');
    $row['file']['#markup'] = $entity->get('file');
    $row['as']['#markup'] = $entity->get('as');
    $visibility = $entity->get('visibility');
    if (empty($visibility)) {
      $row['visibility']['#markup'] = $this->t('All pages');
    }
    else {
      $items = $this->buildVisibilitySummary($visibility);
      $row['visibility']['#markup'] = Markup::create(implode('<br>', array_map('strval', $items)));
    }

    return $row + parent::buildRow($entity);
  }

  /**
   * Builds a human-readable summary of visibility conditions.
   */
  private function buildVisibilitySummary(array $visibility): array {
    $summaries = [];
    foreach ($visibility as $condition_id => $config) {
      $negate = !empty($config['negate']);
      switch ($condition_id) {
        case 'language':
          $v = implode(', ', array_keys($config['langcodes'] ?? []));
          $summaries[] = $negate ? $this->t('Language (except): @v', ['@v' => $v]) : $this->t('Language: @v', ['@v' => $v]);
          break;

        case 'node_type':
          $v = implode(', ', array_keys($config['bundles'] ?? []));
          $summaries[] = $negate ? $this->t('Content type (except): @v', ['@v' => $v]) : $this->t('Content type: @v', ['@v' => $v]);
          break;

        case 'request_path':
          $pages = array_values(array_filter(array_map('trim', explode("\n", $config['pages'] ?? ''))));
          $v = implode(', ', array_slice($pages, 0, 2));
          if (count($pages) > 2) {
            $v .= '…';
          }
          $summaries[] = $negate ? $this->t('Path (except): @v', ['@v' => $v]) : $this->t('Path: @v', ['@v' => $v]);
          break;

        case 'current_theme':
          $summaries[] = $this->t('Theme: @v', ['@v' => $config['theme'] ?? '']);
          break;

        default:
          $label = ucfirst(str_replace('_', ' ', $condition_id));
          $summaries[] = $negate ? $this->t('@label (negated)', ['@label' => $label]) : $label;
      }
    }
    return $summaries;
  }

  /**
   * {@inheritdoc}
   */
  public function getDefaultOperations(EntityInterface $entity) {
    $operations = parent::getDefaultOperations($entity);
    $operations['edit']['attributes'] = [
      'class' => ['use-ajax'],
      'data-accepts' => 'application/vnd.drupal-modal',
      'data-dialog-type' => ['dialog'],
      'data-dialog-options' => [Json::encode(['width' => 700])],
    ];
    $operations['delete']['attributes'] = [
      'class' => ['use-ajax'],
      'data-accepts' => 'application/vnd.drupal-modal',
      'data-dialog-type' => ['dialog'],
      'data-dialog-options' => [Json::encode(['width' => 700])],
    ];

    return $operations;
  }

}
