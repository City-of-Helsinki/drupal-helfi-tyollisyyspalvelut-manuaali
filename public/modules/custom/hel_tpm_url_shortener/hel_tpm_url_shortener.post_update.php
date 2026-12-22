<?php

/**
 * @file
 * Post update functions for hel_tpm_url_shortener.
 */

declare(strict_types=1);

/**
 * Remove the 'internal:' prefix from short paths saved by the admin form.
 */
function hel_tpm_url_shortener_post_update_normalize_short_paths(): void {
  $storage = \Drupal::entityTypeManager()->getStorage('shortenerredirect');
  $ids = $storage->getQuery()
    ->accessCheck(FALSE)
    ->condition('shortened_link', 'internal:', 'STARTS_WITH')
    ->execute();
  // Saving runs Shortenerredirect::preSave(), which removes the prefix.
  foreach ($storage->loadMultiple($ids) as $link) {
    $link->save();
  }
}
