<?php

declare(strict_types=1);

namespace Drupal\tool\Plugin\tool\TypedData\Adapter;

use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Form\SubformStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\Core\TypedData\TypedDataInterface;
use Drupal\tool\TypedData\Adapter\TypedDataAdapterBase;
use Drupal\tool\Attribute\TypedDataAdapter;

/**
 * Date and time input for timestamp data types.
 *
 * The submitted date is handed on as a Unix timestamp (#3583123).
 */
#[TypedDataAdapter(
  id: 'timestamp',
  label: new TranslatableMarkup('Timestamp'),
  description: new TranslatableMarkup('Date and time input for timestamp data types.'),
)]
final class TimestampAdapter extends TypedDataAdapterBase {

  /**
   * {@inheritdoc}
   */
  public static function isApplicable(DataDefinitionInterface $data_definition): bool {
    return $data_definition->getDataType() === 'timestamp';
  }

  /**
   * {@inheritdoc}
   */
  public function formElement(TypedDataInterface $data, array $element, SubformStateInterface $form_state): array {
    $value = $data->getValue();
    $form['value'] = [
      '#type' => 'datetime',
      '#title' => $data->getDataDefinition()->getLabel(),
      '#default_value' => is_numeric($value) ? DrupalDateTime::createFromTimestamp((int) $value) : NULL,
      '#description' => $data->getDataDefinition()->getDescription(),
      '#required' => $data->getDataDefinition()->isRequired(),
      '#description_display' => 'after',
      '#disabled' => $data->getDataDefinition()->isReadOnly(),
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function extractFormValues(TypedDataInterface $data, array &$form, FormStateInterface $form_state): void {
    // The element hands back a DrupalDateTime, or NULL when left empty.
    $value = $form_state->getValue('value');
    $data->setValue($value instanceof DrupalDateTime ? $value->getTimestamp() : NULL);
  }

}
