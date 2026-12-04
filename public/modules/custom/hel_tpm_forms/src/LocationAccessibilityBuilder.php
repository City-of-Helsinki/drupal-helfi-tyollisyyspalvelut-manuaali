<?php

declare(strict_types=1);

namespace Drupal\hel_tpm_forms;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\node\NodeInterface;

/**
 * Builds the service location accessibility information display.
 *
 * Shown under the location field on the service edit form, both when the form
 * is rendered and when another location is selected (fetched from
 * \Drupal\hel_tpm_forms\Controller\LocationAccessibilityController).
 */
final class LocationAccessibilityBuilder {

  /**
   * The view mode used to render the location.
   */
  public const VIEW_MODE = 'location_accessibility';

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Builds the accessibility information of a service location.
   *
   * @param \Drupal\node\NodeInterface $location
   *   The service location node.
   *
   * @return array
   *   Render array, empty when the current user can't view the location.
   */
  public function build(NodeInterface $location): array {
    $build = [];

    $access = $location->access('view', NULL, TRUE);
    if ($access->isAllowed()) {
      $build = $this->entityTypeManager
        ->getViewBuilder('node')
        ->view($location, self::VIEW_MODE);
    }

    CacheableMetadata::createFromObject($access)->applyTo($build);
    return $build;
  }

}
