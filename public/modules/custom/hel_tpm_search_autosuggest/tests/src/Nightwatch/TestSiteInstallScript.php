<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_search_autosuggest\Nightwatch;

use Drupal\TestSite\TestSetupInterface;

/**
 * Sets up the Nightwatch test site for the autosuggest script.
 *
 * The test module provides /search with the stand-in service search view and
 * a stub autocomplete endpoint, so no Solr is needed.
 */
final class TestSiteInstallScript implements TestSetupInterface {

  /**
   * {@inheritdoc}
   */
  public function setup(): void {
    \Drupal::service('module_installer')->install(['hel_tpm_search_autosuggest_test']);
  }

}
