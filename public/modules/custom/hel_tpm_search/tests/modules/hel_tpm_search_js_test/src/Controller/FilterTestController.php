<?php

declare(strict_types=1);

namespace Drupal\hel_tpm_search_js_test\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\hel_tpm_search_js_test\Form\FilterTestForm;
use Drupal\hel_tpm_search_js_test\Form\LanguageTestForm;

/**
 * Renders the filter widget test forms.
 */
final class FilterTestController extends ControllerBase {

  /**
   * Builds the test page.
   *
   * @return array
   *   The render array.
   */
  public function page(): array {
    return [
      'filters' => $this->formBuilder()->getForm(FilterTestForm::class),
      'language' => $this->formBuilder()->getForm(LanguageTestForm::class),
    ];
  }

}
