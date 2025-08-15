<?php

declare(strict_types=1);

namespace Drupal\tool;

use Drupal\Component\Plugin\Exception\PluginException;
use Drupal\Core\DependencyInjection\DependencySerializationTrait;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Form\SubformStateInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\Plugin\ContextAwarePluginTrait;
use Drupal\Core\TypedData\TypedData;
use Drupal\Core\TypedData\TypedDataTrait;
use Drupal\tool\Exception\InputException;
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
final class TypedInputs {

  use ContextAwarePluginTrait;
  use DependencySerializationTrait;
  use TypedDataTrait;

  const STORAGE_CONTEXT = 'context';
  const STORAGE_CONFIGURATION = 'config';
  const STORAGE_INPUT = 'input';

  protected array $inputDefinitions = [];

  protected array $storage = [];

  protected ?array $formWidgetInstances = null;

  /**
   * Constructs an InputHandler object.
   */
  public function __construct(
    private readonly TypedDataSchemaWidgetPluginManager $schemaWidgetManager,
  ) {}


  /**
   * Get the configuration in schema valid array.
   * @return void
   */
  public function getConfiguration() {
    $configuration = [];
    foreach (array_keys($this->getInputDefinitions()) as $name) {
      $configuration[$name] = $this->getConfigurationValue($name);
    }
    return $configuration;
  }

  /**
   * Set the schema valid configuration to configuration instances.
   *
   * todo: give example.
   *
   * @param array $configuration
   *
   * @return void
   */
  public function setConfiguration(array $configuration) {
    $default_values = $this->defaultConfiguration();
    foreach (array_keys($this->getInputDefinitions()) as $name) {
      // todo: decide what to do here and with default values.
      if (array_key_exists($name, $configuration)) {
        $this->setConfigurationValue($name, $configuration[$name], TRUE);
      }
      else {
        if (array_key_exists($name, $default_values)) {
          $this->setConfigurationValue($name, $default_values[$name], TRUE);
        }
      }
    }
  }

  public function defaultConfiguration() {
    $default_values = [];

    foreach ($this->getInputDefinitions() as $name => $definition) {
      $default_values[$name] = $definition->getDefaultValue();
    }
    return $default_values;
  }

  public function getExecutableValues() {
    foreach ($this->getInputDefinitions() as $name => $definition) {
      if ($definition->isLocked()) {
        $definition->setLocked(FALSE);
        // todo: test default value across all types(entity, field_definition, etc).
        $this->setInputValue($name, $definition->getDefaultValue());
        $definition->setLocked(TRUE);
      }
      elseif (isset($this->context[$name])) {
        $this->setInputValue($name, $this->getContextValue($name));
      }
      elseif($this->hasConfigurationValue($name)) {
        $this->setInputValue($name, $this->getConfigurationValue($name)->getValue());
      }
      else {
        $this->setInputValue($name, $definition->getDefaultValue());
      }
    }
    $violations = $this->validateInputs();
    if ($this->validateInputs()->count() > 0) {
      throw new InputException('Input values are not valid.');
    }
    return $this->getInputValues() ?? [];
  }

  public function getFormWidgetInstance($name) {
    if (!isset($this->formWidgetInstances[$name])) {
      $data_definition = $this->getInputDefinition($name)->getDataDefinition();
      $schema_widget_definition = $this->schemaWidgetManager->getDefinitionFromDataType($data_definition);
      // todo add formAlter behavior.
      $this->formWidgetInstances[$name] = $this->schemaWidgetManager->createInstance($schema_widget_definition['id']);
    }
    return $this->formWidgetInstances[$name];
  }
  public function getFormElement($name, $element, SubformStateInterface $subform_state) {
    $typed_data = $this->getTypedDataManager()->create($this->getInputDefinition($name)->getDataDefinition(), $value = NULL, $name);
    return $this->getFormWidgetInstance($name)->formElement($typed_data, $element, $subform_state);
  }

  public function setInputDefinitions(array $input_definitions): void {
    // Validate each input definition.
    foreach ($input_definitions as $name => $definition) {
      if (!$definition instanceof InputDefinitionInterface) {
        throw new \InvalidInputException(sprintf('Input definition for "%s" must implement InputDefinitionInterface.', $name));
      }
    }
    $this->inputDefinitions = $input_definitions;
  }

