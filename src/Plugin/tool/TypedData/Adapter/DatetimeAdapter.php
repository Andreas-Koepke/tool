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
 * Date and time input for datetime_iso8601 data types.
 *
 * A DateOnly input gets the date part alone. The submitted value is handed
 * on as an ISO 8601 string, with the offset of the timezone it was entered
 * in, and the input coercion re-emits it in the format the input declares
 * (#3583117).
 */
#[TypedDataAdapter(
  id: 'datetime',
  label: new TranslatableMarkup('Datetime'),
  description: new TranslatableMarkup('Date and time input for datetime data types.'),
)]
final class DatetimeAdapter extends TypedDataAdapterBase {

  /**
   * {@inheritdoc}
   */
  public static function isApplicable(DataDefinitionInterface $data_definition): bool {
    return $data_definition->getDataType() === 'datetime_iso8601';
  }

  /**
   * {@inheritdoc}
   */
  public function formElement(TypedDataInterface $data, array $element, SubformStateInterface $form_state): array {
    $form['value'] = [
      '#type' => 'datetime',
      '#title' => $data->getDataDefinition()->getLabel(),
      '#default_value' => $this->toDateTime($data),
      '#description' => $data->getDataDefinition()->getDescription(),
      '#required' => $data->getDataDefinition()->isRequired(),
      '#description_display' => 'after',
      '#disabled' => $data->getDataDefinition()->isReadOnly(),
    ];
    if (static::isDateOnly($data->getDataDefinition())) {
      $form['value']['#date_time_element'] = 'none';
    }
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function extractFormValues(TypedDataInterface $data, array &$form, FormStateInterface $form_state): void {
    // The element hands back a DrupalDateTime, or NULL when left empty.
    $value = $form_state->getValue('value');
    if (!$value instanceof DrupalDateTime) {
      $data->setValue(NULL);
      return;
    }
    $data->setValue($value->format(static::isDateOnly($data->getDataDefinition()) ? 'Y-m-d' : \DateTimeInterface::RFC3339));
  }

  /**
   * Checks whether the definition takes a date without a time.
   *
   * @param \Drupal\Core\TypedData\DataDefinitionInterface $data_definition
   *   The data definition.
   *
   * @return bool
   *   TRUE when the definition carries the DateOnly constraint.
   */
  private static function isDateOnly(DataDefinitionInterface $data_definition): bool {
    return array_key_exists('DateOnly', $data_definition->getConstraints());
  }

  /**
   * Converts the stored value to the element's default value.
   *
   * A date and time without an offset is stored in UTC, as the input
   * coercion and the datetime module store it; a date alone, with or without
   * the DateOnly constraint, is read in the timezone it is shown in, so it
   * stays on the same calendar day.
   *
   * @param \Drupal\Core\TypedData\TypedDataInterface $data
   *   The typed data holding an ISO 8601 string, or NULL.
   *
   * @return \Drupal\Core\Datetime\DrupalDateTime|null
   *   The date, or NULL when there is none or it cannot be parsed.
   */
  private function toDateTime(TypedDataInterface $data): ?DrupalDateTime {
    $value = $data->getValue();
    if (!is_string($value) || $value === '') {
      return NULL;
    }
    // A bare Y-m-d is a date even without the DateOnly constraint, as the
    // input coercion treats it.
    $is_date = static::isDateOnly($data->getDataDefinition()) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value);
    $date = new DrupalDateTime($value, $is_date ? NULL : 'UTC');
    return $date->hasErrors() ? NULL : $date;
  }

}
