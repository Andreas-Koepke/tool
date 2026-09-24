<?php

namespace Drupal\tool;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Plugin\Context\Context;
use Drupal\Core\Plugin\Context\ContextInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\TypedData\ListOutputDefinition;
use Drupal\tool\TypedData\MapOutputDefinition;
use Drupal\tool\TypedData\OutputDefinitionInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Provides typed outputs functionality for plugins.
 */
trait TypedOutputsTrait {

  use ValueViolationsTrait;

  /**
   * The context objects representing the output of this plugin.
   *
   * @var \Drupal\Core\Plugin\Context\ContextInterface[]
   */
  protected array $outputs = [];

  /**
   * {@inheritdoc}
   */
  public function setOutputValue(string $name, mixed $value): static {
    $context = Context::createFromContext($this->getOutput($name), $value);
    $this->outputs[$name] = $context;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getOutputs(): array {
    // Make sure all context objects are initialized.
    foreach ($this->getOutputDefinitions() as $name => $definition) {
      $this->getOutput($name);
    }
    return $this->outputs;
  }

  /**
   * {@inheritdoc}
   */
  public function getOutput(string $name): ContextInterface {
    // Check for a valid context value.
    if (!isset($this->outputs[$name])) {
      $this->outputs[$name] = new Context($this->getOutputDefinition($name));
    }
    return $this->outputs[$name];
  }

  /**
   * {@inheritdoc}
   */
  public function getOutputValue(string $name): mixed {
    // Delegate to getOutput() so unset outputs behave consistently with
    // getOutputs(): an optional output a tool did not fill in reads as its
    // default value (usually NULL), while core's Context still throws for a
    // required output that was never set, and an undeclared name throws from
    // the definition lookup.
    return $this->getOutput($name)->getContextValue();
  }

  /**
   * {@inheritdoc}
   */
  public function getOutputValues(): array {
    $values = [];
    foreach ($this->getOutputDefinitions() as $name => $definition) {
      $values[$name] = $this->getOutputValue($name);
    }
    return $values;
  }

  /**
   * {@inheritdoc}
   */
  public function getOutputDefinition(string $name): OutputDefinitionInterface {
    $definition = $this->getPluginDefinition();
    assert($definition instanceof TypedOutputsDefinitionInterface);
    return $definition->getOutputDefinition($name);
  }

  /**
   * {@inheritdoc}
   */
  public function getOutputDefinitions(): array {
    $definition = $this->getPluginDefinition();
    assert($definition instanceof TypedOutputsDefinitionInterface);
    return $definition->getOutputDefinitions();
  }

  /**
   * {@inheritdoc}
   *
   * Outputs are checked the same way inputs are: by shape, not by content.
   * An entity output only has to be an entity; its fields are not
   * validated, because that would fail a tool for data it merely loaded.
   * Lists and maps are walked per item and property against the declared
   * definitions.
   */
  public function validateOutputs(): ConstraintViolationList {
    $violations = new ConstraintViolationList();
    foreach ($this->getOutputDefinitions() as $name => $definition) {
      if (!isset($this->outputs[$name]) || !$this->outputs[$name]->hasContextValue()) {
        if ($definition->isRequired()) {
          $violations->add(new ConstraintViolation(
            new TranslatableMarkup('The @name output is required but was not provided.', ['@name' => $name]),
            '',
            [],
            NULL,
            '',
            NULL
          ));
        }
        continue;
      }
      foreach ($this->validateOutputValue($definition, $this->outputs[$name]->getContextValue()) as $violation) {
        $violations->add(new ConstraintViolation(
          new TranslatableMarkup('Output @name: @message', ['@name' => $name, '@message' => $violation->getMessage()]),
          $violation->getMessageTemplate(),
          $violation->getParameters(),
          $violation->getRoot(),
          $violation->getPropertyPath(),
          $violation->getInvalidValue(),
        ));
      }
    }
    return $violations;
  }

  /**
   * Validates one output value against its definition by shape.
   *
   * Mirrors TypedInputsTrait::validateInputValue(): optional NULL values
   * pass, multiple values and list items are checked one by one with their
   * position named, map properties are checked against their own
   * definitions, entity values only have to be entities, and everything
   * else goes through core's typed data validation.
   *
   * @param \Drupal\tool\TypedData\OutputDefinitionInterface $definition
   *   The output definition.
   * @param mixed $value
   *   The output value.
   *
   * @return \Symfony\Component\Validator\ConstraintViolationList
   *   The violations found for this value.
   */
  private function validateOutputValue(OutputDefinitionInterface $definition, mixed $value): ConstraintViolationList {
    $violations = new ConstraintViolationList();
    if (!$definition->isRequired() && $value === NULL) {
      return $violations;
    }
    if ($definition->isMultiple() && is_array($value)) {
      $item_definition = clone $definition;
      $item_definition->setMultiple(FALSE);
      // An item slot cannot be omitted: it either holds a value or should
      // not exist.
      $item_definition->setRequired(TRUE);
      foreach ($value as $delta => $item) {
        $this->addItemViolations($violations, $this->validateOutputValue($item_definition, $item), $delta);
      }
      return $violations;
    }
    if ($definition instanceof ListOutputDefinition && is_array($value)) {
      foreach ($value as $delta => $item) {
        $this->addItemViolations($violations, $this->validateOutputValue($definition->getItemDefinition(), $item), $delta);
      }
      return $violations;
    }
    if ($definition instanceof MapOutputDefinition && is_array($value) && $definition->getPropertyDefinitions()) {
      foreach ($definition->getPropertyDefinitions() as $property_name => $property_definition) {
        if (!array_key_exists($property_name, $value)) {
          if ($property_definition->isRequired()) {
            $violations->add(new ConstraintViolation(
              new TranslatableMarkup('The @label property is required.', ['@label' => $property_definition->getLabel()]),
              '',
              [],
              NULL,
              $property_name,
              NULL
            ));
          }
          continue;
        }
        if ($property_definition instanceof OutputDefinitionInterface) {
          $this->addItemViolations($violations, $this->validateOutputValue($property_definition, $value[$property_name]), $property_name, 'property');
        }
      }
      return $violations;
    }
    try {
      $this->resetTypedDataPrototypes($definition);
      $context = new Context($definition, $value);
      $data_type = $context->getContextData()->getDataDefinition()->getDataType();
      if ($data_type === 'entity' || str_starts_with($data_type, 'entity:')) {
        if (!$context->getContextData()->getValue() instanceof EntityInterface) {
          $violations->add(new ConstraintViolation(
            new TranslatableMarkup('The @label output must be an entity.', ['@label' => $definition->getLabel()]),
            '',
            [],
            NULL,
            '',
            NULL
          ));
        }
      }
      else {
        $violations->addAll($context->validate());
      }
    }
    catch (\Throwable $e) {
      $violations->add(new ConstraintViolation(
        new TranslatableMarkup('The @label output is invalid: @type.', [
          '@label' => $definition->getLabel(),
          '@type' => get_class($e),
        ]),
        '',
        [],
        NULL,
        '',
        NULL
      ));
    }
    return $violations;
  }

}
