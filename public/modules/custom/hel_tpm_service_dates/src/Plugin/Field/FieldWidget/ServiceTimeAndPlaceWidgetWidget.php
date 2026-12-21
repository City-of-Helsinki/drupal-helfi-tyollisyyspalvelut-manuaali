<?php

namespace Drupal\hel_tpm_service_dates\Plugin\Field\FieldWidget;

use Drupal\Component\Utility\NestedArray;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\paragraphs_asymmetric_translation_widgets\Plugin\Field\FieldWidget\ParagraphsClassicAsymmetricWidget;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * Defines the 'hel_tpm_service_dates_service_time_and_place_widget' widget.
 *
 * @FieldWidget(
 *   id = "hel_tpm_service_dates_service_time_and_place_widget",
 *   label = @Translation("Service time and place widget"),
 *   field_types = {
 *     "entity_reference_revisions"
 *   }
 * )
 */
class ServiceTimeAndPlaceWidgetWidget extends ParagraphsClassicAsymmetricWidget {

  /**
   * Dependency mapping array.
   *
   * @var array[]
   */
  public static array $dependencyMapping = [
    'field_start_and_end_date' => [
      'start_and_end_date',
    ],
    'field_weekday_and_time' => [
      'start_and_end_date',
      'service_continous',
    ],
    'field_date' => [
      'separate_dates',
    ],
    'field_multiple_dates' => [
      'multiple_dates',
    ],
    'field_time_additional_info_html' => [
      'date_not_available',
      'start_and_end_date',
      'service_continous',
      'service_multiple_dates',
      'multiple_dates',
      'separate_dates',
    ],
  ];

  /**
   * {@inheritdoc}
   */
  public function formElement(FieldItemListInterface $items, $delta, array $element, array &$form, FormStateInterface $form_state) {
    $element = parent::formElement($items, $delta, $element, $form, $form_state);
    $element['top']['links']['remove_button']['#paragraphs_mode'] = 'removed';

    $this->createFieldStatesRules($element);
    $this->disableUntranslatableFields($element);
    $element['#after_build'][] = [get_class($this), 'removeTranslatabilityClue'];

    return $element;
  }

  /**
   * {@inheritdoc}
   */
  public function formMultipleElements(FieldItemListInterface $items, array &$form, FormStateInterface $form_state) {
    $elements = parent::formMultipleElements($items, $form, $form_state);
    $this->preventRemovingLastItem($elements);
    return $elements;
  }

  /**
   * Hides the remove button when only one paragraph item is left.
   *
   * Removed items are already excluded from the elements by the parent
   * widget, so the remaining numeric children are the visible items. The
   * whole widget is rebuilt on add/remove AJAX requests, so the button
   * reappears as soon as another item is added.
   *
   * @param array $elements
   *   The multiple-value widget elements.
   */
  protected function preventRemovingLastItem(array &$elements): void {
    $deltas = array_filter(array_keys($elements), 'is_int');
    if (count($deltas) !== 1) {
      return;
    }
    $delta = reset($deltas);
    if (isset($elements[$delta]['top']['links']['remove_button'])) {
      $elements[$delta]['top']['links']['remove_button']['#access'] = FALSE;
    }
  }

  /**
   * Disables untranslatable fields in the provided form element.
   *
   * Iterates through the 'subform' array of the provided element and modifies
   * the access and disabled properties of each untranslatable field.
   *
   * @param array &$element
   *   The form element array to be processed. Fields within the 'subform'
   *   array will be checked and adjusted as necessary.
   *
   * @return void
   *   Return nothing.
   */
  protected function disableUntranslatableFields(&$element): void {
    foreach ($element['subform'] as &$field) {
      if (!is_array($field)) {
        continue;
      }
      if (empty($field['#type']) || !empty($field['#access'])) {
        continue;
      }

      $field['#access'] = TRUE;
      $field['#disabled'] = TRUE;
    }
  }

