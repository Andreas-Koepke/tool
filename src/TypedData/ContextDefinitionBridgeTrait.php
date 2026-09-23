<?php

namespace Drupal\tool\TypedData;

use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\Plugin\Context\ContextInterface;
use Drupal\Core\TypedData\DataDefinition;
use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\Core\TypedData\ListDataDefinitionInterface;
use Drupal\Core\TypedData\MapDataDefinition;

/**
 * Keeps a typed-data definition answering as a core context definition.
 *
 * The input and output definition families extend typed data but still
 * implement ContextDefinitionInterface, so the three internals that are
 * detached later keep working unchanged: Context storage in the typed inputs
 * and outputs traits (#3583018), ContextDefinitionNormalizer matching
 * (#3583018) and the ai module boundary (#3583019). DataDefinition already
 * provides most of that interface; this trait carries the rest, plus the two
 * behaviors the published schema depends on: author-only constraints, and a
 * data definition rebuilt the way ContextDefinition built it.
 *
 * @internal
 *   Removed together with the ContextDefinitionInterface parentage in
 *   https://git.drupalcode.org/project/tool/-/work_items/3583019.
 */
trait ContextDefinitionBridgeTrait {

  /**
   * Whether the definition is multivalue.
   *
   * @var bool
   */
  protected $isMultiple = FALSE;

  /**
   * The default value.
   *
   * @var mixed
   */
  protected $defaultValue;

  /**
   * Stores the context-style constructor arguments.
   *
   * Mirrors ContextDefinition::__construct(): label, description and required
   * go into the typed-data definition array, multiplicity and the default
   * value into their own properties, and constraints are added one at a time.
   *
   * @param string|\Stringable|null $label
   *   The label.
   * @param string|\Stringable|null $description
   *   The description.
   * @param bool $required
   *   Whether a value is required.
   * @param bool $multiple
   *   Whether the definition is multivalue.
   * @param mixed $default_value
   *   The default value.
   * @param array<string, mixed> $constraints
   *   Constraints keyed by constraint name.
   */
  protected function initializeBridge($label, $description, $required, $multiple, $default_value, array $constraints): void {
    $this->definition['label'] = $label;
    $this->definition['description'] = $description;
    $this->definition['required'] = $required;
    $this->isMultiple = $multiple;
    $this->defaultValue = $default_value;
    foreach ($constraints as $constraint_name => $options) {
      $this->addConstraint($constraint_name, $options);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function isMultiple() {
    return $this->isMultiple;
  }

  /**
   * {@inheritdoc}
   */
  public function setMultiple($multiple = TRUE) {
    $this->isMultiple = $multiple;
    return $this;
  }

  /**
   * {@inheritdoc}
   *
   * DataDefinition::setRequired() has no default for its parameter and
   * ContextDefinitionInterface::setRequired($required = TRUE) does; a class
   * that implements the interface while inheriting the parent's method is a
   * compile-time fatal, so the bridge carries a compatible one.
   */
  public function setRequired($required = TRUE) {
    $this->definition['required'] = $required;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getDefaultValue() {
    return $this->defaultValue;
  }

  /**
   * {@inheritdoc}
   */
  public function setDefaultValue($default_value) {
    $this->defaultValue = $default_value;
    return $this;
  }

  /**
   * {@inheritdoc}
   *
   * Returns only the constraints the tool author declared, as
   * ContextDefinition did. DataDefinition::getConstraints() would merge in
   * TypedDataManager::getDefaultConstraints() (PrimitiveType, NotNull on
   * required definitions, data-type constraints, AllowedValues), and the
   * normalizer iterates getConstraints() to build the published schema, so
   * inheriting that merge would change what every tool advertises. The
   * defaults still apply to validation: getDataDefinition() builds a fresh
   * core definition that merges them.
   */
  public function getConstraints() {
    return $this->definition['constraints'] ?? [];
  }

  /**
   * {@inheritdoc}
   *
   * ContextDefinition::getDataDefinition(), kept as a rebuild rather than
   * returning $this: Context::getContextData() creates typed data from this
   * result and validates against ITS constraints, which must keep carrying
   * the default constraints (see getConstraints()). The rebuild, and the
   * prototype-cache workaround it triggers, go away with the Context storage
   * in https://git.drupalcode.org/project/tool/-/work_items/3583018.
   */
  public function getDataDefinition() {
    if ($this->isMultiple()) {
      $definition = $this->getTypedDataManager()->createListDataDefinition($this->getDataType());
    }
    else {
      $definition = $this->getTypedDataManager()->createDataDefinition($this->getDataType());
    }

    if (!$definition) {
      throw new \Exception("The data type '{$this->getDataType()}' is invalid");
    }
    // The manager is typed as returning the interface, which has no setters;
    // every core definition class is a DataDefinition.
    assert($definition instanceof DataDefinition);
    // Core's NotNull validator treats an empty list or map as NULL, so a
    // required one would reject the [] and {} its JSON Schema allows. Only
    // the tool definition is required; presence is checked by
    // validateInputValue() and validateOutputs() instead.
    $is_collection = $definition instanceof ListDataDefinitionInterface || $definition instanceof MapDataDefinition;
    $definition->setLabel($this->getLabel())
      ->setDescription($this->getDescription())
      ->setRequired($this->isRequired() && !$is_collection);
    $constraints = $definition->getConstraints() + $this->getConstraints();
    $definition->setConstraints($constraints);
    return $this->completeDataDefinition($definition);
  }

  /**
   * Lets a structured definition finish the rebuilt data definition.
   *
   * The scalar, list and entity families need nothing more. The map family
   * copies its property definitions across; see MapDefinitionBase.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $definition
   *   The freshly built data definition.
   *
   * @return \Drupal\Core\TypedData\DataDefinitionInterface
   *   The completed data definition.
   */
  protected function completeDataDefinition(DataDefinitionInterface $definition): DataDefinitionInterface {
    return $definition;
  }

  /**
   * {@inheritdoc}
   *
   * Context matching is not used by the tool stack (#3583016). Rather than
   * guess at an answer, build the core definition this object stands in for
   * and let it decide, so a caller that does reach this gets today's result.
   */
  public function isSatisfiedBy(ContextInterface $context) {
    $definition = ContextDefinition::create($this->getDataType())
      ->setLabel($this->getLabel())
      ->setDescription($this->getDescription())
      ->setRequired($this->isRequired())
      ->setMultiple($this->isMultiple())
      ->setDefaultValue($this->getDefaultValue())
      ->setConstraints($this->getConstraints());
    return $definition->isSatisfiedBy($context);
  }

}
