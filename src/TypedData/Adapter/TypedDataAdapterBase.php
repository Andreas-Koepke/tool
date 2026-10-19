<?php

declare(strict_types=1);

namespace Drupal\tool\TypedData\Adapter;

use Drupal\Component\Plugin\PluginBase;
use Drupal\Core\DependencyInjection\DependencySerializationTrait;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Form\SubformStateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\Core\TypedData\TypedDataInterface;
use Symfony\Component\Validator\ConstraintViolationInterface;

/**
 * Base class for data_type_adapter plugins.
 */
abstract class TypedDataAdapterBase extends PluginBase implements TypedDataAdapterInterface {

  use DependencySerializationTrait;
  use StringTranslationTrait;

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    // Cast the label to a string since it is a TranslatableMarkup object.
    return (string) $this->pluginDefinition['label'];
  }

  /**
   * {@inheritdoc}
   */
  public function extractValue(DataDefinitionInterface $definition, array $element, mixed $submitted): mixed {
    // An empty string is how a single input spells "nothing". Casts between
    // types are the host's, done once where it hands the values on
    // (#3583054).
    return $submitted === '' ? NULL : $submitted;
  }

  /**
   * {@inheritdoc}
   */
  public function errorElement(array $element, ConstraintViolationInterface $violation): array {
    return $element;
  }

  /**
   * Carries a definition's label, description and flags onto an element.
   *
   * Properties the host already set on the element win.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $definition
   *   The definition.
   * @param array $element
   *   The element so far.
   *
   * @return array
   *   The element, described.
   */
  protected function describeElement(DataDefinitionInterface $definition, array $element): array {
    return $element + [
      '#title' => $definition->getLabel(),
      '#description' => $definition->getDescription(),
      '#description_display' => 'after',
      '#required' => $definition->isRequired(),
      '#disabled' => $definition->isReadOnly(),
    ];
  }

  /**
   * Returns the #maxlength a Length constraint on the definition calls for.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $definition
   *   The definition.
   *
   * @return array
   *   The property to add to a text input, or nothing.
   */
  protected function lengthProperties(DataDefinitionInterface $definition): array {
    $length = $definition->getConstraints()['Length'] ?? NULL;
    // The constraint's default option is its maximum.
    $max = is_array($length) ? ($length['max'] ?? NULL) : $length;
    return is_numeric($max) ? ['#maxlength' => (int) $max] : [];
  }

  /**
   * Returns the #min and #max a Range constraint on the definition calls for.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $definition
   *   The definition.
   *
   * @return array
   *   The properties to add to a number input, or nothing.
   */
  protected function rangeProperties(DataDefinitionInterface $definition): array {
    $range = $definition->getConstraints()['Range'] ?? NULL;
    if (!is_array($range)) {
      return [];
    }
    $properties = [];
    foreach (['min', 'max'] as $bound) {
      if (is_numeric($range[$bound] ?? NULL)) {
        $properties['#' . $bound] = $range[$bound];
      }
    }
    return $properties;
  }

  /**
   * {@inheritdoc}
   */
  public function formElement(TypedDataInterface $data, array $element, SubformStateInterface $form_state): array {
    @trigger_error(sprintf('%s::formElement() is deprecated in tool:1.0.0-beta12 and is removed from tool:1.0.0-rc1. Use buildElement() instead. See https://git.drupalcode.org/project/tool/-/work_items/3583052', static::class), E_USER_DEPRECATED);
    $element['value'] = $this->buildElement($data->getDataDefinition(), $data->getValue(), $element['value'] ?? []);
    return $element;
  }

  /**
   * {@inheritdoc}
   */
  public function extractFormValues(TypedDataInterface $data, array &$form, FormStateInterface $form_state): void {
    @trigger_error(sprintf('%s::extractFormValues() is deprecated in tool:1.0.0-beta12 and is removed from tool:1.0.0-rc1. Use extractValue() instead. See https://git.drupalcode.org/project/tool/-/work_items/3583052', static::class), E_USER_DEPRECATED);
    $data->setValue($this->extractValue($data->getDataDefinition(), $form['value'] ?? [], $form_state->getValue('value')));
  }

  /**
   * Extracts an element's values into typed data and flags its violations.
   *
   * @param array $element
   *   The element, as formElement() built it.
   * @param \Drupal\Core\TypedData\TypedDataInterface $data
   *   The typed data to fill.
   * @param \Drupal\Core\Form\SubformStateInterface $form_state
   *   The subform state of the element.
   *
   * @deprecated in tool:1.0.0-beta12 and is removed from tool:1.0.0-rc1.
   *   Hosts validate the value extractValue() returns against the definition
   *   and flag errorElement() themselves.
   * @see https://www.drupal.org/project/tool/issues/3583052
   */
  public function validateElement(array $element, TypedDataInterface $data, SubformStateInterface $form_state) {
    @trigger_error(sprintf('%s::validateElement() is deprecated in tool:1.0.0-beta12 and is removed from tool:1.0.0-rc1. Validate the value extractValue() returns and flag errorElement() instead. See https://git.drupalcode.org/project/tool/-/work_items/3583052', static::class), E_USER_DEPRECATED);
    $this->extractFormValues($data, $element, $form_state);
    foreach ($data->validate() as $violation) {
      $form_state->setError($this->errorElement($element['value'] ?? $element, $violation), $violation->getMessage());
    }
  }

  /**
   * {@inheritdoc}
   */
  public function setDataFromConfiguration(TypedDataInterface $data, array $configuration): void {
    // Default: just set the value as-is from configuration.
    if (isset($configuration['value'])) {
      $data->setValue($configuration['value']);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getConfigurationFromData(TypedDataInterface $data): array {
    // Default: just return the value as-is.
    return ['value' => $data->getValue()];
  }

  /**
   * {@inheritdoc}
   */
  public function getSchemaDefinition(DataDefinitionInterface $data_definition): array {
    $schema = [
      'type' => $data_definition->getDataType(),
    ];

    $label = $data_definition->getLabel();
    if ($label) {
      $schema['label'] = (string) $label;
    }

    // All config values are optional since tools can receive runtime values.
    // This allows partial configuration with runtime-provided values.
    $schema['nullable'] = TRUE;

    // Map TypedData constraints to config schema constraints.
    // Skip NotNull constraint since all config values are optional.
    $typed_data_constraints = $data_definition->getConstraints();
    if (!empty($typed_data_constraints)) {
      foreach ($typed_data_constraints as $constraint_name => $constraint_options) {
        // Skip NotNull - all config values are optional.
        if ($constraint_name !== 'NotNull') {
          $schema['constraints'][$constraint_name] = $constraint_options ?: [];
        }
      }
    }

    return $schema;
  }

}
