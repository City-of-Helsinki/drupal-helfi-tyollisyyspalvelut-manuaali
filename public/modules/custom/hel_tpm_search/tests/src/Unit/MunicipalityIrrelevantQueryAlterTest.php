<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_search\Unit;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\hel_tpm_search\Hook\SearchHooks;
use Drupal\search_api\Plugin\views\query\SearchApiQuery;
use Drupal\views\ViewExecutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests removing the "municipality irrelevant" condition from searches.
 *
 * @see \Drupal\hel_tpm_search\Hook\SearchHooks::viewsQueryAlter()
 */
#[Group('hel_tpm_search')]
final class MunicipalityIrrelevantQueryAlterTest extends UnitTestCase {

  /**
   * The conditions of the query before altering it.
   */
  private const WHERE = [
    1 => [
      'conditions' => [
        ['status', TRUE, '='],
        ['field_municipality_irrelevant', '1', '='],
        ['type', 'service', '='],
      ],
      'type' => 'AND',
    ],
    2 => [
      'conditions' => [],
      'type' => 'AND',
    ],
  ];

  /**
   * Tests that the condition is removed when no municipality is selected.
   *
   * @param array $input
   *   The exposed input.
   */
  #[DataProvider('providerNoMunicipality')]
  public function testConditionRemovedWithoutMunicipality(array $input): void {
    foreach (['solr_service_search', 'solr_service_list'] as $view_id) {
      $where = $this->alterQuery($view_id, $input);
      $this->assertSame([
        ['status', TRUE, '='],
        ['type', 'service', '='],
      ], array_values($where[1]['conditions']), $view_id);
      $this->assertSame(self::WHERE[2], $where[2], $view_id);
    }
  }

  /**
   * Data provider for testConditionRemovedWithoutMunicipality().
   */
  public static function providerNoMunicipality(): array {
    return [
      'no input' => [[]],
      'empty selection' => [['field_municipality' => []]],
      'empty string' => [['field_municipality' => '']],
    ];
  }

  /**
   * Tests that the condition is kept when a municipality is selected.
   */
  public function testConditionKeptWithMunicipality(): void {
    $where = $this->alterQuery('solr_service_search', ['field_municipality' => ['12' => '12']]);
    $this->assertSame(self::WHERE, $where);
  }

  /**
   * Tests that other views are not altered.
   */
  public function testOtherViewsNotAltered(): void {
    $where = $this->alterQuery('search_municipality_services', []);
    $this->assertSame(self::WHERE, $where);
  }

  /**
   * Runs the hook on a query and returns its conditions.
   *
   * @param string $view_id
   *   The view ID.
   * @param array $input
   *   The exposed input.
   *
   * @return array
   *   The conditions of the query after altering it.
   */
  private function alterQuery(string $view_id, array $input): array {
    $view = $this->createMock(ViewExecutable::class);
    $view->method('id')->willReturn($view_id);
    $view->method('getExposedInput')->willReturn($input);

    $query = new class (self::WHERE) extends SearchApiQuery {

      public function __construct(array $where) {
        $this->where = $where;
      }

    };

    $hooks = new SearchHooks(
      $this->createMock(EntityTypeManagerInterface::class),
      $this->createMock(LanguageManagerInterface::class),
    );
    $hooks->viewsQueryAlter($view, $query);
    return $query->getWhere();
  }

}
