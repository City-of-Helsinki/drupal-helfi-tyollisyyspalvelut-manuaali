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
   *
   * @return array
   *   The preprocessed variables.
   */
  private function preprocess(string $theme_hook): array {
    $variables = [
      'theme_hook_original' => $theme_hook,
      'form' => ['actions' => ['submit' => ['#type' => 'submit']]],
    ];
    $this->hooks->preprocessViewsExposedForm($variables);
    return $variables;
  }

}