  /**
   * Add field state rules for mapped fields.
   *
   * @param array $element
   *   Widget element.
   *
   * @return void
   *   -
   */
  protected function createFieldStatesRules(array &$element): void {
    if (empty($element['subform']['field_date_selection'])) {
      return;
    }
    $parents = $element['subform']['field_date_selection']['widget']['#parents'];

    $selector = $root = array_shift($parents);
    if ($parents) {
      $selector = $root . '[' . implode('][', $parents) . ']';
    }

    foreach (self::$dependencyMapping as $field => $dependencies) {
      foreach ($dependencies as $dependency) {
        $input = sprintf(':input[name="%s"]', $selector);
        $element['subform'][$field]['#states']['visible'][$input][] = ['value' => $dependency];
      }
    }
  }

  /**
   * {@inheritdoc}
   *
   * Requiredness of the mapped fields follows their field configuration
   * (required or required on publish) and is validated only while they are
   * visible.
   *
   * @see hel_tpm_forms_validate_service_time_and_location_visible_fields()
   * @see \Drupal\hel_tpm_forms\ServiceTimeAndPlaceFieldVisibility
   */
  public function elementValidate($element, FormStateInterface $form_state, $form) {
    $this->clearUnselectedDateFields($element, $form_state);
    parent::elementValidate($element, $form_state, $form);
  }

  /**
   * {@inheritdoc}
   *
   * Violations of paragraph subfields reported through the host, e.g.
   * "0.entity.field_service_location", are flagged on the subfield input.
   * Core skips all violations of a field once it has any form error, so they
   * would be lost with an error in another subfield. A subfield that already
   * has an error, e.g. from the paragraph's own validation, is skipped.
   *
   * @see \Drupal\service_manual_workflow\Plugin\Validation\Constraint\ServiceRequireOnPublishConstraintValidator::validateParagraphReferenceField()
   */
  public function flagErrors(FieldItemListInterface $items, ConstraintViolationListInterface $violations, array $form, FormStateInterface $form_state) {
    $field_state = static::getWidgetState($form['#parents'], $this->fieldDefinition->getName(), $form_state);
    $element = isset($field_state['array_parents'])
      ? NestedArray::getValue($form_state->getCompleteForm(), $field_state['array_parents'])
      : NULL;

    $other_violations = new ConstraintViolationList();
    $subfield_violations = [];
    foreach ($violations as $violation) {
      $delta_element = is_array($element)
        ? static::getSubfieldViolationDeltaElement($element, $field_state, $violation)
        : NULL;
      if ($delta_element === NULL) {
        $other_violations->add($violation);
        continue;
      }
      $subfield_violations[] = [$delta_element, $violation];
    }

    // Core skips all violations of the field once it has a form error, so the
    // other violations are flagged before the subfield violations.
    parent::flagErrors($items, $other_violations, $form, $form_state);

    foreach ($subfield_violations as [$delta_element, $violation]) {
      $subname = explode('.', $violation->getPropertyPath())[2];
      if (!static::hasErrorWithin($delta_element['subform'][$subname]['widget'], $form_state)) {
        $error_element = $this->errorElement($delta_element, $violation, $form, $form_state);
        $form_state->setError($error_element, $violation->getMessage());
      }
    }
  }

  /**
   * Gets the form element of the paragraph a subfield violation belongs to.
   *
   * @param array $element
   *   The widget form element.
   * @param array $field_state
   *   The widget state.
   * @param \Symfony\Component\Validator\ConstraintViolationInterface $violation
   *   The violation, with a path like "0.entity.field_service_location".
   *
   * @return array|null
   *   The paragraph form element, or NULL if the violation is not about a
   *   subfield shown in the form.
   */
  protected static function getSubfieldViolationDeltaElement(array $element, array $field_state, ConstraintViolationInterface $violation): ?array {
    $path = explode('.', $violation->getPropertyPath());
    if (count($path) < 3 || !is_numeric($path[0]) || $path[1] !== 'entity') {
      return NULL;
    }
    // Item deltas change when paragraphs are reordered or removed. Core maps
    // them back to form deltas the same way in WidgetBase::flagErrors().
    $form_delta = $field_state['original_deltas'][$path[0]] ?? NULL;
    if ($form_delta === NULL || !isset($element[$form_delta]['subform'][$path[2]]['widget']['#parents'])) {
      return NULL;
    }
    return $element[$form_delta];
  }