  /**
   * {@inheritdoc}
   *
   * @return \Drupal\tool\InputDefinitionInterface[]
   *   The array of input definitions, keyed by input name.
   */
  public function getInputDefinitions() {
    if (!isset($this->inputDefinitions)) {
      throw new \LogicException('Input definitions are not set. Set them using setInputDefinitions() before calling this method.');
    }

    return $this->inputDefinitions;
  }
  /**
   * {@inheritdoc}
   *
   * @return \Drupal\Core\Plugin\Context\ContextDefinitionInterface
   *   The definition against which the context value must validate.
   */
  public function getInputDefinition(string $name): ?InputDefinitionInterface {
    $inputs = $this->getInputDefinitions();
    if (isset($inputs[$name])) {
      return $inputs[$name];
    }
    throw new InputException(sprintf("The %s context is not a valid context.", $name));
  }
  /**
   * The data objects representing the input of this plugin.
   *
   * @var \Drupal\Core\Plugin\Context\ContextInterface[]
   */
  protected $input = [];

  /**
   * {@inheritdoc}
   */
  public function getInputs() {
    // Make sure all input objects are initialized.
    foreach ($this->getInputDefinitions() as $name => $definition) {
      $this->getInput($name);
    }
    return $this->storage[self::STORAGE_INPUT];
  }

  /**
   * {@inheritdoc}
   *
   * @return \Drupal\Core\Plugin\Context\ContextInterface
   *   The input object.
   */
  public function getInput($name) {
    // Check for a valid input value.
    if (!isset($this->storage[self::STORAGE_INPUT][$name])) {
      $this->storage[self::STORAGE_INPUT][$name] = new Context($this->getInputDefinition($name));
    }
    return $this->storage[self::STORAGE_INPUT][$name];
  }

  /**
   * {@inheritdoc}
   */
  public function setInput($name, ComponentContextInterface $input) {
    // Check that the input passed is an instance of our extended interface.
    if (!$input instanceof ContextInterface) {
      throw new InputException("Passed $name input must be an instance of \\Drupal\\Core\\Plugin\\Input\\ContextInterface");
    }
    $this->storage[self::STORAGE_INPUT][$name] = $input;
  }

  /**
   * {@inheritdoc}
   */
  public function getInputValues() {
    $values = [];
    foreach ($this->getInputDefinitions() as $name => $definition) {
      $values[$name] = isset($this->storage[self::STORAGE_INPUT][$name]) ? $this->storage[self::STORAGE_INPUT][$name]->getContextValue() : NULL;
    }
    return $values;
  }

  /**
   * {@inheritdoc}
   */
  public function getInputValue($name) {
    return $this->getInput($name)->getContextValue();
  }

  public function hasInputValue($name) {
    return isset($this->storage[self::STORAGE_INPUT][$name]) && $this->storage[self::STORAGE_INPUT][$name] instanceof ContextInterface;
  }

