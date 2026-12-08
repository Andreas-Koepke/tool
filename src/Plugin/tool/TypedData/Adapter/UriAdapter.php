<?php

declare(strict_types=1);

namespace Drupal\tool\Plugin\tool\TypedData\Adapter;

use Drupal\Core\Form\SubformStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\Core\TypedData\TypedDataInterface;
use Drupal\tool\TypedData\Adapter\TypedDataAdapterBase;
use Drupal\tool\Attribute\TypedDataAdapter;

/**
 * Textfield input for uri data types.
 *
 * Not a url element: that one accepts only http(s), ftp and feed URLs, while
 * a uri can be any value with a scheme, such as "internal:/node/1"
 * (#3583123). Typed data validation rejects a value without one.
 */
#[TypedDataAdapter(
  id: 'uri',
  label: new TranslatableMarkup('URI'),
  description: new TranslatableMarkup('Textfield input for uri data types.'),
)]
final class UriAdapter extends TypedDataAdapterBase {

  /**
   * {@inheritdoc}
   */
  public static function isApplicable(DataDefinitionInterface $data_definition): bool {
    return $data_definition->getDataType() === 'uri';
  }

  /**
   * {@inheritdoc}
   */
  public function formElement(TypedDataInterface $data, array $element, SubformStateInterface $form_state): array {
    $form['value'] = [
      '#type' => 'textfield',
      '#title' => $data->getDataDefinition()->getLabel(),
      '#default_value' => $data->getValue(),
      // A textfield allows 128 characters by default; match core's link widget.
      '#maxlength' => 2048,
      '#description' => $data->getDataDefinition()->getDescription(),
      '#required' => $data->getDataDefinition()->isRequired(),
      '#description_display' => 'after',
      '#disabled' => $data->getDataDefinition()->isReadOnly(),
    ];
    return $form;
  }

}
