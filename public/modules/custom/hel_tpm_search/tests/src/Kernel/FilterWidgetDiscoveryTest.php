<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_search\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\hel_tpm_search\Plugin\better_exposed_filters\filter\SearchLanguageSelect;
use Drupal\hel_tpm_search\Plugin\better_exposed_filters\filter\TaxonomyTermHierarchySelect;
use Drupal\hel_tpm_search\Plugin\better_exposed_filters\filter\TermHierarchyButtons;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that the exposed filter widgets are found by Better Exposed Filters.
 *
 * The views config refers to the widgets by these plugin IDs.
 */
#[Group('hel_tpm_search')]
#[RunTestsInSeparateProcesses]
final class FilterWidgetDiscoveryTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'views',
    'better_exposed_filters',
    'selective_better_exposed_filters',
    'search_api',
    'hel_tpm_search',
  ];

  /**
   * Tests the widget definitions.
   */
  public function testWidgetsAreDiscovered(): void {
    $definitions = $this->container->get('plugin.manager.better_exposed_filters_filter_widget')->getDefinitions();

    foreach ([
      'search_language_select' => [SearchLanguageSelect::class, 'Language Select'],
      'bef_taxonomy_term_hierarchy_select' => [TaxonomyTermHierarchySelect::class, 'Taxonomy term hierarchy select'],
      'bef_term_hierarchy_buttons' => [TermHierarchyButtons::class, 'Term Hierarchy buttons'],
    ] as $id => [$class, $title]) {
      $this->assertArrayHasKey($id, $definitions);
      $this->assertSame($class, $definitions[$id]['class']);
      $this->assertSame($title, (string) $definitions[$id]['title']);
    }
  }

}