  /**
   * {@inheritdoc}
   */
  public function setInputValue($name, $value) {
    if ($this->getInputDefinition($name)->isLocked()) {
      throw new InputException(sprintf("The %s input is locked and cannot be changed.", $name));
    }
    $this->setInput($name, Context::createFromContext($this->getInput($name), $value));
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getInputMapping() {
    $configuration = $this instanceof ConfigurableInterface ? $this->getConfiguration() : $this->configuration;
    return $configuration['input_mapping'] ?? [];
  }

  /**
   * {@inheritdoc}
   */
  public function setInputMapping(array $input_mapping) {
    if ($this instanceof ConfigurableInterface) {
      $configuration = $this->getConfiguration();
      $configuration['input_mapping'] = array_filter($input_mapping);
      $this->setConfiguration($configuration);
    }
    else {
      $this->configuration['input_mapping'] = $input_mapping;
    }
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function validateInputs() {
    $violations = new ConstraintViolationList();
    // @todo Implement the Symfony Validator component to let the validator
    //   traverse and set property paths accordingly.
    //   See https://www.drupal.org/project/drupal/issues/3153847.
    foreach ($this->getInputs() as $name => $input) {
      // todo Test for entity:*
      if ($input->getContextData()->getDataDefinition()->getDataType() === 'entity') {
        if (!$input->getContextData()->getValue() instanceof ContentEntityInterface) {
          $violations->addAll($input->validate());
        }
      }
      else {
        $violations->addAll($input->validate());
      }
    }
    return $violations;
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheInputs() {
    $cache_inputs = [];
    // Applied inputs can affect the cache inputs when this plugin is
    // involved in caching, collect and return them.
    foreach ($this->getInputs() as $input) {
      /** @var \Drupal\Core\Cache\CacheableDependencyInterface $input */
      if ($input instanceof CacheableDependencyInterface) {
        $cache_inputs = Cache::mergeContexts($cache_inputs, $input->getCacheContexts());
      }
    }
    return $cache_inputs;
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheTags() {
    $tags = [];
    // Applied inputs can affect the cache tags when this plugin is
    // involved in caching, collect and return them.
    foreach ($this->getInputs() as $input) {
      /** @var \Drupal\Core\Cache\CacheableDependencyInterface $input */
      if ($input instanceof CacheableDependencyInterface) {
        $tags = Cache::mergeTags($tags, $input->getCacheTags());
      }
    }
    return $tags;
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheMaxAge() {
    $max_age = Cache::PERMANENT;
    // Applied inputs can affect the cache max age when this plugin is
    // involved in caching, collect and return them.
    foreach ($this->getInputs() as $input) {
      /** @var \Drupal\Core\Cache\CacheableDependencyInterface $input */
      if ($input instanceof CacheableDependencyInterface) {
        $max_age = Cache::mergeMaxAges($max_age, $input->getCacheMaxAge());
      }
    }
    return $max_age;
  }

  public function getContextDefinition($name) {
    $definitions = $this->getContextDefinitions();
    return $definitions[$name] ?? NULL;
  }

  public function getContextDefinitions() {
    return self::extractContextDefinitions($this->getInputDefinitions());
  }

  public static function extractContextDefinitions($input_definitions) {
    $context_definitions = [];
    foreach ($input_definitions as $name => $definition) {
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
    $input_definition = $this->getInputDefinition($name);
    if ($input_definition) {
      $typed_data = $this->getTypedDataManager()->create($input_definition->getDataDefinition(), $value, $name);
      return $typed_data->validate();
    }
    throw new PluginException("No context definition found for key: $name");
  }

  public function getConfigurationValue($name, $return_typed_data = FALSE) {
    // Get the configuration value for the given name.
    if (isset($this->storage[self::STORAGE_CONFIGURATION][$name])) {
      return $return_typed_data ? $this->storage[self::STORAGE_CONFIGURATION][$name]->getContextValue() : $this->storage[self::STORAGE_CONFIGURATION][$name];
    }
    throw new PluginException("Configuration value not set for key: $name");
  }

  public function setConfigurationValue($name, $value, $skip_validation = FALSE) {
    // If isset in getInputDefinitions(), validate constraints.
    if (!$skip_validation) {
      $violations = $this->validateConfigurationValue($name, $value);
      if ($violations->count() > 0) {
        // If there are violations, throw an exception or handle them as needed.
        foreach ($violations as $violation) {
          throw new PluginException((string) $violation->getMessage());
        }
      }
    }
    if (isset($this->storage[self::STORAGE_CONFIGURATION][$name])) {
      $this->storage[self::STORAGE_CONFIGURATION][$name]->setValue($value);
    }
    else {
      $data_definition = $this->getInputDefinition($name)->getDataDefinition();
      $this->storage[self::STORAGE_CONFIGURATION][$name] = $this->getTypedDataManager()->create($data_definition, $value, $name);
    }
    return $this;
  }

  public function hasConfigurationValue($name) {
    return isset($this->storage[self::STORAGE_CONFIGURATION][$name]) && $this->storage[self::STORAGE_CONFIGURATION][$name] instanceof TypedData;
  }

  public function getPluginDefinition() {
    // TODO: Implement getPluginDefinition() method.
  }
}
