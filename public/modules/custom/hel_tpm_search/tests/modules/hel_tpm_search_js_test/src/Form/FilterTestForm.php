<?php

declare(strict_types=1);

namespace Drupal\hel_tpm_search_js_test\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * An exposed filter form with term hierarchy buttons, submitted with AJAX.
 *
 * The button markup copies what the TermHierarchyButtons widget renders,
 * which TermHierarchyButtonsTest covers. Views exposed forms submit with AJAX
 * and a fullscreen throbber, like the submit button here.
 *
 * @see \Drupal\hel_tpm_search\Plugin\better_exposed_filters\filter\TermHierarchyButtons
 */
final class FilterTestForm extends FormBase {

  /**
   * The test terms: ID => [label, parent ID].
   */
  private const TERMS = [
    1 => ['Parent A', NULL],
    2 => ['Parent B', NULL],
    3 => ['Child A1', 1],
    4 => ['Child B1', 2],
  ];

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'hel_tpm_search_js_test_filters';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['#attributes']['class'][] = 'views-exposed-form';
    $form['#attributes']['class'][] = 'filter-ajax-watcher';
    $form['#attached']['library'][] = 'hel_tpm_search/term_hierarchy_buttons';
    $form['#attached']['library'][] = 'hel_tpm_search/filter_ajax_watcher';

    $form['field_service_set'] = [
      '#type' => 'select',
      '#title' => $this->t('Service set'),
      '#multiple' => TRUE,
      '#options' => array_map(static fn (array $term): string => $term[0], self::TERMS),
      '#attributes' => ['class' => ['hidden', 'term-hierarchy-buttons-select']],
    ];

    $buttons = [
      'parent_tids' => [
        '#type' => 'container',
        '#attributes' => [
          'class' => ['term-hierarchy-button-group', 'term-hierarchy-parent-group'],
          'role' => 'group',
          'aria-label' => 'Service set',
        ],
      ],
    ];
    foreach (self::TERMS as $tid => [$label, $parent]) {
      $button = [
        '#type' => 'html_tag',
        '#tag' => 'button',
        '#value' => $label,
        '#attributes' => [
          'type' => 'button',
          'id' => 'btn-field_service_set-' . $tid,
          'class' => ['hierarchy-select-button', 'hierarchy-child-button'],
          'data-term-id' => $tid,
          'aria-pressed' => 'false',
        ],
      ];
      if ($parent === NULL) {
        $buttons['parent_tids'][$tid] = $button;
        continue;
      }
      $button['#attributes']['data-parent-tid'] = $parent;
      $button['#attributes']['class'][] = 'child-button';
      $buttons['parent-group-' . $parent] = [
        '#type' => 'container',
        '#attributes' => [
          'class' => ['term-hierarchy-button-group', 'term-hierarchy-child-group', 'hidden'],
          'data-group-parent-tid' => $parent,
          'role' => 'group',
          'aria-label' => self::TERMS[$parent][0],
        ],
        $tid => $button,
      ];
    }
    $form['field_service_set_button_select'] = [
      '#type' => 'container',
      '#attributes' => [
        'parent_field' => 'field_service_set[]',
        'id' => 'field_service_set_select_buttons',
        'class' => ['term-hierarchy-buttons'],
      ],
      'buttons' => $buttons,
    ];

    $form['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Apply'),
      '#ajax' => [
        'callback' => '::results',
        'wrapper' => 'filter-results',
        'event' => 'click',
        'progress' => ['type' => 'fullscreen'],
      ],
    ];

    $selected = array_filter((array) ($form_state->getUserInput()['field_service_set'] ?? []), 'is_numeric');
    sort($selected);
    $form['results'] = [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#value' => 'Selected: ' . ($selected ? implode(',', $selected) : 'none'),
      '#attributes' => ['id' => 'filter-results'],
    ];

    return $form;
  }

  /**
   * AJAX callback: returns the results.
   *
   * With ?slow=1, results that include Parent A take two seconds, so that a
   * newer filter change can overtake them.
   */
  public function results(array &$form, FormStateInterface $form_state): array {
    $selected = (array) ($form_state->getUserInput()['field_service_set'] ?? []);
    if ($this->getRequest()->query->get('slow') && in_array('1', $selected, TRUE)) {
      sleep(2);
    }
    return $form['results'];
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
  }

}
