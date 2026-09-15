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
 * Stores a file reference as a string (stream wrapper URI or base64 data
 * URI) or numeric string (file ID). Used by tools that accept file inputs;
 * resolve via file_input.normalizer. Remote URLs are not accepted: fetching
 * a URL is a tool of its own (see the Tool Belt download tool).
 */
#[DataType(
  id: "file",
  label: new TranslatableMarkup("File"),
  description: new TranslatableMarkup("A file URI (e.g. public://…), file entity ID, or base64 data URI."),
)]
final class FileData extends StringData {

  /**
   * {@inheritdoc}
   */
  #[JsonSchema([
    'type' => 'string',
    'description' => 'File URI (e.g. public://…), file entity ID, or base64 data URI (data:<mediatype>;base64,…)',
  ])]
  public function getCastedValue() {
    return $this->getString();
  }

}
