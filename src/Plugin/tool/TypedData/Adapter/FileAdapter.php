<?php

declare(strict_types=1);

namespace Drupal\tool\Plugin\tool\TypedData\Adapter;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Form\SubformStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\Core\TypedData\TypedDataInterface;
use Drupal\file\FileInterface;
use Drupal\tool\Attribute\TypedDataAdapter;
use Drupal\tool\TypedData\Adapter\TypedDataAdapterBase;

/**
 * Plugin implementation for file input (URI, file ID, or data URI).
 *
 * Provides a textfield for Drupal file URIs, file entity IDs, or base64
 * data URIs. Tools should use the file_input.normalizer service to resolve
 * and validate the value before use.
 */
#[TypedDataAdapter(
  id: 'file',
  label: new TranslatableMarkup('File'),
  description: new TranslatableMarkup('File input: Drupal URI (public://, private://), file entity ID, or base64 data URI.'),
)]
final class FileAdapter extends TypedDataAdapterBase {

  /**
   * {@inheritdoc}
   */
  public static function isApplicable(DataDefinitionInterface $data_definition): bool {
    return $data_definition->getDataType() === 'file';
  }

  /**
   * {@inheritdoc}
   */
  public function formElement(TypedDataInterface $data, array $element, SubformStateInterface $form_state): array {
    $value = $data->getValue();
    if ($value instanceof FileInterface) {
      $value = $value->getFileUri();
    }
    $element['value'] = [
      '#type' => 'textfield',
      '#title' => $data->getDataDefinition()->getLabel(),
      '#default_value' => $value,
      '#description' => $data->getDataDefinition()->getDescription() ?? $this->t('A Drupal file URI (e.g. public://file.pdf), a numeric file entity ID, or a base64 data URI.'),
      '#required' => $data->getDataDefinition()->isRequired(),
      '#description_display' => 'after',
      '#disabled' => $data->getDataDefinition()->isReadOnly(),
    ];
    return $element;
  }

  /**
   * {@inheritdoc}
   */
  public function extractFormValues(TypedDataInterface $data, array &$form, FormStateInterface $form_state): void {
    $value = $form_state->getValue('value');
    if ($value === '' || $value === NULL) {
      $data->setValue(NULL);
      return;
    }
    // Always a string, as the data type declares: a file entity ID stays a
    // numeric string for the normalizer to check.
    $data->setValue(trim((string) $value));
  }

}
