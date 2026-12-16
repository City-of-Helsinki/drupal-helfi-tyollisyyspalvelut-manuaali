<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_service_dates\Unit;

use Drupal\hel_tpm_service_dates\Hook\WeekdayAndTimeWidgetHooks;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the weekday and time widget error highlight.
 */
#[CoversClass(WeekdayAndTimeWidgetHooks::class)]
#[Group('hel_tpm_service_dates')]
final class WeekdayAndTimeWidgetHooksTest extends UnitTestCase {

  /**
   * Tests that the error class is added only when the widget has errors.
   */
  public function testPreprocessWidget(): void {
    $hooks = new WeekdayAndTimeWidgetHooks();

    $variables = [
      'widget' => ['#errors' => 'Weekday and time field is required when publishing.'],
      'attributes' => ['class' => ['hel-tpm-service-dates-weekday-and-time-field-elements']],
    ];
    $hooks->preprocessWidget($variables);
    $this->assertContains('error', $variables['attributes']['class']);

    $variables = [
      'widget' => ['#errors' => NULL],
      'attributes' => ['class' => ['hel-tpm-service-dates-weekday-and-time-field-elements']],
    ];
    $hooks->preprocessWidget($variables);
    $this->assertNotContains('error', $variables['attributes']['class']);
  }

}
