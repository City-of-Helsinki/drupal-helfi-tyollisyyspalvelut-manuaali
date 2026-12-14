<?php

declare(strict_types=1);

namespace Drupal\hel_tpm_search\Plugin\search_api\processor;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\group\Entity\GroupInterface;
use Drupal\group\Entity\Storage\GroupRelationshipStorageInterface;
use Drupal\search_api\Attribute\SearchApiProcessor;
use Drupal\search_api\Datasource\DatasourceInterface;
use Drupal\search_api\Item\ItemInterface;
use Drupal\search_api\Plugin\search_api\datasource\ContentEntity;
use Drupal\search_api\Processor\ProcessorPluginBase;
use Drupal\search_api\Processor\ProcessorProperty;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Adds the group priority boost of services to the search index.
 */
#[SearchApiProcessor(
  id: 'service_processor',
  label: new TranslatableMarkup('Service processor'),
  description: new TranslatableMarkup('Adds some service-related processing.'),
  stages: [
    'add_properties' => 0,
  ],
  locked: TRUE,
  hidden: TRUE,
)]
class ServiceProcessor extends ProcessorPluginBase {

  /**
   * The entity type manager.
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $processor = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $processor->entityTypeManager = $container->get('entity_type.manager');
    return $processor;
  }

  /**
   * {@inheritdoc}
   */
  public function getPropertyDefinitions(?DatasourceInterface $datasource = NULL): array {
    $properties = [];

    /** @var \Drupal\search_api\Plugin\search_api\datasource\ContentEntity $datasource */
    if ($datasource instanceof ContentEntity && $datasource->getEntityTypeId() === 'node') {
      $definition = [
        'label' => $this->t('HEL TPM group priority boost'),
        'description' => $this->t('Is the node boosted by the group'),
        'type' => 'boolean',
        'processor_id' => $this->getPluginId(),
      ];
      $properties['hel_tpm_priority_boost'] = new ProcessorProperty($definition);
    }

    return $properties;
  }

  /**
   * {@inheritdoc}
   */
  public function addFieldValues(ItemInterface $item): void {
    $priority_item = FALSE;

    $entity = $item->getOriginalObject()->getValue();

    $storage = $this->entityTypeManager->getStorage('group_content');
    assert($storage instanceof GroupRelationshipStorageInterface);
    foreach ($storage->loadByEntity($entity) as $relationship) {
      $group = $relationship->getGroup();
      if ($group instanceof GroupInterface
        && $group->hasField('field_group_prioritise_in_search')
        && $group->get('field_group_prioritise_in_search')->value) {
        $priority_item = TRUE;
        break;
      }
    }

    $fields = $item->getFields(FALSE);
    $fields = $this->getFieldsHelper()
      ->filterForPropertyPath($fields, 'entity:node', 'hel_tpm_priority_boost');
    foreach ($fields as $field) {
      $field->addValue($priority_item);
    }
  }

}
