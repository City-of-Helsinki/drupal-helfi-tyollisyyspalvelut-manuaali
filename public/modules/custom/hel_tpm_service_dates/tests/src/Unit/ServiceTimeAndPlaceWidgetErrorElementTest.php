<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_service_dates\Unit;

use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Form\FormStateInterface;
use Drupal\hel_tpm_service_dates\Plugin\Field\FieldWidget\ServiceTimeAndPlaceWidgetWidget;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Tests flagging host level subfield violations on the subfield elements.
 */
#[Group('hel_tpm_service_dates')]
final class ServiceTimeAndPlaceWidgetErrorElementTest extends UnitTestCase {

  private const FIELD = 'field_service_time_and_location';

  /**
   * Tests that a violation is flagged on the right subfield element.
   */
  #[DataProvider('providerErrorElement')]
  public function testErrorElement(string $path, array $expected_parents): void {
    $violation = new ConstraintViolation('Required', NULL, [], NULL, $path, NULL);

    $element = $this->createWidget()->errorElement($this->buildDeltaElement(0), $violation, [], $this->createMock(FormStateInterface::class));

    $this->assertSame($expected_parents, $element['#parents']);
  }

  /**
   * Data provider for testErrorElement().
   */
  public static function providerErrorElement(): array {
    $phone = [self::FIELD, 0, 'subform', 'field_phone_service_number', 'widget'];
    return [
      'empty field: the whole subfield widget' => [
        '0.entity.field_phone_service_number',
        $phone,
      ],
      'missing title: the title input' => [
        '0.entity.field_phone_service_number.0.title',
        [...$phone, 0, 'title'],
      ],
    ];
  }

  /**
   * Tests that item deltas are mapped to form deltas.
   *
   * After the paragraphs are reordered, item 0 is the paragraph at form delta
   * 1, so its violation must be flagged there.
   */
  public function testFlagErrorsMapsReorderedDeltas(): void {
    $form_state = $this->createFormState([0 => 1, 1 => 0]);
    $violations = new ConstraintViolationList([
      new ConstraintViolation('Location required', NULL, [], NULL, '0.entity.field_service_location', NULL),
    ]);

    $this->createWidget()->flagErrors($this->createMock(FieldItemListInterface::class), $violations, ['#parents' => []], $form_state);

    $this->assertSame([
      self::FIELD . '][1][subform][field_service_location][widget' => 'Location required',
    ], $form_state->getErrors());
  }

  /**
   * Tests that other violations are not dropped because of subfield errors.
   */
  public function testFlagErrorsKeepsOtherViolations(): void {
    $form_state = $this->createFormState([0 => 0, 1 => 1]);
    $violations = new ConstraintViolationList([
      new ConstraintViolation('Location required', NULL, [], NULL, '0.entity.field_service_location', NULL),
      new ConstraintViolation('Field error', NULL, [], NULL, '', NULL),
    ]);

    $this->createWidget()->flagErrors($this->createMock(FieldItemListInterface::class), $violations, ['#parents' => []], $form_state);

    $this->assertSame([
      self::FIELD => 'Field error',
      self::FIELD . '][0][subform][field_service_location][widget' => 'Location required',
    ], $form_state->getErrors());
  }

  /**
   * Creates the widget without its dependencies.
   */
  private function createWidget(): ServiceTimeAndPlaceWidgetWidget {
    $reflection = new \ReflectionClass(ServiceTimeAndPlaceWidgetWidget::class);
    $widget = $reflection->newInstanceWithoutConstructor();
    $definition = $this->createMock(FieldDefinitionInterface::class);
    $definition->method('getName')->willReturn(self::FIELD);
    $reflection->getProperty('fieldDefinition')->setValue($widget, $definition);
    $reflection->getProperty('pluginDefinition')->setValue($widget, ['multiple_values' => FALSE]);
    return $widget;
  }

  /**
   * Creates a form state with a widget of two paragraphs.
   *
   * @param array $original_deltas
   *   The form delta of each item delta.
   */
  private function createFormState(array $original_deltas): FormState {
    $form_state = new FormState();
    $complete_form = [
      self::FIELD => [
        'widget' => [
          '#parents' => [self::FIELD],
          0 => $this->buildDeltaElement(0),
          1 => $this->buildDeltaElement(1),
        ],
      ],
    ];
    $form_state->setCompleteForm($complete_form);
    ServiceTimeAndPlaceWidgetWidget::setWidgetState([], self::FIELD, $form_state, [
      'array_parents' => [self::FIELD, 'widget'],
      'original_deltas' => $original_deltas,
    ]);
    return $form_state;
  }

  /**
   * Builds a paragraph delta element with some subfield widgets.
   */
  private function buildDeltaElement(int $delta): array {
    $parents = [self::FIELD, $delta, 'subform'];
    $phone = [...$parents, 'field_phone_service_number', 'widget'];
    $location = [...$parents, 'field_service_location', 'widget'];
    return [
      '#parents' => [self::FIELD, $delta],
      'subform' => [
        'field_phone_service_number' => [
          'widget' => [
            '#parents' => $phone,
            0 => [
              '#parents' => [...$phone, 0],
              'title' => ['#input' => TRUE, '#parents' => [...$phone, 0, 'title']],
              'value' => ['#input' => TRUE, '#parents' => [...$phone, 0, 'value']],
            ],
          ],
        ],
        'field_service_location' => [
          'widget' => [
            '#parents' => $location,
            0 => [
              '#parents' => [...$location, 0],
              'target_id' => ['#input' => TRUE, '#parents' => [...$location, 0, 'target_id']],
            ],
          ],
        ],
      ],
    ];
  }

}
