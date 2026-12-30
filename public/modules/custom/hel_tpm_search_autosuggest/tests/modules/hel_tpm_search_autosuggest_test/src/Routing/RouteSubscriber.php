<?php

declare(strict_types=1);

namespace Drupal\hel_tpm_search_autosuggest_test\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Drupal\hel_tpm_search_autosuggest_test\Controller\StubAutocompleteController;
use Symfony\Component\Routing\RouteCollection;

/**
 * Points the search_api_autocomplete endpoint to a stub controller.
 *
 * The stub needs no search index or Solr, and returns fixed suggestions
 * including hostile values, so the browser tests are deterministic.
 */
final class RouteSubscriber extends RouteSubscriberBase {

  /**
   * {@inheritdoc}
   */
  protected function alterRoutes(RouteCollection $collection): void {
    $route = $collection->get('search_api_autocomplete.autocomplete');
    if (!$route) {
      return;
    }
    $route->setDefault('_controller', StubAutocompleteController::class . '::suggestions');
    // Open on purpose: a hidden test module that is only installed on test
    // sites. The real route checks access against the autocomplete entity,
    // which the stub does not need.
    $route->setRequirements(['_access' => 'TRUE']);
    $route->setOption('parameters', []);
  }

}