  /**
   * {@inheritdoc}
   *
   * Finds the element of a paragraph subfield for violations with a path like
   * "0.entity.field_phone_service_number.0.title". Violations of the whole
   * subfield are flagged on its widget, like the paragraph's own validation
   * does, so that all its inputs are highlighted.
   */
  public function errorElement(array $element, ConstraintViolationInterface $error, array $form, FormStateInterface $form_state) {
    $path = explode('.', $error->getPropertyPath());
    if (count($path) > 2 && $path[1] === 'entity' && is_array($element['subform'][$path[2]]['widget'] ?? NULL)) {
      $target = $element['subform'][$path[2]]['widget'];
      $property_path = array_slice($path, 3);
      if ($property_path && is_array($property_element = NestedArray::getValue($target, $property_path))) {
        return $property_element;
      }
      return $target;
    }
    return parent::errorElement($element, $error, $form, $form_state);
  }

  /**
   * Checks whether the element or any of its children has a form error.
   *
   * @param array $element
   *   The form element.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return bool
   *   TRUE if there is an error.
   */
  protected static function hasErrorWithin(array $element, FormStateInterface $form_state): bool {
    $prefix = implode('][', $element['#parents']);
    foreach (array_keys($form_state->getErrors()) as $name) {
      if ($name === $prefix || str_starts_with((string) $name, $prefix . '][')) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Removes "(all languages)" suffix from the weekday checkbox titles.
   *
   * The title is replaced with a value from '#original_title' item.
   *
   * @param array $element
   *   The form element.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   *
   * @return array
   *   The form element.
   */
  public static function removeTranslatabilityClue(array $element, FormStateInterface $form_state): array {
    if (empty($element['subform']['field_weekday_and_time']) || empty($element['subform']['field_weekday_and_time']['widget'])) {
      return $element;
    }

    $weekdayAndTimeValues = $element['subform']['field_weekday_and_time']['widget'][0]['value'];
    $replacedWithOriginal = FALSE;

    foreach ($weekdayAndTimeValues as $key => $value) {
      // Unlike other keys, weekday keys are not prefixed with a hashtag symbol.
      if (str_starts_with($key, '#')) {
        continue;
      }
      if (!isset($value[0]['selector']['#title']) || !isset($value[0]['selector']['#original_title'])) {
        continue;
      }
      if ($value[0]['selector']['#title'] !== $value[0]['selector']['#original_title']) {
        $weekdayAndTimeValues[$key][0]['selector']['#title'] = $value[0]['selector']['#original_title'];
        $replacedWithOriginal = TRUE;
      }
    }

    if ($replacedWithOriginal) {
      $element['subform']['field_weekday_and_time']['widget'][0]['value'] = $weekdayAndTimeValues;
    }

    return $element;
  }

  /**
   * Clear unselected date fields using dependency mapping.
   *
   * @param array $element
   *   Paragraph widget element.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   Form state object.
   *
   * @return void
   *   -
   */
  protected function clearUnselectedDateFields(array $element, FormStateInterface &$form_state): void {
    $values = $form_state->getValues();

    $controller = $element['subform']['field_date_selection'];
    if (empty($controller)) {
      return;
    }
    $parent_element = $controller['widget']['#field_parents'];
    $parents = array_merge($parent_element, [
      'field_date_selection',
      0,
      'value',
    ]);

    $dependency_value = NestedArray::getValue($values, $parents);

    if (empty($dependency_value)) {
      return;
    }

    foreach (self::$dependencyMapping as $field => $dependencies) {
      if (in_array($dependency_value, $dependencies)) {
        continue;
      }
      $parents = $element['subform'][$field]['widget']['#parents'];

      // If dependency isn't selected set field value to empty.
      $form_state->setValue($parents, []);
    }
  }

}
