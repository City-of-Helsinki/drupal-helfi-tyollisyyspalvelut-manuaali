<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_search\Nightwatch;

use Drupal\TestSite\TestSetupInterface;

/**
 * Sets up the Nightwatch test site for the hel_tpm_search scripts.
 */
final class TestSiteInstallScript implements TestSetupInterface {

  /**
   * {@inheritdoc}
   */
  public function setup(): void {
    \Drupal::service('module_installer')->install(['hel_tpm_search_js_test']);
  }

}
