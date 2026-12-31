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

/**
 * Recompute short link hashes for links whose target was changed.
 */
function hel_tpm_url_shortener_post_update_recompute_hashes(array &$sandbox): void {
  $storage = \Drupal::entityTypeManager()->getStorage('shortenerredirect');
  if (!isset($sandbox['ids'])) {
    $sandbox['ids'] = array_values($storage->getQuery()->accessCheck(FALSE)->execute());
    $sandbox['total'] = count($sandbox['ids']);
  }
  // Saving runs Shortenerredirect::preSave(), which recomputes the hash.
  foreach ($storage->loadMultiple(array_splice($sandbox['ids'], 0, 50)) as $link) {
    $link->save();
  }
  $sandbox['#finished'] = $sandbox['total'] ? 1 - count($sandbox['ids']) / $sandbox['total'] : 1;
}
