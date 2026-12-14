<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_search\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\node\Traits\NodeCreationTrait;
use Drupal\node\Entity\NodeType;
use Drupal\search_api\Entity\Index;
use Drupal\search_api\Entity\Server;
use Drupal\search_api\IndexInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the post update that re-indexes services for the search priority.
 *
 * @see hel_tpm_search_post_update_reindex_service_priority()
 */
#[Group('hel_tpm_search')]
#[RunTestsInSeparateProcesses]
final class ReindexPostUpdateTest extends KernelTestBase {

  use NodeCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'field',
    'text',
    'filter',
    'user',
    'system',
    'node',
    'search_api',
    'search_api_test',
    'hel_tpm_search',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('search_api_task');
    $this->installSchema('node', ['node_access']);
    $this->installSchema('search_api', ['search_api_item']);
    $this->installConfig(['filter', 'node', 'search_api']);
    NodeType::create(['type' => 'service', 'name' => 'Service'])->save();

    Server::create([
      'id' => 'test_server',
      'name' => 'Test server',
      'status' => TRUE,
      'backend' => 'search_api_test',
    ])->save();

    $this->container->get('module_handler')->loadInclude('hel_tpm_search', 'php', 'hel_tpm_search.post_update');
  }

  /**
   * Tests that every item of the service index is queued for indexing.
   */
  public function testServicesAreQueuedForReindex(): void {
    $index = $this->createIndex('service_search_solr_index', TRUE);
    $this->createNode(['type' => 'service']);
    $this->createNode(['type' => 'service']);
    // Index for real: that also clears the flag that makes search_api skip a
    // reindex while one is already pending.
    $this->assertSame(2, $index->indexItems());
    $tracker = $index->getTrackerInstance();
    $this->assertSame(0, $tracker->getRemainingItemsCount());

    hel_tpm_search_post_update_reindex_service_priority();

    $this->assertSame(2, $tracker->getRemainingItemsCount());
  }

  /**
   * Tests that a missing or disabled index is skipped without errors.
   */
  public function testMissingOrDisabledIndexIsSkipped(): void {
    $this->assertNotEmpty((string) hel_tpm_search_post_update_reindex_service_priority());

    $this->createIndex('service_search_solr_index', FALSE);
    $this->assertNotEmpty((string) hel_tpm_search_post_update_reindex_service_priority());
  }

  /**
   * Creates a node index.
   *
   * @param string $id
   *   The index ID.
   * @param bool $status
   *   Whether the index is enabled.
   */
  private function createIndex(string $id, bool $status): IndexInterface {
    $index = Index::create([
      'id' => $id,
      'name' => 'Services',
      'status' => $status,
      'server' => 'test_server',
      'datasource_settings' => ['entity:node' => []],
      'tracker_settings' => ['default' => []],
      'options' => ['index_directly' => FALSE],
    ]);
    $index->save();
    return $index;
  }

}
