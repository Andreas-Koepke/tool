<?php

namespace Drupal\tool;

use Drupal\Core\TypedData\DataDefinition;
use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\Core\TypedData\ListDataDefinition;
use Drupal\Core\TypedData\MapDataDefinition;
use Drupal\Core\TypedData\TypedDataInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Util\PropertyPath;

/**
 * Helpers shared by input and output value validation.
 */
trait ValueViolationsTrait {

  /**
   * Adds violations with a name or position prefixed onto their path.
   *
   * The one place a violation is rebuilt under a longer path: the input or
   * output name at the top (#3583085), and each item index or property name
   * below it. A position lets a caller correcting a long list know which
   * element failed instead of guessing. It joins onto the property path the
   * way core builds nested paths ("code", "rows.0.sku", "0"), so a caller
   * grouping violations by path finds every position there, and the
   * message stays the reason alone (#3583065).
   *
   * @param \Symfony\Component\Validator\ConstraintViolationList $violations
   *   The list to add to.
   * @param \Symfony\Component\Validator\ConstraintViolationListInterface $item_violations
   *   The violations found for one input, output, item or property value.
   * @param int|string $position
   *   The input or output name, the zero-based array index or the map
   *   property name.
   */
  protected function addItemViolations(ConstraintViolationList $violations, ConstraintViolationListInterface $item_violations, int|string $position): void {
    foreach ($item_violations as $violation) {
      $violations->add(new ConstraintViolation(
        $violation->getMessage(),
        $violation->getMessageTemplate(),
        $violation->getParameters(),
        $violation->getRoot(),
        static::joinPath($position, $violation->getPropertyPath()),
        $violation->getInvalidValue(),
        $violation->getPlural(),
        $violation->getCode(),
        $violation->getCause()
      ));
    }
  }

  /**
   * Rejects NULL for a required list, or a required map output.
   *
   * EffectiveDataDefinition does not mark a list or a map output required,
   * so typed data adds no NotNull to it and an empty one stays valid
   * (#3583040, #3583069). Required still rejects NULL: this runs core's
   * NotNull constraint on the value explicitly, so the violation is the one
   * typed data reported before.
   *
   * @param \Drupal\Core\TypedData\TypedDataInterface $typed_data
   *   The list or map typed data holding the NULL value of a required
   *   definition.
   *
   * @return \Symfony\Component\Validator\ConstraintViolationListInterface
   *   The NotNull violation.
   *
   * @see \Drupal\tool\TypedData\EffectiveDataDefinition
   */
  protected function validateListNotNull(TypedDataInterface $typed_data): ConstraintViolationListInterface {
    $typed_data_manager = $this->getTypedDataManager();
    $not_null = $typed_data_manager->getValidationConstraintManager()->create('NotNull', []);
    return $typed_data_manager->getValidator()->validate($typed_data, [$not_null]);
  }

  /**
   * Gets the definition the items of a list are validated against.
   *
   * Violation messages name a value by the label of its definition. An item
   * declared without a label, such as the item of a list converted from a
   * multiple definition, would leave a blank there, so a copy of the item
   * carrying the label of the list stands in for it. The copy is only
   * validated against and never advertised, so no schema changes.
   *
   * @param \Drupal\Core\TypedData\ListDataDefinition $definition
   *   The list definition.
   *
   * @return \Drupal\Core\TypedData\DataDefinitionInterface|null
   *   The item definition, or NULL when the list has none.
   */
  protected function getItemDefinitionForViolations(ListDataDefinition $definition): ?DataDefinitionInterface {
    $item_definition = $definition->getItemDefinition();
    if ($item_definition instanceof DataDefinition && (string) $item_definition->getLabel() === '' && (string) $definition->getLabel() !== '') {
      $item_definition = clone $item_definition;
      $item_definition->setLabel($definition->getLabel());
    }
    return $item_definition;
  }

  /**
   * Clears core's typed data prototype cache before validating a map or list.
   *
   * Works around a Drupal core bug where TypedDataManager's prototype cache
   * keys do not include the property's data type or constraints. This causes
   * collisions when multiple MapDataDefinitions (or ListDataDefinitions)
   * define a property or item with the same name but different types or
   * constraints.
   *
   * @see https://www.drupal.org/project/drupal/issues/3616328
   */
  protected function resetTypedDataPrototypes(DataDefinitionInterface $definition): void {
    if (!$definition instanceof MapDataDefinition && !$definition instanceof ListDataDefinition) {
      return;
    }
    $typed_data_manager = \Drupal::service('typed_data_manager');
    $ref = new \ReflectionProperty($typed_data_manager, 'prototypes');
    $ref->setAccessible(TRUE);
    $ref->setValue($typed_data_manager, []);
  }

  /**
   * Joins a name or position onto a violation's inner path.
   *
   * The one place a path segment is prefixed: the input or output name at
   * the top (#3583085), and each item index or property name below it
   * (#3583065). Symfony's join keeps an index segment as "name[0]", not
   * "name.[0]".
   *
   * @param string|int $prefix
   *   The input or property name.
   * @param string $path
   *   The inner property path, possibly empty.
   *
   * @return string
   *   The joined path.
   */
  protected static function joinPath(string|int $prefix, string $path): string {
    return $path === '' ? (string) $prefix : PropertyPath::append((string) $prefix, $path);
  }

}
