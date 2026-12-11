<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_search\Kernel;

use Drupal\Tests\group\Kernel\GroupKernelTestBase;
use Drupal\Tests\node\Traits\NodeCreationTrait;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\group\Entity\GroupInterface;
use Drupal\group\Entity\GroupTypeInterface;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\search_api\Entity\Index;
use Drupal\search_api\IndexInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the group priority boost added by the service search API processor.
 *
 * @see \Drupal\hel_tpm_search\Plugin\search_api\processor\ServiceProcessor
 */
#[Group('hel_tpm_search')]
#[RunTestsInSeparateProcesses]
final class ServiceProcessorTest extends GroupKernelTestBase {

  use NodeCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'field',
    'text',
    'filter',
    'node',
    'gnode',
    'search_api',
    'hel_tpm_search',
  ];

  /**
   * The group type the services are added to.
   */
  private GroupTypeInterface $groupType;

  /**
   * The search index, with the boost property as field "boost".
   */
  private IndexInterface $index;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['filter', 'node']);

    NodeType::create(['type' => 'service', 'name' => 'Service'])->save();

    $this->groupType = $this->createGroupType(['id' => 'organisation']);
    $this->entityTypeManager->getStorage('group_content_type')
      ->createFromPlugin($this->groupType, 'group_node:service')
      ->save();

    FieldStorageConfig::create([
      'entity_type' => 'group',
      'field_name' => 'field_group_prioritise_in_search',
      'type' => 'boolean',
    ])->save();
    FieldConfig::create([
      'entity_type' => 'group',
      'bundle' => 'organisation',
      'field_name' => 'field_group_prioritise_in_search',
    ])->save();

    $this->index = Index::create([
      'id' => 'test_index',
      'datasource_settings' => ['entity:node' => []],
    ]);
    $field = $this->container->get('search_api.fields_helper')
      ->createField($this->index, 'boost', [
        'property_path' => 'hel_tpm_priority_boost',
        'datasource_id' => 'entity:node',
        'type' => 'boolean',
      ]);
    $this->index->addField($field);
  }

  /**
   * Tests a service that does not belong to any group.
   */
  public function testServiceWithoutGroup(): void {
    $this->assertSame([FALSE], $this->getBoostValues($this->createService()));
  }

  /**
   * Tests a service in a group that is not prioritised.
   */
  public function testServiceInGroupNotPrioritised(): void {
    $service = $this->createService();
    $this->createOrganisation(FALSE)->addRelationship($service, 'group_node:service');

    $this->assertSame([FALSE], $this->getBoostValues($service));
  }

  /**
   * Tests a service in a prioritised group.
   */
  public function testServiceInPrioritisedGroup(): void {
    $service = $this->createService();
    $this->createOrganisation(TRUE)->addRelationship($service, 'group_node:service');

    $this->assertSame([TRUE], $this->getBoostValues($service));
  }

  /**
   * Tests that one prioritised group out of several boosts the service.
   */
  public function testServiceInSeveralGroups(): void {
    $service = $this->createService();
    $this->createOrganisation(FALSE)->addRelationship($service, 'group_node:service');
    $this->createOrganisation(TRUE)->addRelationship($service, 'group_node:service');
    $this->createOrganisation(FALSE)->addRelationship($service, 'group_node:service');

    $this->assertSame([TRUE], $this->getBoostValues($service));
  }

  /**
   * Tests that a prioritised group does not boost services of other groups.
   */
  public function testOtherGroupIsNotBoosted(): void {
    $this->createOrganisation(TRUE)->addRelationship($this->createService(), 'group_node:service');
    $service = $this->createService();
    $this->createOrganisation(FALSE)->addRelationship($service, 'group_node:service');

    $this->assertSame([FALSE], $this->getBoostValues($service));
  }

  /**
   * Tests that the boost property is only offered for nodes.
   */
  public function testPropertyIsOnlyDefinedForNodes(): void {
    $processor = $this->createProcessor();
    $this->assertSame([], array_keys($processor->getPropertyDefinitions()));

    $node_datasource = $this->index->getDatasource('entity:node');
    $this->assertSame(['hel_tpm_priority_boost'], array_keys($processor->getPropertyDefinitions($node_datasource)));
    $this->assertSame('boolean', $processor->getPropertyDefinitions($node_datasource)['hel_tpm_priority_boost']->getDataType());

    $user_datasource = $this->container->get('search_api.plugin_helper')
      ->createDatasourcePlugin($this->index, 'entity:user');
    $this->assertSame([], array_keys($processor->getPropertyDefinitions($user_datasource)));
  }

  /**
   * Creates a service node.
   */
  private function createService(): NodeInterface {
    return $this->createNode(['type' => 'service']);
  }

  /**
   * Creates an organisation group.
   *
   * @param bool $prioritised
   *   Whether the group's services are prioritised in search.
   */
  private function createOrganisation(bool $prioritised): GroupInterface {
    return $this->createGroup([
      'type' => 'organisation',
      'field_group_prioritise_in_search' => $prioritised,
    ]);
  }

  /**
   * Creates the service processor for the test index.
   */
  private function createProcessor(): object {
    return $this->container->get('plugin.manager.search_api.processor')
      ->createInstance('service_processor', ['#index' => $this->index]);
  }

  /**
   * Gets the boost values the processor adds to the service's search item.
   *
   * @param \Drupal\node\NodeInterface $service
   *   The service.
   *
   * @return array
   *   The values of the boost field.
   */
  private function getBoostValues(NodeInterface $service): array {
    $item = $this->container->get('search_api.fields_helper')->createItemFromObject(
      $this->index,
      $service->getTypedData(),
      'entity:node/' . $service->id() . ':en',
    );
    $this->createProcessor()->addFieldValues($item);
    return $item->getField('boost')->getValues();
  }

}
