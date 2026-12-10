<?php

declare(strict_types=1);

namespace Drupal\hel_tpm_search\Hook;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\group\Entity\GroupInterface;
use Drupal\search_api\Plugin\search_api\datasource\ContentEntityTrackingManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Keeps the search priority boost of services up to date.
 *
 * @see \Drupal\hel_tpm_search\Plugin\search_api\processor\ServiceProcessor
 */
final class ServicePriorityHooks {

  /**
   * The group field that prioritises the group's services in search.
   */
  private const PRIORITY_FIELD = 'field_group_prioritise_in_search';

  public function __construct(
    #[Autowire(service: 'search_api.entity_datasource.tracking_manager')]
    private readonly ContentEntityTrackingManager $trackingManager,
  ) {}

  /**
   * Implements hook_ENTITY_TYPE_update() for group entities.
   *
   * Marks the group's services for re-indexing when the group's search
   * priority changes, because the boost is indexed with each service.
   */
  #[Hook('group_update')]
  public function groupUpdate(GroupInterface $group): void {
    if (!$group->hasField(self::PRIORITY_FIELD)) {
      return;
    }
    $original = $group->getOriginal();
    if ($original instanceof GroupInterface
      && (bool) $original->get(self::PRIORITY_FIELD)->value === (bool) $group->get(self::PRIORITY_FIELD)->value) {
      return;
    }

    foreach ($group->getRelationships() as $relationship) {
      if (!str_starts_with($relationship->getPluginId(), 'group_node:')) {
        continue;
      }
      $entity = $relationship->getEntity();
      if ($entity instanceof ContentEntityInterface) {
        $this->trackingManager->trackEntityChange($entity);
      }
    }
  }

}
