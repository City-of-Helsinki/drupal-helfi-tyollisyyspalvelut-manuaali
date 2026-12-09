<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_search\Unit;

use Drupal\Tests\UnitTestCase;
use Drupal\hel_tpm_search\Plugin\views\filter\AgeGroups;
use Drupal\search_api\Plugin\views\query\SearchApiQuery;
use Drupal\search_api\Query\ConditionGroup;
use Drupal\search_api\Query\ConditionGroupInterface;
use Drupal\search_api\Query\ConditionInterface;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the search conditions added by the age groups filter.
 */
#[Group('hel_tpm_search')]
final class AgeGroupsQueryTest extends UnitTestCase {

  /**
   * The condition groups added to the query.
   *
   * @var \Drupal\search_api\Query\ConditionGroupInterface[]
   */
  private array $addedGroups = [];

  /**
   * Tests that nothing is added when no age group is selected.
   */
  public function testNoSelectionAddsNoConditions(): void {
    $this->runQuery([]);
    $this->assertSame([], $this->addedGroups);
  }

  /**
   * Tests that unknown values add no conditions.
   */
  public function testUnknownValuesAddNoConditions(): void {
    $this->runQuery(['0-200' => '0-200']);
    $this->assertSame([], $this->addedGroups);
  }

  /**
   * Tests the conditions of one selected age group.
   *
   * A service matches when its age range overlaps the selected range, or
   * when it has no age restriction.
   */
  public function testSingleRange(): void {
    $this->runQuery(['16-29' => '16-29']);

    $this->assertSame([
      [
        'OR',
        [
          [
            'OR',
            [
              [
                'AND',
                [
                  ['field_age_from', 29, '<='],
                  ['field_age_to', 16, '>='],
                ],
              ],
            ],
          ],
          ['field_age_groups', ['no_age_restriction' => 'no_age_restriction'], 'IN'],
        ],
      ],
    ], array_map([$this, 'describe'], $this->addedGroups));
  }

  /**
   * Tests that several selected age groups are combined with OR.
   */
  public function testMultipleRanges(): void {
    $this->runQuery(['30-54' => '30-54', '55-70' => '55-70', '16-29' => 0]);

    $this->assertSame([
      [
        'OR',
        [
          [
            'OR',
            [
              [
                'AND',
                [
                  ['field_age_from', 54, '<='],
                  ['field_age_to', 30, '>='],
                ],
              ],
              [
                'AND',
                [
                  ['field_age_from', 70, '<='],
                  ['field_age_to', 55, '>='],
                ],
              ],
            ],
          ],
          ['field_age_groups', ['no_age_restriction' => 'no_age_restriction'], 'IN'],
        ],
      ],
    ], array_map([$this, 'describe'], $this->addedGroups));
  }

  /**
   * Runs the filter's query() with the given value.
   *
   * @param array $value
   *   The filter value.
   */
  private function runQuery(array $value): void {
    $query = $this->createMock(SearchApiQuery::class);
    $query->method('createConditionGroup')
      ->willReturnCallback(static fn (string $conjunction = 'AND'): ConditionGroupInterface => new ConditionGroup($conjunction));
    $query->method('createAndAddConditionGroup')
      ->willReturnCallback(function (string $conjunction = 'AND'): ConditionGroupInterface {
        return $this->addedGroups[] = new ConditionGroup($conjunction);
      });

    $filter = new AgeGroups([], 'age_groups_filter', []);
    $filter->setStringTranslation($this->getStringTranslationStub());
    $filter->value = $value;
    $filter->query = $query;
    $filter->query();
  }

  /**
   * Describes a condition or condition group as a plain array.
   *
   * @param \Drupal\search_api\Query\ConditionInterface|\Drupal\search_api\Query\ConditionGroupInterface $condition
   *   The condition or condition group.
   *
   * @return array
   *   [conjunction, children] for a group, [field, value, operator] for a
   *   condition.
   */
  private function describe(ConditionInterface|ConditionGroupInterface $condition): array {
    if ($condition instanceof ConditionGroupInterface) {
      return [
        $condition->getConjunction(),
        array_map([$this, 'describe'], $condition->getConditions()),
      ];
    }
    return [$condition->getField(), $condition->getValue(), $condition->getOperator()];
  }

}
