<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_search\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\search_api\Entity\Index;
use Drupal\views\Views;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that the age groups filter is available for every search index.
 *
 * @see \Drupal\hel_tpm_search\Hook\SearchHooks::viewsDataAlter()
 */
#[Group('hel_tpm_search')]
#[RunTestsInSeparateProcesses]
final class AgeGroupsViewsDataTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'views',
    'search_api',
    'hel_tpm_search',
  ];

  /**
   * Tests the filter's views data on each index.
   */
  public function testFilterIsRegisteredForEachIndex(): void {
    $this->installEntitySchema('search_api_task');
    foreach (['first_index', 'second_index'] as $id) {
      Index::create([
        'id' => $id,
        'name' => $id,
        'tracker_settings' => ['default' => []],
      ])->save();
    }

    foreach (['first_index', 'second_index'] as $id) {
      $data = Views::viewsData()->get('search_api_index_' . $id);
      $this->assertSame('age_groups_filter', $data['age_groups_filter']['filter']['id'] ?? NULL, $id);

      $handler = $this->container->get('plugin.manager.views.filter')
        ->getHandler(['table' => 'search_api_index_' . $id, 'field' => 'age_groups_filter']);
      $this->assertSame('age_groups_filter', $handler->getPluginId(), $id);
    }
  }

}
