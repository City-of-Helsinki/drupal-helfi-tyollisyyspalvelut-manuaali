<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_url_shortener\Kernel;

use Drupal\hel_tpm_url_shortener\ShortUrlService;

/**
 * Short url service that hands out preset codes, to test code clashes.
 */
final class SequenceShortUrlService extends ShortUrlService {

  /**
   * Codes to return from generateRandomString(), in order.
   *
   * @var string[]
   */
  public array $codes = [];

  /**
   * {@inheritdoc}
   */
  protected function generateRandomString($length = 6) {
    return array_shift($this->codes);
  }

}
