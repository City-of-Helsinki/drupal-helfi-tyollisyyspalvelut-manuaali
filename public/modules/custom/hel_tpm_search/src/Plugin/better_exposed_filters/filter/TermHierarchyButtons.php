<?php

declare(strict_types=1);

namespace Drupal\hel_tpm_search\Plugin\better_exposed_filters\filter;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\better_exposed_filters\Attribute\FiltersWidget;
use Drupal\better_exposed_filters\Plugin\better_exposed_filters\filter\FilterWidgetBase;
use Drupal\selective_better_exposed_filters\Plugin\better_exposed_filters\filter\SelectiveFilterBase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Buttons for selecting a parent term and one of its child terms.
 */
#[FiltersWidget(
  id: 'bef_term_hierarchy_buttons',
  title: new TranslatableMarkup('Term Hierarchy buttons'),
)]
class TermHierarchyButtons extends FilterWidgetBase implements ContainerFactoryPluginInterface {

  /**
   * Entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * Language manager.
   *
   * @var \Drupal\Core\Language\LanguageManagerInterface
   */
  protected LanguageManagerInterface $languageManager;

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected Request $request,
    protected ConfigFactoryInterface $configFactory,
    EntityTypeManagerInterface $entityTypeManager,
    LanguageManagerInterface $languageManager,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition, $request, $configFactory);
    $this->entityTypeManager = $entityTypeManager;
    $this->languageManager = $languageManager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('request_stack')->getCurrentRequest(),
      $container->get('config.factory'),
      $container->get('entity_type.manager'),
      $container->get('language_manager')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    $configuration = parent::defaultConfiguration() + SelectiveFilterBase::defaultConfiguration();
    $configuration['term_optgroup'] = FALSE;
    return $configuration;
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    /** @var \Drupal\views\Plugin\views\filter\FilterPluginBase $filter */
    $filter = $this->handler;
    $form = parent::buildConfigurationForm($form, $form_state);
    $form += SelectiveFilterBase::buildConfigurationForm($filter, $this->configuration);
    $form['term_optgroup'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Render terms in optgroup'),
      '#default_value' => !empty($this->configuration['term_optgroup']),
    ];
    return $form;
  }

  /**
   * Alters the exposed form to adjust form elements and enhance functionality.
   *
   * @param array $form
   *   The renderable form array that is being altered.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   *
   * @return void
   *   This method does not return any value.
   */
  public function exposedFormAlter(array &$form, FormStateInterface $form_state): void {
    /** @var \Drupal\views\Plugin\views\filter\FilterPluginBase $filter */
    $filter = $this->handler;
    // Form element is designated by the element ID which is user-
    // configurable.
    $field_id = $filter->options['is_grouped'] ? $filter->options['group_info']['identifier'] :
      $filter->options['expose']['identifier'];

    parent::exposedFormAlter($form, $form_state);

    if (!empty($form[$field_id]['#options']) && $form[$field_id]['#type'] != 'select') {
      $form[$field_id]['#type'] = 'select';
      $form[$field_id]['#multiple'] = TRUE;
    }

    $form[$field_id]['#attributes']['class'][] = 'hidden';

    $form[$field_id . '_button_select'] = [
      '#type' => 'container',
      '#attributes' => [
        'parent_field' => !empty($form[$field_id]['#multiple']) ? sprintf('%s[]', $field_id) : $field_id,
        'id' => sprintf('%s_select_buttons', $field_id),
        'class' => ['term-hierarchy-buttons'],
      ],
      'buttons' => $this->createHierarchyButtons($form[$field_id], $field_id, $this->getSelectedTermIds($form_state, $field_id)),
    ];

    $form[$field_id]['#attributes']['class'][] = 'term-hierarchy-buttons-select';

    $form['#attached']['library'][] = 'hel_tpm_search/term_hierarchy_buttons';

    /** @var \Drupal\views\Plugin\views\filter\FilterPluginBase $filter */
    $filter = $this->handler;
    SelectiveFilterBase::exposedFormAlter($this->view, $filter, $this->configuration, $form, $form_state);
  }

  /**
   * Creates a hierarchy of buttons based on a given field's options.
   *
   * Processes a field's options structured as taxonomy terms and organizes
   * them hierarchically, associating parent and child relationships into
   * a rendered button group.
   *
   * @param array $field
   *   A reference to the field array structure
   *   containing the hierarchy options.
   *   The field must have a '#type' of 'select' and be structured accordingly.
   * @param string|int $field_id
   *   A unique identifier for the field that is used to assign attributes to
   *   the created buttons.
   * @param string[] $selected
   *   The IDs of the selected terms.
   *
   * @return array
   *   An array representing the hierarchy of buttons, or NULL if the field
   *   is not of type 'select'.
   */
  private function createHierarchyButtons(array &$field, string $field_id, array $selected): array {
    if ($field['#type'] !== 'select') {
      return [];
    }
    $element = [
      'parent_tids' => [
        '#type' => 'container',
        '#attributes' => [
          'class' => ['term-hierarchy-button-group', 'term-hierarchy-parent-group'],
          'role' => 'group',
          'aria-label' => $this->getExposedLabel(),
        ],
      ],
    ];
    $optionTids = [];
    $btnGroup = [];
    $options = $field['#options'];

    foreach ($options as $option) {
      // Plain string options, like "- Any -", are not terms.
      if (!is_object($option) || empty($option->option)) {
        continue;
      }
      $tid = array_keys($option->option);
      $optionTids[$tid[0]] = $tid[0];
    }

    $terms = $this->entityTypeManager->getStorage('taxonomy_term')->loadMultiple(array_keys($optionTids));
    // Add parents first so that the parent term order is preserved.
    foreach ($terms as $term) {
      /** @var \Drupal\taxonomy\Entity\Term $term */
      if (empty($term->parent->entity)) {
        $btnGroup[$term->id()] = [
          'label' => $this->getTranslatedLabel($term),
        ];
      }
    }
    // Add terms to parents preserving the term order.
    foreach ($terms as $term) {
      /** @var \Drupal\taxonomy\Entity\Term $term */
      $parent = $term->parent->entity;
      if (!empty($parent)) {
        $btnGroup[$term->id()] = [
          'label' => $this->getTranslatedLabel($term),
          'parent_id' => $parent->id(),
        ];
      }
    }
    foreach ($btnGroup as $tid => $row) {
      if (empty($row['parent_id'])) {
        $element['parent_tids'][$tid] = $this->createButtonElement($tid, $field_id, $row, $selected);
        continue;
      }

      $parent_container = 'parent-group-' . $row['parent_id'];
      if (empty($element[$parent_container])) {
        $element[$parent_container] = [
          '#type' => 'container',
          '#attributes' => [
            'class' => [
              'term-hierarchy-button-group',
              'term-hierarchy-child-group',
            ],
            'data-group-parent-tid' => $row['parent_id'],
            'role' => 'group',
            'aria-label' => $btnGroup[$row['parent_id']]['label'] ?? '',
          ],
        ];
      }
      $element[$parent_container][$tid] = $this->createButtonElement($tid, $field_id, $row, $selected);
    }

    // Like the JS, show the child group of each selected term.
    foreach ($element as $key => &$group) {
      if (str_starts_with((string) $key, 'parent-group-')
        && !in_array((string) $group['#attributes']['data-group-parent-tid'], $selected, TRUE)) {
        $group['#attributes']['class'][] = 'hidden';
      }
    }
    unset($group);

    return $element;
  }

  /**
   * Gets the IDs of the selected terms from the submitted exposed input.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param string $field_id
   *   The filter identifier.
   *
   * @return string[]
   *   The selected term IDs.
   */
  private function getSelectedTermIds(FormStateInterface $form_state, string $field_id): array {
    $input = $form_state->getUserInput()[$field_id] ?? [];
    $values = is_array($input) ? $input : [$input];
    $ids = [];
    foreach ($values as $value) {
      if ((is_string($value) || is_int($value)) && ctype_digit((string) $value)) {
        $ids[] = (string) $value;
      }
    }
    return $ids;
  }

  /**
   * Creates a button element for a hierarchical selection interface.
   *
   * @param int|string $term_id
   *   The term ID associated with the button element.
   * @param string $field_id
   *   The field ID the button is linked to.
   * @param array $row
   *   The data array for the current term, which includes properties like
   *   'label' and optionally 'parent_id'.
   * @param string[] $selected
   *   The IDs of the selected terms.
   *
   * @return array
   *   A renderable array representing the button element.
   */
  private function createButtonElement(int|string $term_id, string $field_id, array $row, array $selected): array {
    $is_selected = in_array((string) $term_id, $selected, TRUE);
    $element = [
      '#type' => 'html_tag',
      '#tag' => 'button',
      '#value' => $row['label'],
      '#attributes' => [
        'type' => 'button',
        'id' => sprintf('btn-%s-%s', $field_id, $term_id),
        'class' => ['hierarchy-select-button', 'hierarchy-child-button'],
        'data-term-id' => $term_id,
        'aria-pressed' => $is_selected ? 'true' : 'false',
      ],
    ];
    if ($is_selected) {
      $element['#attributes']['class'][] = 'highlight';
    }
    if (!empty($row['parent_id'])) {
      $element['#attributes']['data-parent-tid'] = $row['parent_id'];
      $element['#attributes']['class'][] = 'child-button';
    }
    return $element;
  }

  /**
   * Gets the label of the exposed filter.
   *
   * @return string
   *   The label.
   */
  private function getExposedLabel(): string {
    /** @var \Drupal\views\Plugin\views\filter\FilterPluginBase $filter */
    $filter = $this->handler;
    $info = $filter->options['is_grouped'] ? $filter->options['group_info'] : $filter->options['expose'];
    return (string) ($info['label'] ?? '');
  }

  /**
   * Get translated label if it exists and original label otherwise.
   *
   * @param \Drupal\Core\Entity\ContentEntityBase $entity
   *   The entity.
   *
   * @return string|\Stringable|null
   *   The label.
   */
  private function getTranslatedLabel(ContentEntityBase $entity): string|\Stringable|null {
    $language = $this->languageManager->getCurrentLanguage()->getId();
    if ($entity->hasTranslation($language)) {
      $entity = $entity->getTranslation($language);
    }
    return $entity->label();
  }

}
