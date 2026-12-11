<?php

declare(strict_types=1);

namespace Drupal\hel_tpm_general;

use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Render\Element;
use Drupal\hel_tpm_general\Plugin\Field\FieldType\TelephoneWithTitleItem;
use Drupal\tmgmt_content\DefaultFieldProcessor;

/**
 * TMGMT field processor for the 'Telephone with title' field type.
 *
 * Sends only the properties that are translatable in the field's content
 * translation settings, e.g. the title but not the shared telephone number.
 *
 * @see \Drupal\hel_tpm_general\Plugin\Field\FieldType\TelephoneWithTitleItem::getSharedProperties()
 */
class TelephoneWithTitleFieldProcessor extends DefaultFieldProcessor {

  /**
   * {@inheritdoc}
   */
  public function extractTranslatableData(FieldItemListInterface $field): array {
    $data = parent::extractTranslatableData($field);

    $shared = TelephoneWithTitleItem::getSharedProperties($field->getFieldDefinition());
    foreach (Element::children($data) as $delta) {
      foreach ($shared as $property) {
        if (!empty($data[$delta][$property]['#translate'])) {
          $data[$delta][$property]['#translate'] = FALSE;
        }
      }
    }
    return $data;
  }

}
