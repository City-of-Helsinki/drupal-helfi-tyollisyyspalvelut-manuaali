<?php

declare(strict_types=1);

namespace Drupal\hel_tpm_forms;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\hel_tpm_service_dates\Plugin\Field\FieldWidget\ServiceTimeAndPlaceWidgetWidget;

/**
 * Resolves which service_time_and_place paragraph fields are visible.
 *
 * Some fields of the paragraph are shown only for certain values of a
 * controlling field (the service channel or the date selection). Hidden
 * fields must not be validated, whether they are configured as required or
 * as required on publish.
 */
final class ServiceTimeAndPlaceFieldVisibility {

  /**
   * The paragraph bundle.
   */
  public const BUNDLE = 'service_time_and_place';

  /**
   * The service channel controlling field.
   */
  public const CHANNEL_FIELD = 'field_service_channel';

  /**
   * The date selection controlling field.
   */
  public const DATE_SELECTION_FIELD = 'field_date_selection';

  /**
   * Fields shown per service channel value.
   *
   * NULL means the field is shown for any selected channel.
   *
   * @var array<string, string[]|null>
   */
  public const CHANNEL_DEPENDENT_FIELDS = [
    'field_service_location' => ['location'],
    'field_online_service_link' => ['online_service'],
    'field_phone_service_number' => ['telephone_service'],
    'field_location_additional_info_1' => NULL,
  ];

  /**
   * Returns the dependent fields grouped by their controlling field.
   *
   * @return array<string, array<string, string[]|null>>
   *   Controlling field name => [dependent field name => values showing it,
   *   or NULL when any value shows it].
   */
  public static function getDependentFields(): array {
    $fields = [self::CHANNEL_FIELD => self::CHANNEL_DEPENDENT_FIELDS];
    if (class_exists(ServiceTimeAndPlaceWidgetWidget::class)) {
      $fields[self::DATE_SELECTION_FIELD] = ServiceTimeAndPlaceWidgetWidget::$dependencyMapping;
    }
    return $fields;
  }

  /**
   * Checks whether a field is hidden for the given controlling values.
   *
   * @param string $field_name
   *   The paragraph field name.
   * @param array<string, string|null> $controller_values
   *   Controlling field name => its selected value.
   *
   * @return bool
   *   TRUE if the field depends on a controlling field whose current value
   *   doesn't show it. Fields without a controlling field are never hidden.
   */
  public static function isHidden(string $field_name, array $controller_values): bool {
    foreach (self::getDependentFields() as $controller => $dependents) {
      if (!array_key_exists($field_name, $dependents)) {
        continue;
      }
      $value = $controller_values[$controller] ?? NULL;
      if ($value === NULL || $value === '') {
        return TRUE;
      }
      $values = $dependents[$field_name];
      return $values !== NULL && !in_array((string) $value, $values, TRUE);
    }
    return FALSE;
  }

  /**
   * Checks whether a field of the given entity is hidden.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The entity. Anything else than a service_time_and_place paragraph has
   *   no hidden fields.
   * @param string $field_name
   *   The field name.
   *
   * @return bool
   *   TRUE if the field is hidden by the paragraph's current values.
   */
  public static function isHiddenOnEntity(EntityInterface $entity, string $field_name): bool {
    if (!$entity instanceof FieldableEntityInterface
      || $entity->getEntityTypeId() !== 'paragraph'
      || $entity->bundle() !== self::BUNDLE) {
      return FALSE;
    }
    return self::isHidden($field_name, self::getControllerValues($entity));
  }

  /**
   * Returns the controlling field values of a paragraph.
   *
   * @param \Drupal\Core\Entity\FieldableEntityInterface $entity
   *   The service_time_and_place paragraph.
   *
   * @return array<string, string|null>
   *   Controlling field name => its value.
   */
  public static function getControllerValues(FieldableEntityInterface $entity): array {
    $values = [];
    foreach (array_keys(self::getDependentFields()) as $controller) {
      $values[$controller] = $entity->hasField($controller) ? $entity->get($controller)->value : NULL;
    }
    return $values;
  }

}
