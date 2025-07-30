<?php

declare(strict_types=1);

namespace Drupal\tool;

use Drupal\Component\Plugin\Exception\PluginException;
use Drupal\Core\Form\SubformStateInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\TypedData\TypedData;
use Drupal\Core\TypedData\TypedDataTrait;
use Drupal\tool\Exception\ArgumentException;
use Drupal\tool\TypedData\SchemaWidget\TypedDataSchemaWidgetPluginManager;
use Drupal\Component\Plugin\ConfigurableInterface;
use Drupal\Component\Plugin\Context\ContextInterface as ComponentContextInterface;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheableDependencyInterface;
use Drupal\Core\Plugin\Context\Context;
use Drupal\Core\Plugin\Context\ContextInterface;
use Drupal\tool\TypedData\SchemaWidget\TypedDataSchemaWidgetTrait;
use Symfony\Component\Validator\ConstraintViolationList;
/**
 * @todo Add class description.
 */
final class TypedArguments {
  use TypedDataTrait;


  /**
   * The argument definitions.
   *
   * @var \Drupal\tool\ArgumentDefinitionInterface[]
   */
  protected ?array $argumentDefinitions = null;

  protected ?array $formWidgetInstances = null;

  protected ?array $configInstances = null;

  /**
   * Constructs a TypedArguments object.
   */
  public function __construct(
    protected readonly TypedDataSchemaWidgetPluginManager $schemaWidgetManager,
  ) {}

  protected function getFormWidgetInstance($name) {
    if (!isset($this->formWidgetInstances[$name])) {
      $data_definition = $this->getArgumentDefinition($name)->getDataDefinition();
      $schema_widget_definition = $this->schemaWidgetManager->getDefinitionFromDataType($data_definition);
      // todo add formAlter behavior.
      $this->formWidgetInstances[$name] = $this->schemaWidgetManager->createInstance($schema_widget_definition['id']);
    }
    return $this->formWidgetInstances[$name];
  }
  public function getFormElement($name, SubformStateInterface $subform_state) {
    $typed_data = $this->getTypedDataManager()->create($this->getArgumentDefinition($name)->getDataDefinition(), $value = NULL, $name);
    return $this->getFormWidgetInstance($name)->formElement($typed_data, $subform_state);
  }


  public function setArgumentDefinitions(array $argument_definitions): void {
    // Validate each argument definition.
    foreach ($argument_definitions as $name => $definition) {
      if (!$definition instanceof ArgumentDefinitionInterface) {
        throw new \InvalidArgumentException(sprintf('Argument definition for "%s" must implement ArgumentDefinitionInterface.', $name));
      }
    }
    $this->argumentDefinitions = $argument_definitions;
  }

  /**
   * {@inheritdoc}
   *
   * @return \Drupal\tool\ArgumentDefinitionInterface[]
   *   The array of argument definitions, keyed by argument name.
   */
  public function getArgumentDefinitions() {
    if (!isset($this->argumentDefinitions)) {
      throw new \LogicException('Argument definitions are not set. Set them using setArgumentDefinitions() before calling this method.');
    }

    return $this->argumentDefinitions;
  }

  /**
   * {@inheritdoc}
   *
   * @return \Drupal\Core\Plugin\Context\ContextDefinitionInterface
   *   The definition against which the context value must validate.
   */
  public function getArgumentDefinition($name) {
    $arguments = $this->getArgumentDefinitions();
    if (isset($arguments[$name])) {
      return $arguments[$name];
    }
    throw new ArgumentException(sprintf("The %s context is not a valid context.", $name));
  }
  /**
   * The data objects representing the argument of this plugin.
   *
   * @var \Drupal\Core\Plugin\Context\ContextInterface[]
   */
  protected $argument = [];

  /**
   * {@inheritdoc}
   */
  public function getArguments() {
    // Make sure all argument objects are initialized.
    foreach ($this->getArgumentDefinitions() as $name => $definition) {
      $this->getArgument($name);
    }
    return $this->argument;
  }

  /**
   * {@inheritdoc}
   *
   * @return \Drupal\Core\Plugin\Context\ContextInterface
   *   The argument object.
   */
  public function getArgument($name) {
    // Check for a valid argument value.
    if (!isset($this->argument[$name])) {
      $this->argument[$name] = new Context($this->getArgumentDefinition($name));
    }
    return $this->argument[$name];
  }

  /**
   * {@inheritdoc}
   */
  public function setArgument($name, ComponentContextInterface $argument) {
    // Check that the argument passed is an instance of our extended interface.
    if (!$argument instanceof ContextInterface) {
      throw new ArgumentException("Passed $name argument must be an instance of \\Drupal\\Core\\Plugin\\Argument\\ContextInterface");
    }
    $this->argument[$name] = $argument;
  }

  /**
   * {@inheritdoc}
   */
  public function getArgumentValues() {
    $values = [];
    foreach ($this->getArgumentDefinitions() as $name => $definition) {
      $values[$name] = isset($this->argument[$name]) ? $this->argument[$name]->getContextValue() : NULL;
    }
    return $values;
  }

