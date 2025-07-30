<?php

declare(strict_types=1);

namespace Drupal\tool\TypedData\SchemaWidget;

use Drupal\Component\Plugin\PluginBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Form\SubformStateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\Core\TypedData\TypedDataInterface;
use Symfony\Component\Validator\ConstraintViolationInterface;

/**
 * Base class for data_type_form_widget plugins.
 */
abstract class TypedDataSchemaWidgetBase extends PluginBase implements TypedDataSchemaWidgetInterface {

  use StringTranslationTrait;

  /**
   * {@inheritdoc}
   */
  public function label(): string {
    // Cast the label to a string since it is a TranslatableMarkup object.
    return (string) $this->pluginDefinition['label'];
  }

  public static function isApplicable(DataDefinitionInterface $data_definition): bool {
    $reflection_class = new \ReflectionClass(get_called_class());
    $data_types = $reflection_class->getAttributes('Drupal\tool\Attribute\TypedDataSchemaWidget')[0]->getArguments()['data_types'] ?? [];
    // todo Decide if better to check subclass vs exact data_type match.
    return in_array($data_definition->getDataType(), $data_types, true);
  }


  public function validateElement(array $element, TypedDataInterface $data, SubformStateInterface $form_state) {
    // todo: come back to clone part.
//    $data = clone $data;
    $this->extractFormValues($data, $form_state);
    $violations = $data->validate();
    foreach ($violations as $violation) {
      $error_element = $this->errorElement($element, $violation, $form_state);
      $form_state->setError($error_element, $violation->getMessage());
    }

  }

  /**
   * {@inheritdoc}
   */
  public function errorElement(array $element, ConstraintViolationInterface $violation, FormStateInterface $form_state) {
    return $element['value'];
  }

}
