<?php

namespace Drupal\tool;

use Drupal\Core\Plugin\Context\ContextDefinitionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\ListDataDefinition;
use Drupal\Core\TypedData\MapDataDefinition;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * Helpers shared by input and output value validation.
 */
trait ValueViolationsTrait {

  /**
   * Adds item-level violations with their position named.
   *
   * The position lets a caller correcting a long list know which element
   * failed instead of guessing.
   *
   * @param \Symfony\Component\Validator\ConstraintViolationList $violations
   *   The list to add to.
   * @param \Symfony\Component\Validator\ConstraintViolationListInterface $item_violations
   *   The violations found for one item or property value.
   * @param int|string $position
   *   The zero-based array index or the map property name.
   * @param string $kind
   *   Either 'item' (list index) or 'property' (map key).
   */
  protected function addItemViolations(ConstraintViolationList $violations, ConstraintViolationListInterface $item_violations, int|string $position, string $kind = 'item'): void {
    foreach ($item_violations as $violation) {
      $message = $kind === 'property'
        ? new TranslatableMarkup('(property @position) @message', [
          '@position' => $position,
          '@message' => $violation->getMessage(),
        ])
        : new TranslatableMarkup('(item @position) @message', [
          '@position' => $position,
          '@message' => $violation->getMessage(),
        ]);
      $violations->add(new ConstraintViolation(
        $message,
        $violation->getMessageTemplate(),
        $violation->getParameters(),
        $violation->getRoot(),
        $violation->getPropertyPath(),
        $violation->getInvalidValue(),
        $violation->getPlural(),
        $violation->getCode(),
        $violation->getCause()
      ));
    }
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
  protected function resetTypedDataPrototypes(ContextDefinitionInterface $definition): void {
    if (!$definition instanceof MapDataDefinition && !$definition instanceof ListDataDefinition) {
      return;
    }
    $typed_data_manager = \Drupal::service('typed_data_manager');
    $ref = new \ReflectionProperty($typed_data_manager, 'prototypes');
    $ref->setAccessible(TRUE);
    $ref->setValue($typed_data_manager, []);
  }

}
