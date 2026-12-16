<?php

declare(strict_types=1);

namespace Drupal\hel_tpm_service_dates\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Theme hooks for the weekday and time field widget.
 */
final class WeekdayAndTimeWidgetHooks {

  /**
   * Highlights the weekday and time widget when it has a validation error.
   *
   * Errors such as the "required on publish" violation are set on the whole
   * widget. The widget has no input of its own, so Drupal doesn't add the
   * error class anywhere visible. Add it to the widget's own wrapper, which
   * the theme styles like other erroneous form elements.
   */
  #[Hook('preprocess_hel_tpm_dates_weekday_and_time_field_widget')]
  public function preprocessWidget(array &$variables): void {
    if (empty($variables['widget']['#errors'])) {
      return;
    }
    $variables['attributes']['class'][] = 'error';
  }

}
