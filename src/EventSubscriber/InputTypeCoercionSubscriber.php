<?php

declare(strict_types=1);

namespace Drupal\tool\EventSubscriber;

use Drupal\tool\Event\ToolInputTransformEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Coerces input values to match their definition's expected type.
 *
 * Handles generic type normalization that any invoker might need:
 * - Wraps scalar values in an array for list/multiple definitions.
 * - Coerces string representations of booleans to actual booleans.
 * - Coerces numeric strings to actual integers/floats.
 *
 * Runs at priority 50 — after invoker-specific subscribers (100) that may
 * transform values (e.g., handle resolution), but before the recursive
 * subscriber (-100) that walks nested structures.
 */
final class InputTypeCoercionSubscriber implements EventSubscriberInterface {

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ToolInputTransformEvent::class => ['onInputTransform', 50],
    ];
  }

  /**
   * Coerces input values based on the definition's data type.
   */
  public function onInputTransform(ToolInputTransformEvent $event): void {
    $definition = $event->getDefinition();
    $value = $event->getValue();

    // List wrapping: if a list/multiple definition receives a non-array
    // value, wrap it so downstream code can iterate uniformly. Falsy scalars
    // (0, '0', FALSE, '') are valid single items and must be wrapped too;
    // only NULL (no value) is left alone.
    if ($this->isListDefinition($definition) && !\is_array($value) && $value !== NULL) {
      $event->setValue([$value]);
      return;
    }

    // Boolean coercion: string representations → actual booleans.
    // Unrecognized strings are left untouched so typed-data validation can
    // reject them, rather than silently coercing them to FALSE.
    if ($definition->getDataType() === 'boolean' && \is_string($value)) {
      $coerced = \filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
      if ($coerced !== NULL) {
        $event->setValue($coerced);
      }
      return;
    }

    // Numeric coercion: numeric strings → actual integers/floats, so tools
    // receive typed values (e.g. int 5, not "5"). Non-numeric strings are
    // left untouched so typed-data validation can reject them.
    if (\is_string($value) && \is_numeric($value)) {
      if ($definition->getDataType() === 'integer') {
        $event->setValue((int) $value);
      }
      elseif ($definition->getDataType() === 'float') {
        $event->setValue((float) $value);
      }
    }
  }

  /**
   * Determines if a definition expects a list/array value.
   */
  private function isListDefinition(mixed $definition): bool {
    // ListContextDefinition (and its ListInputDefinition subclass) hardcode
    // the 'list' data type, so the data type check covers those classes too.
    return $definition->isMultiple() || $definition->getDataType() === 'list';
  }

}
