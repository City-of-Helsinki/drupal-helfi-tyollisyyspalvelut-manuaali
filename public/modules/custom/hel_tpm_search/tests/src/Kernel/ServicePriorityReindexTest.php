<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_search\Kernel;

use Drupal\Tests\group\Kernel\GroupKernelTestBase;
use Drupal\Tests\node\Traits\NodeCreationTrait;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\group\Entity\GroupInterface;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\search_api\Entity\Index;
use Drupal\search_api\Entity\Server;
use Drupal\search_api\IndexInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that services are re-indexed when their search priority changes.
 *
 * Adding a service to a group or removing it from one is covered by the group
 * module, which re-saves the service. These tests guard that assumption.
 *
 * @see \Drupal\hel_tpm_search\Hook\ServicePriorityHooks
 * @see \Drupal\group\Entity\GroupRelationship::postSave()
 */
#[Group('hel_tpm_search')]
#[RunTestsInSeparateProcesses]
final class ServicePriorityReindexTest extends GroupKernelTestBase {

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
    'search_api_test',
    'hel_tpm_search',
  ];

  /**
   * The search index.
   */
  private IndexInterface $index;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('node');
    $this->installEntitySchema('search_api_task');
    $this->installSchema('node', ['node_access']);
    $this->installSchema('search_api', ['search_api_item']);
    $this->installConfig(['filter', 'node', 'search_api']);

    NodeType::create(['type' => 'service', 'name' => 'Service'])->save();

    $group_type = $this->createGroupType(['id' => 'organisation']);
    $this->entityTypeManager->getStorage('group_content_type')
      ->createFromPlugin($group_type, 'group_node:service')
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

    Server::create([
      'id' => 'test_server',
      'name' => 'Test server',
      'status' => TRUE,
      'backend' => 'search_api_test',
    ])->save();
    $this->index = Index::create([
      'id' => 'test_index',
      'name' => 'Test index',
      'status' => TRUE,
      'server' => 'test_server',
      'datasource_settings' => ['entity:node' => []],
      'tracker_settings' => ['default' => []],
      'options' => ['index_directly' => FALSE],
    ]);
    $this->index->save();
  }

  /**
   * Tests that prioritising a group re-indexes only its services.
   */
  public function testPrioritisingGroupReindexesItsServices(): void {
    $group = $this->createOrganisation(FALSE);
    $first = $this->addService($group);
    $second = $this->addService($group);
    $this->addService($this->createOrganisation(FALSE));
    $this->markAllIndexed();

    $group->set('field_group_prioritise_in_search', TRUE)->save();

    $this->assertRemainingServices([$first, $second]);
  }

  /**
   * Tests that removing the priority of a group re-indexes its services.
   */
  public function testUnprioritisingGroupReindexesItsServices(): void {
    $group = $this->createOrganisation(TRUE);
    $service = $this->addService($group);
    $this->markAllIndexed();

    $group->set('field_group_prioritise_in_search', FALSE)->save();

    $this->assertRemainingServices([$service]);
  }

  /**
   * Tests that other changes to a group do not re-index its services.
   */
  public function testOtherGroupChangesDoNotReindex(): void {
    $group = $this->createOrganisation(TRUE);
    $this->addService($group);
    $this->markAllIndexed();

    $group->set('label', 'Renamed')->save();

    $this->assertRemainingServices([]);
  }

  /**
   * Tests that a group type without the priority field is ignored.
   */
  public function testGroupWithoutPriorityField(): void {
    $this->createGroupType(['id' => 'other']);
    $group = $this->createGroup(['type' => 'other']);
    $this->markAllIndexed();

    $group->set('label', 'Renamed')->save();

    $this->assertRemainingServices([]);
  }

  /**
   * Tests that a service added to a prioritised group is re-indexed.
   */
  public function testAddingServiceToPrioritisedGroup(): void {
    $group = $this->createOrganisation(TRUE);
    $service = $this->createService();
    $this->markAllIndexed();

    $group->addRelationship($service, 'group_node:service');

    $this->assertRemainingServices([$service]);
  }

  /**
   * Tests that a service removed from a prioritised group is re-indexed.
   */
  public function testRemovingServiceFromPrioritisedGroup(): void {
    $group = $this->createOrganisation(TRUE);
    $service = $this->addService($group);
    $this->markAllIndexed();

    foreach ($group->getRelationshipsByEntity($service) as $relationship) {
      $relationship->delete();
    }

    $this->assertRemainingServices([$service]);
  }

  /**
   * Tests that deleting a prioritised group re-indexes its services.
   */
  public function testDeletingPrioritisedGroup(): void {
    $group = $this->createOrganisation(TRUE);
    $service = $this->addService($group);
    $this->markAllIndexed();

    $group->delete();

    $this->assertRemainingServices([$service]);
  }

  /**
   * Creates a service node.
   */
  private function createService(): NodeInterface {
    return $this->createNode(['type' => 'service']);
  }

  /**
   * Creates a service in the given group.
   *
   * @param \Drupal\group\Entity\GroupInterface $group
   *   The group.
   */
  private function addService(GroupInterface $group): NodeInterface {
    $service = $this->createService();
    $group->addRelationship($service, 'group_node:service');
    return $service;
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
   * Marks every tracked item as indexed.
   */
  private function markAllIndexed(): void {
    $tracker = $this->index->getTrackerInstance();
    $tracker->trackItemsIndexed($tracker->getRemainingItems());
    $this->assertSame(0, $tracker->getRemainingItemsCount());
  }

  /**
   * Asserts which services are waiting to be indexed.
   *
   * @param \Drupal\node\NodeInterface[] $services
   *   The services.
   */
  private function assertRemainingServices(array $services): void {
    $expected = array_map(
      static fn (NodeInterface $service): string => 'entity:node/' . $service->id() . ':en',
      $services,
    );
    $remaining = $this->index->getTrackerInstance()->getRemainingItems();
    sort($expected);
    sort($remaining);
    $this->assertSame($expected, $remaining);
  }

}
