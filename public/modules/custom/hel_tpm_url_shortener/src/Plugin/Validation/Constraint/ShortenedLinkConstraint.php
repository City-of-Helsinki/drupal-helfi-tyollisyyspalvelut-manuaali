<?php

declare(strict_types=1);

namespace Drupal\hel_tpm_url_shortener\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * Checks that a short path is valid, unique and does not hide a page.
 *
 * Short links are matched before routing, so a short path that is also a page
 * would make that page unreachable.
 */
#[Constraint(
  id: 'ShortenedLink',
  label: new TranslatableMarkup('Valid short path', [], ['context' => 'Validation'])
)]
class ShortenedLinkConstraint extends SymfonyConstraint {

  #[HasNamedArguments]
  public function __construct(
    mixed $options = NULL,
    public string $formatMessage = 'The short path must be a single path segment of letters, numbers, hyphens or underscores, for example /abc123.',
    public string $inUseMessage = 'The short path %path is already in use.',
    public string $existingPageMessage = 'The short path %path is an existing page on the site.',
    ?array $groups = NULL,
    mixed $payload = NULL,
  ) {
    parent::__construct($options, $groups, $payload);
  }

}
