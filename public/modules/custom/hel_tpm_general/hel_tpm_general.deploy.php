<?php

/**
 * @file
 * Deploy functions for Hel TPM General.
 */

/**
 * Rebuild node access after upgrading the Nodeaccess contrib module.
 */
function hel_tpm_general_deploy_0001(array &$sandbox): void {
  node_access_rebuild();
}

/**
 * Migrate 'accessibility details' field to new field supporting text formats.
 */
function hel_tpm_general_deploy_0002(array &$sandbox): void {
  $database = \Drupal::database();

  $tables = [
    'node__field_accessibility_details' => 'node__field_accessibility_info',
    'node_revision__field_accessibility_details' => 'node_revision__field_accessibility_info',
  ];

  foreach ($tables as $original_table => $new_table) {
    $select = $database->select($original_table, 'original');
    $select->fields('original', [
      'bundle',
      'deleted',
      'entity_id',
      'revision_id',
      'langcode',
      'delta',
    ]);
    $select->addExpression('original.field_accessibility_details_value', 'field_accessibility_info_value');
    $select->addExpression(':format', 'field_accessibility_info_format', [
      ':format' => 'plain_text_format',
    ]);

    $database->insert($new_table)
      ->from($select)
      ->execute();
  }
}

/**
 * Map removed quick link icons to the new two-color icon set.
 */
function hel_tpm_general_deploy_0003(array &$sandbox): void {
  $database = \Drupal::database();

  $map = [
    'bookhouse' => 'book',
    'checklist' => 'questionnaire',
    'favorites' => 'basket-favorite',
  ];

  foreach (['paragraph__field_icon', 'paragraph_revision__field_icon'] as $table) {
    foreach ($map as $old => $new) {
      $database->update($table)
        ->fields(['field_icon_value' => $new])
        ->condition('field_icon_value', $old)
        ->execute();
    }
  }

  // Values were changed directly in the database, so clear the cached
  // paragraph entities and rendered output.
  \Drupal::entityTypeManager()->getStorage('paragraph')->resetCache();
  \Drupal::service('cache_tags.invalidator')->invalidateTags(['rendered']);
}
