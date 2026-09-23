<?php

namespace Drupal\tool\TypedData;

use Drupal\Core\Plugin\Context\ContextDefinitionInterface;
use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\Core\TypedData\ListDataDefinition;
use Drupal\Core\TypedData\MapDataDefinition;

/**
 * Base class of the map definition family.
 *
 * Extended by MapInputDefinition, MapOutputDefinition and the deprecated
 * MapContextDefinition. Carries what MapContextDefinition used to give the
 * first two by inheritance: authored property definitions that survive
 * cloning and serialization, a default value assembled from the properties,
 * and property data definitions copied into the rebuilt map.
 *
 * The ContextDefinitionInterface parentage and the bridge trait leave with
 * https://git.drupalcode.org/project/tool/-/work_items/3583019; the class
 * stays as the shared parent of the family.
 */
abstract class MapDefinitionBase extends MapDataDefinition implements ContextDefinitionInterface {
  use ContextDefinitionBridgeTrait;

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
   * @param \Drupal\Core\Plugin\Context\ContextDefinitionInterface[] $property_definitions
   *   The property definitions keyed by property name.
   *
   * @return $this
   */
  public function setPropertyDefinitions(array $property_definitions): static {
    foreach ($property_definitions as $name => $property_definition) {
      if (!is_string($name)) {
        throw new \InvalidArgumentException('Value definition names must be strings.');
      }
      if (!$property_definition instanceof ContextDefinitionInterface) {
        throw new \InvalidArgumentException('Value definitions must be instances of ContextDefinitionInterface.');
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
   * @return \Drupal\Core\Plugin\Context\ContextDefinitionInterface[]
   *   The property definitions keyed by property name.
   */
  public function getPropertyDefinitions(): array {
    // @phpstan-ignore return.type
    return $this->propertyDefinitions ?? [];
  }

  /**
   * Gets a specific property definition by name.
   */
  public function getPropertyDefinition($name): ?ContextDefinitionInterface {
    $definition = $this->propertyDefinitions[$name] ?? NULL;
    return $definition instanceof ContextDefinitionInterface ? $definition : NULL;
  }

  /**
   * {@inheritdoc}
   *
   * MapContextDefinition::getDefaultValue(): a map with no explicit default
   * that is not required stays NULL, so an absent optional map is not turned
   * into a half-filled array that fails validation. A required one assembles
   * its default from the properties.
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

  /**
   * {@inheritdoc}
   *
   * MapContextDefinition::getDataDefinition(): each property's own rebuilt
   * data definition is copied into the fresh map, or into the map that is the
   * item of the list when multiple.
   */
  protected function completeDataDefinition(DataDefinitionInterface $definition): DataDefinitionInterface {
    if ($this->isMultiple()) {
      assert($definition instanceof ListDataDefinition);
      $item_definition = $definition->getItemDefinition();
      assert($item_definition instanceof MapDataDefinition);
      foreach ($this->getPropertyDefinitions() as $name => $property_definition) {
        $item_definition->setPropertyDefinition($name, $property_definition->getDataDefinition());
      }
      $definition->setItemDefinition($item_definition);
    }
    else {
      assert($definition instanceof MapDataDefinition);
      foreach ($this->getPropertyDefinitions() as $name => $property_definition) {
        $definition->setPropertyDefinition($name, $property_definition->getDataDefinition());
      }
    }
    return $definition;
  }

}
