<?php

declare(strict_types=1);

namespace Drupal\tool\Plugin\DataType;

use Drupal\Core\Serialization\Attribute\JsonSchema;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TypedData\Attribute\DataType;
use Drupal\Core\TypedData\Plugin\DataType\StringData;

/**
 * The file input data type.
 *
 * The value is always a string: a stream wrapper URI, a base64 data URI,
 * or a file entity ID given as a numeric string. Used by tools that accept
 * file inputs; resolve via file_input.normalizer. Remote URLs are not
 * accepted: fetching a URL belongs in a dedicated download tool where
 * scheme and host restrictions can be enforced.
 */
#[DataType(
  id: "file",
  label: new TranslatableMarkup("File"),
  description: new TranslatableMarkup('A file reference string: stream wrapper URI (e.g. public://…), numeric file entity ID (e.g. "42"), or base64 data URI.'),
)]
final class FileData extends StringData {

  /**
   * {@inheritdoc}
   */
  #[JsonSchema([
    'type' => 'string',
    'description' => 'A file reference string: stream wrapper URI (e.g. public://…), numeric file entity ID (e.g. "42"), or base64 data URI (data:<mediatype>;base64,…)',
  ])]
  public function getCastedValue() {
    return $this->getString();
  }

}
