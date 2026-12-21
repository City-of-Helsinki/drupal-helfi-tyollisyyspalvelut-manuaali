<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_search\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the update that removes the retired group boost from search indexes.
 *
 * @see hel_tpm_search_update_11001()
 */
#[Group('hel_tpm_search')]
#[RunTestsInSeparateProcesses]
final class RetireGroupBoostUpdateTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'search_api'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    require_once dirname(__DIR__, 3) . '/hel_tpm_search.install';
  }

  /**
   * Tests that the field and processor are removed and the rest is kept.
   */
  public function testBoostIsRemovedFromIndexes(): void {
    // Written to storage directly: the old config names a processor that no
    // longer exists, so it does not pass the schema check any more. The config
    // the update saves does.
    $storage = $this->container->get('config.storage');
    $storage->write('search_api.index.service_search_index', [
      'id' => 'service_search_index',
      'dependencies' => ['module' => ['hel_tpm_search', 'node']],
      'field_settings' => [
        'hel_tpm_priority_boost' => ['type' => 'boolean'],
        'title' => ['type' => 'text'],
      ],
      'processor_settings' => [
        'service_processor' => [],
        'rendered_item' => [],
      ],
    ]);
    $storage->write('search_api.index.service_search_solr_index', [
      'id' => 'service_search_solr_index',
      'dependencies' => ['module' => ['group', 'hel_tpm_search']],
      'field_settings' => ['title' => ['type' => 'text']],
      'processor_settings' => ['service_processor' => [], 'rendered_item' => []],
    ]);

    hel_tpm_search_update_11001();

    $config_factory = $this->container->get('config.factory');
    $index = $config_factory->get('search_api.index.service_search_index');
    $this->assertSame(['title' => ['type' => 'text']], $index->get('field_settings'));
    $this->assertSame(['rendered_item' => []], $index->get('processor_settings'));
    $this->assertSame(['node'], $index->get('dependencies.module'));

    $solr = $config_factory->get('search_api.index.service_search_solr_index');
    $this->assertSame(['rendered_item' => []], $solr->get('processor_settings'));
    $this->assertSame(['group'], $solr->get('dependencies.module'));
  }

  /**
   * Tests that missing indexes are skipped.
   */
  public function testMissingIndexesAreSkipped(): void {
    hel_tpm_search_update_11001();
    $this->assertTrue($this->container->get('config.factory')->get('search_api.index.service_search_index')->isNew());
  }

}
