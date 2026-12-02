<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_forms\Unit;

use Drupal\hel_tpm_forms\ServiceTimeAndPlaceFieldVisibility;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests which service_time_and_place fields are hidden.
 */
#[CoversClass(ServiceTimeAndPlaceFieldVisibility::class)]
#[Group('hel_tpm_forms')]
final class ServiceTimeAndPlaceFieldVisibilityTest extends UnitTestCase {

  /**
   * Tests field visibility for the selected channel and date selection.
   */
  #[DataProvider('providerIsHidden')]
  public function testIsHidden(string $field_name, ?string $channel, ?string $date_selection, bool $expected): void {
    $controller_values = [
      ServiceTimeAndPlaceFieldVisibility::CHANNEL_FIELD => $channel,
      ServiceTimeAndPlaceFieldVisibility::DATE_SELECTION_FIELD => $date_selection,
    ];
    $this->assertSame($expected, ServiceTimeAndPlaceFieldVisibility::isHidden($field_name, $controller_values));
  }

  /**
   * Data provider for testIsHidden().
   */
  public static function providerIsHidden(): array {
    return [
      'online service: link visible' => ['field_online_service_link', 'online_service', NULL, FALSE],
      'online service: location hidden' => ['field_service_location', 'online_service', NULL, TRUE],
      'online service: phone hidden' => ['field_phone_service_number', 'online_service', NULL, TRUE],
      'location: location visible' => ['field_service_location', 'location', NULL, FALSE],
      'location: link hidden' => ['field_online_service_link', 'location', NULL, TRUE],
      'telephone: phone visible' => ['field_phone_service_number', 'telephone_service', NULL, FALSE],
      'any channel: additional info visible' => ['field_location_additional_info_1', 'telephone_service', NULL, FALSE],
      'no channel: additional info hidden' => ['field_location_additional_info_1', NULL, NULL, TRUE],
      'no channel: link hidden' => ['field_online_service_link', '', NULL, TRUE],
      'controller always visible' => ['field_service_channel', NULL, NULL, FALSE],
      'independent field always visible' => ['field_time_additional_info', NULL, NULL, FALSE],
      'separate dates: date visible' => ['field_date', NULL, 'separate_dates', FALSE],
      'separate dates: weekday hidden' => ['field_weekday_and_time', NULL, 'separate_dates', TRUE],
      'continuous: weekday visible' => ['field_weekday_and_time', NULL, 'service_continous', FALSE],
      'no date selection: date hidden' => ['field_date', NULL, NULL, TRUE],
    ];
  }

}
