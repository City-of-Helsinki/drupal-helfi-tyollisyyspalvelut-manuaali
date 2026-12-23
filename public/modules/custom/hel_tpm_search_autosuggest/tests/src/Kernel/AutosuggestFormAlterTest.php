<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_search_autosuggest\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\views\Entity\View;
use Drupal\views\Views;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests the autosuggest changes to the service search exposed form.
 *
 * The test module provides a stand-in solr_service_search view on users, so
 * no search index or Solr is needed.
 *
 * @see hel_tpm_search_autosuggest_form_alter()
 */
#[Group('hel_tpm_search_autosuggest')]
#[RunTestsInSeparateProcesses]
final class AutosuggestFormAlterTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    // Install with the module installer, so the dependencies are resolved
    // from the info files and hook_install() runs.
    $this->container->get('module_installer')->install(['hel_tpm_search_autosuggest_test']);
    $this->container->get('router.builder')->rebuild();
  }

  /**
   * Tests that the module installs its dependencies and runs after them.
   *
   * The form alter must run after search_api_autocomplete's, which it
   * replaces.
   */
  public function testInstall(): void {
    $modules = $this->config('core.extension')->get('module');
    $this->assertArrayHasKey('search_api', $modules);
    $this->assertArrayHasKey('search_api_autocomplete', $modules);
    $this->assertSame(10, $modules['hel_tpm_search_autosuggest']);
    $this->assertGreaterThan($modules['search_api_autocomplete'], $modules['hel_tpm_search_autosuggest']);
  }

  /**
   * Tests the altered fulltext field of the service search.
   */
  public function testServiceSearchFormAltered(): void {
    $form = $this->buildExposedForm('solr_service_search', ['search_api_fulltext' => 'kela']);

    // The field moves into a wrapper next to the dropdown markup.
    $this->assertArrayNotHasKey('search_api_fulltext', $form);
    $this->assertContains('search-autocomplete-wrapper', (array) $form['search_wrapper']['#attributes']['class']);
    $this->assertSame('hel_tpm_search_autocomplete', $form['search_wrapper']['list_items']['#theme']);

    $field = $form['search_wrapper']['search_api_fulltext'];
    $this->assertSame('textfield', $field['#type']);
    $this->assertSame('hel-tpm-search-autocomplete', $field['#id']);
    $this->assertSame('off', $field['#attributes']['autocomplete']);
    $this->assertSame('kela', $field['#default_value']);
    $this->assertContains('hel_tpm_search_autosuggest/hel_tpm_search_autosuggest', $field['#attached']['library']);
    // The name stays the exposed identifier, so the view still filters on it.
    $this->assertSame('search_api_fulltext', $field['#name']);

    $this->assertSame('Search from all services', (string) $form['actions']['submit']['#attributes']['title']);
  }

  /**
   * Tests that the exposed filters keep the order of the view's filters.
   *
   * The hidden status filter sits between the two exposed ones and must not
   * take a weight.
   */
  public function testFieldWeights(): void {
    $form = $this->buildExposedForm('solr_service_search');
    $this->assertSame(0, $form['search_wrapper']['#weight']);
    $this->assertSame(1, $form['mail']['#weight']);
  }

  /**
   * Tests that other views keep their exposed form as it is.
   */
  public function testOtherViewsUntouched(): void {
    View::load('solr_service_search')->createDuplicate()->set('id', 'other_search')->save();

    $form = $this->buildExposedForm('other_search');
    $this->assertArrayNotHasKey('search_wrapper', $form);
    $this->assertArrayHasKey('search_api_fulltext', $form);
    $this->assertNotSame('hel-tpm-search-autocomplete', $form['search_api_fulltext']['#id']);
  }

  /**
   * Tests the dropdown markup and its link to the advanced search.
   */
  public function testDropdownTemplate(): void {
    $build = ['#theme' => 'hel_tpm_search_autocomplete'];
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);

    $dom = new \DOMDocument();
    $dom->loadHTML('<!DOCTYPE html><html><body>' . $html . '</body></html>', LIBXML_NOERROR);
    $xpath = new \DOMXPath($dom);

    foreach (['search-history', 'search-suggestions', 'search-service-list'] as $id) {
      $this->assertSame(1, $xpath->query("//*[@id='$id']//*[contains(@class, 'item-list')]")->length, $id);
    }
    $links = $xpath->query("//*[contains(@class, 'link-to-search')]/a");
    $this->assertSame(2, $links->length);
    foreach ($links as $link) {
      $this->assertSame('/search', $link->getAttribute('href'));
    }
  }

  /**
   * Builds the exposed form of a view's page display.
   *
   * @param string $view_id
   *   The view ID.
   * @param array $query
   *   The query parameters of the request.
   *
   * @return array
   *   The built exposed form.
   */
  private function buildExposedForm(string $view_id, array $query = []): array {
    $request_stack = $this->container->get('request_stack');
    $request = Request::create('/search', 'GET', $query);
    $request->setSession($request_stack->getCurrentRequest()->getSession());
    $request_stack->push($request);
    $view = Views::getView($view_id);
    $this->assertNotNull($view);
    $view->setDisplay('page_1');
    $view->build();
    return $view->exposed_widgets;
  }

}
