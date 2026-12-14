<?php

/**
 * @file
 * Post update functions for Helsinki TPM search.
 */

declare(strict_types=1);

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\search_api\Entity\Index;

/**
 * Re-index services so that they pick up their group's search priority.
 *
 * Services were not re-indexed when the priority of their group changed, so
 * the index may hold outdated priorities. The items are only queued here,
 * cron indexes them.
 */
function hel_tpm_search_post_update_reindex_service_priority(): TranslatableMarkup {
  $index = Index::load('service_search_solr_index');
  if ($index === NULL || !$index->status()) {
    return new TranslatableMarkup('The service search index is missing or disabled, nothing to re-index.');
  }

  $index->reindex();
  return new TranslatableMarkup('Queued all services for re-indexing in @index.', [
    '@index' => $index->label(),
  ]);
}
