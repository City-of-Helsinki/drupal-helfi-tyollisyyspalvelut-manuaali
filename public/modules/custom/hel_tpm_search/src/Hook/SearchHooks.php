<?php

declare(strict_types=1);

namespace Drupal\hel_tpm_search\Hook;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Render\Element;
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
   *
   * On the service search page the subtitles become headings.
   * "Search filters" an h2, the dropdown filter labels h3 and the
   * result language legend an h2.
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

    // The form has no display ID, but its theme suggestions include it.
    $is_search_page = in_array('views_exposed_form__solr_service_search__page_1', (array) ($form['#theme'] ?? []), TRUE);
    $variables['filters_title_tag'] = $is_search_page ? 'h2' : 'span';
    if (!$is_search_page) {
      return;
    }
    foreach (Element::children($form) as $key) {
      if (($form[$key]['#theme'] ?? NULL) === 'hel_tpm_dropdown_filter') {
        $form[$key]['#dropdown_label_tag'] = 'h3';
      }
    }
    if (isset($form['langcode'])) {
      $form['langcode']['#legend_heading'] = 'h2';
      $form['langcode']['#legend_heading_class'] = 'h5';
    }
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
