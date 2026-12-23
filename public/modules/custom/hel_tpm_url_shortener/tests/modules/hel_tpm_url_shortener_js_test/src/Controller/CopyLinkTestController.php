<?php

declare(strict_types=1);

namespace Drupal\hel_tpm_url_shortener_js_test\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\hel_tpm_url_shortener\Form\ShortenUrlLinkFormViews;

/**
 * Renders the search page copy link controls without the search view.
 */
final class CopyLinkTestController extends ControllerBase {

  /**
   * Builds the test page.
   *
   * Uses the same markup as hel_tpm_url_shortener_form_alter() adds to the
   * search page exposed form, so the test needs neither Search API nor Solr.
   *
   * @return array
   *   The render array.
   */
  public function page(): array {
    $form = $this->formBuilder()->getForm(ShortenUrlLinkFormViews::class);
    return [
      'short_url_form' => $form['wrapper'],
      // The copy link controls only show for logged-in users on the search
      // page, so this page must not be cached across users either.
      '#cache' => ['max-age' => 0],
    ];
  }

}
