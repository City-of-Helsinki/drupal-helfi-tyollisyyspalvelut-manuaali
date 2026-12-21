<?php

declare(strict_types=1);

namespace Drupal\hel_tpm_search\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Provides the heading of the service search page.
 */
#[Block(
  id: 'search_header',
  admin_label: new TranslatableMarkup('Search header'),
  category: new TranslatableMarkup('search header'),
)]
class SearchHeaderBlock extends BlockBase {

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    return [
      '#theme' => 'search_header',
    ];
  }

}
