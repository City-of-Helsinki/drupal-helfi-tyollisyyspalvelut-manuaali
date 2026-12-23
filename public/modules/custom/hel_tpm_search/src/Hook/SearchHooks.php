<?php

declare(strict_types=1);

namespace Drupal\hel_tpm_search\Hook;

use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\views\Plugin\views\query\QueryPluginBase;
use Drupal\views\ViewExecutable;

/**
 * Hooks for the service search views.
 */
final class SearchHooks {

  use StringTranslationTrait;

  /**
   * Views whose "municipality irrelevant" condition depends on the input.
   */
  private const MUNICIPALITY_VIEWS = [
    'solr_service_search',
    'solr_service_list',
  ];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly LanguageManagerInterface $languageManager,
  ) {}

  /**
   * Implements hook_views_query_alter().
   *
   * Removes the "municipality irrelevant" condition when no municipality is
   * selected.
   */
  #[Hook('views_query_alter')]
  public function viewsQueryAlter(ViewExecutable $view, QueryPluginBase $query): void {
    if (!in_array($view->id(), self::MUNICIPALITY_VIEWS, TRUE)) {
      return;
    }
    $exposed_input = $view->getExposedInput();
    if (!empty($exposed_input['field_municipality'])) {
      return;
    }
    foreach ($query->getWhere() as &$condition) {
      if (empty($condition['conditions'])) {
        continue;
      }
      foreach ($condition['conditions'] as $key => $cond) {
        if ($cond[0] === 'field_municipality_irrelevant') {
          unset($condition['conditions'][$key]);
        }
      }
    }
  }

  /**
   * Implements hook_views_post_render().
   *
   * Hides the sort options of the service search when there are no results.
   */
  #[Hook('views_post_render')]
  public function viewsPostRender(ViewExecutable $view): void {
    if ($view->id() === 'solr_service_search'
      && empty($view->result)
      && !empty($view->exposed_widgets['sort_bef_combine'])) {
      $view->exposed_widgets['sort_bef_combine'] = NULL;
    }
  }

  /**
   * Implements hook_views_data_alter().
   *
   * Adds the age groups filter to every search index.
   */
  #[Hook('views_data_alter')]
  public function viewsDataAlter(array &$data): void {
    foreach ($this->entityTypeManager->getStorage('search_api_index')->loadMultiple() as $index) {
      $data['search_api_index_' . $index->id()]['age_groups_filter'] = [
        'title' => $this->t('Age groups filter'),
        'filter' => [
          'title' => $this->t('Age groups filter'),
          'help' => $this->t('Filters services by age groups.'),
          'id' => 'age_groups_filter',
        ],
      ];
    }
  }

  /**
   * Implements hook_views_pre_build().
   *
   * Searches services in the current language by default.
   */
  #[Hook('views_pre_build')]
  public function viewsPreBuild(ViewExecutable $view): void {
    if ($view->id() !== 'solr_service_search') {
      return;
    }
    $exposed_input = $view->getExposedInput();
    if (empty($exposed_input['langcode'])) {
      $exposed_input['langcode'] = $this->languageManager->getCurrentLanguage()->getId();
      $view->setExposedInput($exposed_input);
    }
  }

  /**
   * Implements hook_preprocess_HOOK() for views_exposed_form.
   *
   * Attaches the filter libraries, and adds the reset button to the service
   * search filters.
   */
  #[Hook('preprocess_views_exposed_form')]
  public function preprocessViewsExposedForm(array &$variables): void {
    $variables['#attached']['library'][] = 'hel_tpm_search/filter_ajax_watcher';
    if ($variables['theme_hook_original'] !== 'views_exposed_form__solr_service_search') {
      return;
    }
    $form = &$variables['form'];
    $form['actions']['reset'] = [
      '#type' => 'html_tag',
      '#tag' => 'button',
      '#value' => $this->t('Empty selection'),
      '#attributes' => [
        'name' => 'reset_additional_filters',
        'type' => 'reset',
        'class' => [
          'form-submit',
          'button',
          'js-form-submit',
        ],
      ],
    ];
    $form['#attached']['library'][] = 'hel_tpm_search/reset_additional_filters';
  }

  /**
   * Implements hook_form_FORM_ID_alter() for views_exposed_form.
   *
   * Exposed forms that submit themselves over AJAX are replaced when a filter
   * changes. Keeps focus on the changed filter and tells beforehand that the
   * results update automatically.
   *
   * Also hides the search field of the Select2 sort, which has only a few
   * options, and lets Space select an option in it.
   */
  #[Hook('form_views_exposed_form_alter')]
  public function formViewsExposedFormAlter(array &$form, FormStateInterface $form_state): void {
    if (($form['sort_bef_combine']['#type'] ?? NULL) === 'select2') {
      // A negative value always hides the search field.
      $form['sort_bef_combine']['#select2']['minimumResultsForSearch'] = -1;
      $form['#attached']['library'][] = 'hel_tpm_search/sort_select';
    }

    $view = $form_state->get('view');
    if (!$view instanceof ViewExecutable || !$view->ajaxEnabled()) {
      return;
    }
    $exposed_form_options = $view->display_handler->getOption('exposed_form')['options'] ?? [];
    if (empty($exposed_form_options['bef']['general']['autosubmit'])) {
      return;
    }

    // Identifies the form over AJAX requests. The form ID and the selector
    // based on it are random in AJAX responses.
    $form['#attributes']['data-hel-tpm-search-keep-focus'] = $view->id() . '-' . $view->current_display;
    // Auto-submit clicks the submit button, so core would move focus to it
    // after each request, instead of keeping it on the changed filter.
    $form['actions']['submit']['#attributes']['data-disable-refocus'] = 'true';
    $form['hel_tpm_search_auto_update_description'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => $this->t('The search results are updated automatically when you change a filter.'),
      '#attributes' => [
        'id' => Html::getUniqueId('hel-tpm-search-auto-update-description'),
        'class' => ['visually-hidden'],
        'data-hel-tpm-search-auto-update-description' => '',
      ],
      '#weight' => -100,
    ];
    $form['#attached']['library'][] = 'hel_tpm_search/exposed_form_focus';
  }

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'search_header' => [
        'variables' => [
          'content' => NULL,
        ],
      ],
    ];
  }

}
