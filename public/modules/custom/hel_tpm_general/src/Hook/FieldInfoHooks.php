<?php

declare(strict_types=1);

namespace Drupal\hel_tpm_general\Hook;

use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\hel_tpm_general\TelephoneWithTitleFieldProcessor;

/**
 * Hook implementations for field type definitions.
 */
final class FieldInfoHooks {

  public function __construct(
    private readonly ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * Implements hook_field_info_alter().
   *
   * Uses a TMGMT field processor that leaves out the untranslatable
   * properties of the telephone with title field.
   */
  #[Hook('field_info_alter')]
  public function fieldInfoAlter(array &$info): void {
    if (isset($info['hel_tpm_telephone_with_title']) && $this->moduleHandler->moduleExists('tmgmt_content')) {
      $info['hel_tpm_telephone_with_title']['tmgmt_field_processor'] = TelephoneWithTitleFieldProcessor::class;
    }
  }

}
