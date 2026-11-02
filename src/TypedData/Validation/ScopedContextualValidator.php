<?php

declare(strict_types=1);

namespace Drupal\tool\TypedData\Validation;

use Drupal\Core\TypedData\TypedDataInterface;
use Drupal\Core\TypedData\Validation\RecursiveContextualValidator;

/**
 * Stops a non-root validation with given constraints at the data itself.
 *
 * Core's validateNode() validates a node, then calls itself on each list
 * item or property of it. Those calls always come from this same object,
 * while a constraint validator that validates further data, as ComplexData
 * does, gets a new contextual validator from inContext(). So while a node
 * that must not be descended into is validated, every other call to
 * validateNode() on this object is one of its members, and is skipped.
 *
 * @internal
 *   Created by ScopedValidator; not a public API.
 */
final class ScopedContextualValidator extends RecursiveContextualValidator {

  /**
   * Whether the members of the node being validated are skipped.
   */
  private bool $skipMembers = FALSE;

  /**
   * {@inheritdoc}
   */
  protected function validateNode(TypedDataInterface $data, $constraints = NULL, $is_root_call = FALSE) {
    if ($this->skipMembers) {
      return $this;
    }
    if ($is_root_call || $constraints === NULL) {
      return parent::validateNode($data, $constraints, $is_root_call);
    }
    $this->skipMembers = TRUE;
    try {
      return parent::validateNode($data, $constraints, $is_root_call);
    }
    finally {
      $this->skipMembers = FALSE;
    }
  }

}
