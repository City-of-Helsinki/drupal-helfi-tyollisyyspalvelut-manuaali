<?php

declare(strict_types=1);

namespace Drupal\hel_tpm_url_shortener\Plugin\Validation\Constraint;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Path\PathValidatorInterface;
use Drupal\hel_tpm_url_shortener\Entity\Shortenerredirect;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates the ShortenedLink constraint.
 */
class ShortenedLinkConstraintValidator extends ConstraintValidator implements ContainerInjectionInterface {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly PathValidatorInterface $pathValidator,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('path.validator'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
    assert($constraint instanceof ShortenedLinkConstraint);
    if (!$value instanceof FieldItemListInterface || $value->isEmpty()) {
      return;
    }

    $path = Shortenerredirect::normalizeShortPath((string) $value->first()->uri);
    if (!preg_match('#^/[A-Za-z0-9_-]+$#', $path)) {
      $this->context->addViolation($constraint->formatMessage);
      return;
    }

    if ($this->isInUse($path, $value->getEntity()->id())) {
      $this->context->addViolation($constraint->inUseMessage, ['%path' => $path]);
      return;
    }

    if ($this->pathValidator->getUrlIfValidWithoutAccessCheck($path)) {
      $this->context->addViolation($constraint->existingPageMessage, ['%path' => $path]);
    }
  }

  /**
   * Checks whether another short link already uses the path.
   *
   * @param string $path
   *   The normalized short path.
   * @param int|string|null $own_id
   *   The ID of the short link being validated, NULL when it is new.
   *
   * @return bool
   *   TRUE if another short link uses the path.
   */
  private function isInUse(string $path, int|string|null $own_id): bool {
    $query = $this->entityTypeManager->getStorage('shortenerredirect')->getQuery()
      ->accessCheck(FALSE)
      // Links saved before the path was normalized may still have the prefix.
      ->condition('shortened_link', [$path, 'internal:' . $path], 'IN')
      ->range(0, 1);
    if ($own_id !== NULL) {
      $query->condition('id', $own_id, '<>');
    }
    return (bool) $query->count()->execute();
  }

}
