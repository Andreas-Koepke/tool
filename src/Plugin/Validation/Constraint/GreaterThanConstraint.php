<?php

declare(strict_types=1);

namespace Drupal\tool\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraints\GreaterThan;
use Symfony\Component\Validator\Constraints\GreaterThanValidator;

/**
 * Exposes Symfony's GreaterThan constraint as a constraint plugin.
 *
 * Core only registers PositiveOrZero and IdenticalTo from Symfony's
 * comparison family, so the remaining bounds are registered here for use in
 * input definitions, e.g. constraints: ['GreaterThan' => ['value' => 0]].
 */
#[Constraint(
  id: 'GreaterThan',
  label: new TranslatableMarkup('Greater than', [], ['context' => 'Validation']),
)]
class GreaterThanConstraint extends GreaterThan {

  /**
   * Constructs the constraint from plugin configuration.
   */
  #[HasNamedArguments]
  public function __construct(mixed $value = NULL, ?string $message = NULL) {
    parent::__construct(value: $value, message: $message);
  }

  /**
   * {@inheritdoc}
   */
  public function validatedBy(): string {
    return GreaterThanValidator::class;
  }

}