  /**
   * {@inheritdoc}
   */
  public function getArgumentValue($name) {
    return $this->getArgument($name)->getContextValue();
  }

  /**
   * {@inheritdoc}
   */
  public function setArgumentValue($name, $value) {
    $this->setArgument($name, Context::createFromContext($this->getArgument($name), $value));
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getArgumentMapping() {
    $configuration = $this instanceof ConfigurableInterface ? $this->getConfiguration() : $this->configuration;
    return $configuration['argument_mapping'] ?? [];
  }

  /**
   * {@inheritdoc}
   */
  public function setArgumentMapping(array $argument_mapping) {
    if ($this instanceof ConfigurableInterface) {
      $configuration = $this->getConfiguration();
      $configuration['argument_mapping'] = array_filter($argument_mapping);
      $this->setConfiguration($configuration);
    }
    else {
      $this->configuration['argument_mapping'] = $argument_mapping;
    }
    return $this;
  }


  /**
   * {@inheritdoc}
   */
  public function validateArguments() {
    $violations = new ConstraintViolationList();

    // @todo Implement the Symfony Validator component to let the validator
    //   traverse and set property paths accordingly.
    //   See https://www.drupal.org/project/drupal/issues/3153847.
    foreach ($this->getArguments() as $argument) {
      $violations->addAll($argument->validate());
    }
    return $violations;
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheArguments() {
    $cache_arguments = [];
    // Applied arguments can affect the cache arguments when this plugin is
    // involved in caching, collect and return them.
    foreach ($this->getArguments() as $argument) {
      /** @var \Drupal\Core\Cache\CacheableDependencyInterface $argument */
      if ($argument instanceof CacheableDependencyInterface) {
        $cache_arguments = Cache::mergeContexts($cache_arguments, $argument->getCacheContexts());
      }
    }
    return $cache_arguments;
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheTags() {
    $tags = [];
    // Applied arguments can affect the cache tags when this plugin is
    // involved in caching, collect and return them.
    foreach ($this->getArguments() as $argument) {
      /** @var \Drupal\Core\Cache\CacheableDependencyInterface $argument */
      if ($argument instanceof CacheableDependencyInterface) {
        $tags = Cache::mergeTags($tags, $argument->getCacheTags());
      }
    }
    return $tags;
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheMaxAge() {
    $max_age = Cache::PERMANENT;

    // Applied arguments can affect the cache max age when this plugin is
    // involved in caching, collect and return them.
    foreach ($this->getArguments() as $argument) {
      /** @var \Drupal\Core\Cache\CacheableDependencyInterface $argument */
      if ($argument instanceof CacheableDependencyInterface) {
        $max_age = Cache::mergeMaxAges($max_age, $argument->getCacheMaxAge());
      }
    }
    return $max_age;
  }

  public function getContextDefinitions() {
    $context_definitions = [];
    foreach ($this->getArgumentDefinitions() as $name => $definition) {
      if ($definition->isLocked() && $definition->isRequired() && is_null($definition->getDefaultValue())) {
        throw new ArgumentException(sprintf("The %s context is locked and has no default value. It cannot be used as a context definition.", $name));
      }
      if (!$definition->isLocked()) {
        $context_definitions[$name] = new ContextDefinition(
          data_type: $definition->getDataType(),
          label: $definition->getLabel(),
          required: $definition->isRequired(),
          multiple: $definition->isMultiple(),
          description: $definition->getDescription(),
          default_value: $definition->getDefaultValue(),
          constraints: $definition->getConstraints(),
        );
      }

    }
    return $context_definitions;
  }

  public function validateConfigurationValue($name, $value) {
    // Validate the configuration value against its context definition.
    $argument_definition = $this->getArgumentDefinition($name);
    if ($argument_definition) {
      $typed_data = $this->getTypedDataManager()->create($argument_definition->getDataDefinition(), $value, $name);
      return $typed_data->validate();
    }
    throw new PluginException("No context definition found for key: $name");
  }

  public function getConfigurationValue($name, $return_typed_data = FALSE) {
    // Get the configuration value for the given name.
    if (isset($this->configInstances[$name])) {
      return $return_typed_data ? $this->configInstances[$name]->getContextValue() : $this->configInstances[$name];
    }
    throw new PluginException("Configuration value not set for key: $name");
  }

  public function setConfigurationValue($name, $value, $skip_validation = FALSE) {
    // If isset in getArgumentDefinitions(), validate constraints.
    if (!$skip_validation) {
      $violations = $this->validateConfigurationValue($name, $value);
      if ($violations->count() > 0) {
        // If there are violations, throw an exception or handle them as needed.
        foreach ($violations as $violation) {
          throw new PluginException((string) $violation->getMessage());
        }
      }
    }
    if (isset($this->configInstances[$name])) {
      $this->configInstances[$name]->setValue($value);
    }
    else {
      $data_definition = $this->getArgumentDefinition($name)->getDataDefinition();
      $this->configInstances[$name] = $this->getTypedDataManager()->create($data_definition, $value, $name);
    }
    return $this;
  }


}
