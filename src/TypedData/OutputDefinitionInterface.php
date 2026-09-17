<?php

namespace Drupal\tool\TypedData;

use Drupal\Core\Plugin\Context\ContextDefinitionInterface;

/**
 * Defines an interface for output definitions.
 *
 * Outputs must implement this interface rather than passing a core context
 * definition directly. The interface owns the type boundary so output-only
 * metadata can be added later without narrowing a frozen parameter type.
 */
interface OutputDefinitionInterface extends ContextDefinitionInterface {

}
