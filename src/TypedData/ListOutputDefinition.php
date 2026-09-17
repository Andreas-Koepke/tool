<?php

namespace Drupal\tool\TypedData;

use Drupal\Core\Plugin\Context\ContextDefinitionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines a list output definition.
 */
class ListOutputDefinition extends ListContextDefinition implements OutputDefinitionInterface {

  /**
   * Constructs a new output definition object.
   *
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The label of this output definition for the UI.
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $description
   *   The description of this output definition for the UI.
   * @param bool $required
   *   Whether the tool must set this output.
   * @param bool $multiple
   *   Whether the output is multivalue.
   * @param mixed $default_value
   *   The default value of this definition.
   * @param array<string, mixed> $constraints
   *   An array of constraints keyed by the constraint name and a value of an
   *   array constraint options or a NULL.
   * @param \Drupal\tool\TypedData\OutputDefinitionInterface|null $item_definition
   *   The definition for list items.
   */
  public function __construct(string|TranslatableMarkup $label, string|TranslatableMarkup $description, $required = TRUE, $multiple = FALSE, $default_value = NULL, array $constraints = [], ?OutputDefinitionInterface $item_definition = NULL) {
    parent::__construct('list', $label, $required, $multiple, $description, $default_value, $constraints, $item_definition);
  }

  /**
   * {@inheritdoc}
   *
   * Overridden because this class's constructor takes a label first and
   * fixes the data type, so the inherited factory cannot construct it. The
   * $data_type parameter is ignored.
   */
  public static function create($data_type = 'list') {
    return new static(
      new TranslatableMarkup('List output'),
      new TranslatableMarkup('A list output.'),
    );
  }

  /**
   * {@inheritdoc}
   *
   * The parameter type is inherited, so the output boundary is enforced at
   * runtime to match the constructor.
   */
  public function setItemDefinition(ContextDefinitionInterface $item_definition): static {
    if (!$item_definition instanceof OutputDefinitionInterface) {
      throw new \InvalidArgumentException('The item definition must be an instance of OutputDefinitionInterface.');
    }
    return parent::setItemDefinition($item_definition);
  }

  /**
   * {@inheritdoc}
   */
  public function getItemDefinition(): OutputDefinitionInterface {
    if (!$this->itemDefinition instanceof OutputDefinitionInterface) {
      return OutputDefinition::create('any');
    }
    return $this->itemDefinition;
  }

}
