<?php

namespace Drupal\tool;

use Drupal\Component\Plugin\Exception\ContextException;
use Drupal\Core\Plugin\Context\Context;
use Drupal\Core\Plugin\Context\ContextDefinitionInterface;
use Drupal\Core\Plugin\Context\ContextInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\TypedDataInterface;
use Drupal\Core\TypedData\TypedDataTrait;
use Drupal\tool\TypedData\EffectiveDataDefinition;
use Drupal\tool\TypedData\ListOutputDefinition;
use Drupal\tool\TypedData\MapOutputDefinition;
use Drupal\tool\TypedData\OutputDefinitionInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Provides typed outputs functionality for plugins.
 */
trait TypedOutputsTrait {

  use TypedDataTrait;

  /**
   * The typed data objects holding the set output values.
   *
   * Only outputs that were explicitly set have an entry. A NULL entry
   * marks an output explicitly set to NULL: it has no typed data - map and
   * list typed data would read a stored NULL back as an empty array - and
   * reads resolve through the definition default, the way a value-less
   * core Context resolved before #3583018.
   *
   * @var array<string, \Drupal\Core\TypedData\TypedDataInterface|null>
   */
  protected array $outputs = [];

  /**
   * {@inheritdoc}
   */
  public function setOutputValue(string $name, mixed $value): static {
    $definition = $this->getOutputDefinition($name);
    $this->outputs[$name] = $value === NULL
      ? NULL
      : $this->getTypedDataManager()->create(EffectiveDataDefinition::createFrom($definition), $value);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getOutputs(): array {
    // phpcs:ignore Drupal.Semantics.FunctionTriggerError.TriggerErrorSeeUrlFormat -- This project's issues are GitLab work items; drupal.org issue URLs 404.
    @trigger_error('Drupal\tool\TypedOutputsInterface::getOutputs() is deprecated in tool:1.0.0-beta10 and is removed from tool:1.0.0-rc1. Use getOutputValues() or getOutputData() instead. See https://git.drupalcode.org/project/tool/-/work_items/3583019', E_USER_DEPRECATED);
    $outputs = [];
    foreach (array_keys($this->getOutputDefinitions()) as $name) {
      $outputs[$name] = $this->mintOutputContext($name);
    }
    return $outputs;
  }

  /**
   * {@inheritdoc}
   */
  public function getOutput(string $name): ContextInterface {
    // phpcs:ignore Drupal.Semantics.FunctionTriggerError.TriggerErrorSeeUrlFormat -- This project's issues are GitLab work items; drupal.org issue URLs 404.
    @trigger_error('Drupal\tool\TypedOutputsInterface::getOutput() is deprecated in tool:1.0.0-beta10 and is removed from tool:1.0.0-rc1. Use getOutputData() or getOutputValue() instead. See https://git.drupalcode.org/project/tool/-/work_items/3583019', E_USER_DEPRECATED);
    return $this->mintOutputContext($name);
  }

  /**
   * {@inheritdoc}
   */
  public function getOutputData(string $name): TypedDataInterface {
    if (($this->outputs[$name] ?? NULL) instanceof TypedDataInterface) {
      return $this->outputs[$name];
    }
    $definition = $this->getOutputDefinition($name);
    return $this->getTypedDataManager()
      ->create(EffectiveDataDefinition::createFrom($definition), $definition->getDefaultValue());
  }

  /**
   * {@inheritdoc}
   */
  public function getOutputValue(string $name): mixed {
    $stored = $this->outputs[$name] ?? NULL;
    if ($stored instanceof TypedDataInterface) {
      return $this->getTypedDataManager()->getCanonicalRepresentation($stored);
    }
    // An output that was never set, or was set to NULL, reads as its
    // default value, while a required output without one throws - the
    // same resolution core's Context applied before #3583018. An
    // undeclared name throws from the definition lookup.
    $definition = $this->getOutputDefinition($name);
    $default_value = $definition->getDefaultValue();
    if (!isset($default_value) && $definition->isRequired()) {
      throw new ContextException("The '{$definition->getDataType()}' context is required and not present.");
    }
    return $default_value;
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
   */
  public function validateOutputs(): ConstraintViolationList {
    $violations = new ConstraintViolationList();
    foreach ($this->getOutputDefinitions() as $name => $definition) {
      if (!array_key_exists($name, $this->outputs)) {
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
        // Workaround for Drupal core TypedDataManager prototype cache bug:
        // map properties and list items of the stored typed data are
        // instantiated through a prototype cache whose keys do not include
        // the property's data type or constraints, so same-named children
        // of different definitions collide.
        // @see https://www.drupal.org/project/drupal/issues/3616328
        if ($definition instanceof MapOutputDefinition || $definition instanceof ListOutputDefinition || $definition->isMultiple()) {
          $typed_data_manager = \Drupal::service('typed_data_manager');
          $ref = new \ReflectionProperty($typed_data_manager, 'prototypes');
          $ref->setAccessible(TRUE);
          $ref->setValue($typed_data_manager, []);
        }
        // An output explicitly set to NULL validates as empty typed data,
        // as a value-less core Context did: NotNull reports the missing
        // value when the output is required.
        $stored = $this->outputs[$name]
          ?? $this->getTypedDataManager()->create(EffectiveDataDefinition::createFrom($definition));
        $violations->addAll($stored->validate());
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

  /**
   * Builds a core context carrying an output's stored value.
   *
   * Serves the deprecated context accessors during the #3583018 window;
   * leaves with them in #3583019.
   *
   * @param string $name
   *   The output name.
   *
   * @return \Drupal\Core\Plugin\Context\ContextInterface
   *   A context minted on demand; not stored, so mutating it does not
   *   change the output value.
   */
  private function mintOutputContext(string $name): ContextInterface {
    $definition = $this->getOutputDefinition($name);
    assert($definition instanceof ContextDefinitionInterface);
    $stored = $this->outputs[$name] ?? NULL;
    $value = $stored instanceof TypedDataInterface
      ? $this->getTypedDataManager()->getCanonicalRepresentation($stored)
      : NULL;
    return new Context($definition, $value);
  }

}
