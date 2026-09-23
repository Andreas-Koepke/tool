<?php

namespace Drupal\tool\TypedData;

use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\Core\TypedData\MapDataDefinition;

/**
 * Base class of the map definition family.
 *
 * Extended by MapInputDefinition and MapOutputDefinition. Carries authored
 * property definitions that survive cloning and serialization, and a
 * default value assembled from the properties.
 */
abstract class MapDefinitionBase extends MapDataDefinition {
  use ToolDataDefinitionTrait;

  /**
   * Ensures property definitions are not shared by cloned definitions.
   */
  public function __clone() {
    foreach ($this->propertyDefinitions ?? [] as $name => $definition) {
      $this->propertyDefinitions[$name] = clone $definition;
    }
  }

  /**
   * Keeps the property definitions when serialized.
   *
   * ComplexDataDefinitionBase::__sleep() drops them because entity data
   * definitions derive theirs lazily. Ours are authored, and plugin
   * definitions travel through the discovery cache, so they must survive.
   */
  public function __sleep(): array {
    $vars = get_object_vars($this);
    unset($vars['typedDataManager']);
    return array_keys($vars);
  }

  /**
   * Sets the property definitions.
   *
   * @param array<string, \Drupal\tool\TypedData\InputDefinitionInterface|\Drupal\tool\TypedData\OutputDefinitionInterface> $property_definitions
   *   The property definitions keyed by property name.
   *
   * @return $this
   */
  public function setPropertyDefinitions(array $property_definitions): static {
    foreach ($property_definitions as $name => $property_definition) {
      if (!is_string($name)) {
        throw new \InvalidArgumentException('Value definition names must be strings.');
      }
      if (!$property_definition instanceof InputDefinitionInterface && !$property_definition instanceof OutputDefinitionInterface) {
        throw new \InvalidArgumentException('Value definitions must be input or output definitions.');
      }
    }
    // The parent declares the property as data definitions; the bridge
    // stores context definitions in it until #3583019.
    // @phpstan-ignore assign.propertyType
    $this->propertyDefinitions = $property_definitions;
    return $this;
  }

  /**
   * Gets the property definitions.
   *
   * @return array<string, \Drupal\tool\TypedData\InputDefinitionInterface|\Drupal\tool\TypedData\OutputDefinitionInterface>
   *   The property definitions keyed by property name.
   */
  public function getPropertyDefinitions(): array {
    // @phpstan-ignore return.type
    return $this->propertyDefinitions ?? [];
  }

  /**
   * Gets a specific property definition by name.
   */
  public function getPropertyDefinition($name): ?DataDefinitionInterface {
    $definition = $this->propertyDefinitions[$name] ?? NULL;
    return $definition instanceof InputDefinitionInterface || $definition instanceof OutputDefinitionInterface ? $definition : NULL;
  }

  /**
   * {@inheritdoc}
   *
   * A map with no explicit default that is not required stays NULL, so an
   * absent optional map is not turned into a half-filled array that fails
   * validation. A required one assembles its default from the properties.
   */
  public function getDefaultValue() {
    $default = $this->defaultValue;
    if ($default === NULL && !$this->isRequired()) {
      return NULL;
    }
    if ($default === NULL) {
      foreach ($this->getPropertyDefinitions() as $name => $property_definition) {
        $default[$name] = $property_definition->getDefaultValue();
      }
    }
    return $default;
  }

}
