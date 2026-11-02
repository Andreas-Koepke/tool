<?php

declare(strict_types=1);

namespace Drupal\tool\TypedData\Validation;

use Drupal\Core\TypedData\Validation\RecursiveValidator;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Component\Validator\Validator\ContextualValidatorInterface;

/**
 * Validates typed data the way core does since Drupal 11.3.
 *
 * Since 11.3 a validation that is not the root call and is given its
 * constraints runs those constraints and does not descend into the list
 * items or properties of the data (core issue #3535734). Older cores always
 * descend, validating every member again against its own definition and an
 * entity member down to its fields. This validator hands out contextual
 * validators with the newer behavior, for cores that lack it.
 *
 * @internal
 *   Used by TypedInputsTrait::validateDeclaredConstraints() below core 11.3;
 *   not a public API.
 *
 * @see \Drupal\tool\TypedData\Validation\ScopedContextualValidator
 */
final class ScopedValidator extends RecursiveValidator {

  /**
   * Creates a scoped validator sharing a core validator's services.
   *
   * @param \Drupal\Core\TypedData\Validation\RecursiveValidator $validator
   *   The validator of the typed data manager.
   *
   * @return self
   *   A validator with the same context factory, constraint validator
   *   factory and typed data manager.
   */
  public static function createFrom(RecursiveValidator $validator): self {
    return new self($validator->contextFactory, $validator->constraintValidatorFactory, $validator->typedDataManager);
  }

  /**
   * {@inheritdoc}
   */
  public function startContext($root = NULL): ContextualValidatorInterface {
    return new ScopedContextualValidator($this->contextFactory->createContext($this, $root), $this, $this->constraintValidatorFactory, $this->typedDataManager);
  }

  /**
   * {@inheritdoc}
   */
  public function inContext(ExecutionContextInterface $context): ContextualValidatorInterface {
    return new ScopedContextualValidator($context, $this, $this->constraintValidatorFactory, $this->typedDataManager);
  }

}
