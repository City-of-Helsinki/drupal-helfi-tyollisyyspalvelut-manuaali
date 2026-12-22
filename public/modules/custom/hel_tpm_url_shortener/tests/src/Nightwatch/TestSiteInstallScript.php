<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_url_shortener\Nightwatch;

use Drupal\TestSite\TestSetupInterface;

/**
 * Sets up the Nightwatch test site for the hel_tpm_url_shortener scripts.
 */
final class TestSiteInstallScript implements TestSetupInterface {

  /**
   * {@inheritdoc}
   */
  public function setup(): void {
    \Drupal::service('module_installer')->install(['hel_tpm_url_shortener_js_test']);
  }

}
