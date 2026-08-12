<?php

namespace Drupal\tool;

use Drupal\Core\Plugin\Context\ContextDefinitionInterface;
use Drupal\Core\Plugin\Context\ContextInterface;
use Drupal\Core\Plugin\Context\Context;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\TypedData\ListContextDefinition;
use Drupal\tool\TypedData\MapContextDefinition;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Provides typed outputs functionality for plugins.
 */
trait TypedOutputsTrait {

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
  public function getOutputDefinition(string $name): ContextDefinitionInterface {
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
   */
  public function validateOutputs(): ConstraintViolationList {
    $violations = new ConstraintViolationList();
    foreach ($this->getOutputDefinitions() as $name => $definition) {
      if (!isset($this->outputs[$name])) {
        // Output was never set — skip unless required.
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
      try {
        // Workaround for Drupal core TypedDataManager prototype cache bug.
        // @see https://www.drupal.org/project/drupal/issues/3616328
        if ($definition instanceof MapContextDefinition || $definition instanceof ListContextDefinition) {
          $typed_data_manager = \Drupal::service('typed_data_manager');
          $ref = new \ReflectionProperty($typed_data_manager, 'prototypes');
          $ref->setAccessible(TRUE);
          $ref->setValue($typed_data_manager, []);
        }
        $violations->addAll($this->outputs[$name]->validate());
      }
      catch (\Exception $e) {
        $violations->add(new ConstraintViolation(
          new TranslatableMarkup('The @name output is invalid: @message', [
            '@name' => $name,
            '@message' => $e->getMessage(),
          ]),
          '',
          [],
          NULL,
          '',
          NULL
        ));
      }
    }
    return $violations;
  }

}
