<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_search\Unit;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\hel_tpm_search\Hook\SearchHooks;
use Drupal\views\ResultRow;
use Drupal\views\ViewExecutable;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the exposed form changes of the service search.
 *
 * @see \Drupal\hel_tpm_search\Hook\SearchHooks
 */
#[Group('hel_tpm_search')]
final class SearchFormHooksTest extends UnitTestCase {

  /**
   * The hooks under test.
   */
  private SearchHooks $hooks;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->hooks = new SearchHooks(
      $this->createMock(EntityTypeManagerInterface::class),
      $this->createMock(LanguageManagerInterface::class),
    );
    $this->hooks->setStringTranslation($this->getStringTranslationStub());
  }

  /**
   * Tests that sorting is hidden when the search has no results.
   */
  public function testSortHiddenWithoutResults(): void {
    $view = $this->postRender('solr_service_search', []);
    $this->assertNull($view->exposed_widgets['sort_bef_combine']);
  }

  /**
   * Tests that sorting is kept when the search has results.
   */
  public function testSortKeptWithResults(): void {
    $view = $this->postRender('solr_service_search', [new ResultRow()]);
    $this->assertSame(['#type' => 'select'], $view->exposed_widgets['sort_bef_combine']);
  }

  /**
   * Tests that other views keep their sorting.
   */
  public function testSortKeptOnOtherViews(): void {
    $view = $this->postRender('solr_service_list', []);
    $this->assertSame(['#type' => 'select'], $view->exposed_widgets['sort_bef_combine']);
  }

  /**
   * Tests the reset button of the service search filters.
   */
  public function testResetButtonOnServiceSearch(): void {
    $variables = $this->preprocess('views_exposed_form__solr_service_search');

    $reset = $variables['form']['actions']['reset'];
    $this->assertSame('button', $reset['#tag']);
    $this->assertSame('Empty selection', (string) $reset['#value']);
    $this->assertSame('reset', $reset['#attributes']['type']);
    $this->assertSame('reset_additional_filters', $reset['#attributes']['name']);
    $this->assertSame(['hel_tpm_search/reset_additional_filters'], $variables['form']['#attached']['library']);
    $this->assertSame(['hel_tpm_search/filter_ajax_watcher'], $variables['#attached']['library']);
  }

  /**
   * Tests that other exposed forms only get the AJAX watcher.
   */
  public function testOtherFormsGetOnlyAjaxWatcher(): void {
    $variables = $this->preprocess('views_exposed_form__solr_service_list');

    $this->assertArrayNotHasKey('reset', $variables['form']['actions']);
    $this->assertArrayNotHasKey('#attached', $variables['form']);
    $this->assertSame(['hel_tpm_search/filter_ajax_watcher'], $variables['#attached']['library']);
  }

  /**
   * Tests the subtitle headings of the service search page.
   */
  public function testHeadingsOnSearchPage(): void {
    $variables = $this->preprocess('views_exposed_form__solr_service_search', $this->searchForm('page_1'));
    $form = $variables['form'];

    $this->assertSame('h2', $variables['filters_title_tag']);
    $this->assertSame('h3', $form['field_municipality']['#dropdown_label_tag']);
    $this->assertSame('h3', $form['field_accessibility']['#dropdown_label_tag']);
    $this->assertArrayNotHasKey('#dropdown_label_tag', $form['search_wrapper']);
    $this->assertArrayNotHasKey('#dropdown_label_tag', $form['langcode']);
    $this->assertSame('h2', $form['langcode']['#legend_heading']);
    $this->assertSame('h5', $form['langcode']['#legend_heading_class']);
  }

  /**
   * Tests that the header search block keeps the plain subtitles.
   */
  public function testNoHeadingsInSearchBlock(): void {
    $form = $this->searchForm('block_1');
    $variables = $this->preprocess('views_exposed_form__solr_service_search', $form);

    $this->assertSame('span', $variables['filters_title_tag']);
    unset($variables['form']['actions']['reset'], $variables['form']['#attached']);
    $this->assertSame($form, $variables['form']);
  }

  /**
   * Tests that other exposed forms don't get the subtitle headings.
   */
  public function testNoHeadingsOnOtherViews(): void {
    $form = $this->searchForm('page_1');
    $form['#theme'] = ['views_exposed_form__solr_service_list__page_1', 'views_exposed_form'];
    $variables = $this->preprocess('views_exposed_form__solr_service_list', $form);

    $this->assertArrayNotHasKey('filters_title_tag', $variables);
    $this->assertSame($form, $variables['form']);
  }

  /**
   * Builds a service search exposed form.
   *
   * @param string $display_id
   *   The view display ID.
   *
   * @return array
   *   The form with a text search, two dropdown filters and the language
   *   radios.
   */
  private function searchForm(string $display_id): array {
    return [
      '#theme' => [
        'views_exposed_form__solr_service_search__' . $display_id,
        'views_exposed_form__' . $display_id,
        'views_exposed_form__solr_service_search',
        'views_exposed_form',
      ],
      'search_wrapper' => ['#type' => 'container'],
      'field_municipality' => ['#type' => 'checkboxes', '#theme' => 'hel_tpm_dropdown_filter'],
      'field_accessibility' => ['#type' => 'checkboxes', '#theme' => 'hel_tpm_dropdown_filter'],
      'langcode' => ['#type' => 'radios'],
      'actions' => ['submit' => ['#type' => 'submit']],
    ];
  }

  /**
   * Runs hook_views_post_render() on a view with a sort widget.
   *
   * @param string $view_id
   *   The view ID.
   * @param \Drupal\views\ResultRow[] $result
   *   The view result.
   *
   * @return \Drupal\views\ViewExecutable
   *   The view.
   */
  private function postRender(string $view_id, array $result): ViewExecutable {
    $view = $this->createMock(ViewExecutable::class);
    $view->method('id')->willReturn($view_id);
    $view->result = $result;
    $view->exposed_widgets = ['sort_bef_combine' => ['#type' => 'select']];
    $this->hooks->viewsPostRender($view);
    return $view;
  }

  /**
   * Runs the exposed form preprocess for the given theme hook.
   *
   * @param string $theme_hook
   *   The original theme hook.
   * @param array $form
   *   (optional) The form. Defaults to a form with only a submit button.
   *
   * @return array
   *   The preprocessed variables.
   */
  private function preprocess(string $theme_hook, array $form = ['actions' => ['submit' => ['#type' => 'submit']]]): array {
    $variables = [
      'theme_hook_original' => $theme_hook,
      'form' => $form,
    ];
    $this->hooks->preprocessViewsExposedForm($variables);
    return $variables;
  }

}
