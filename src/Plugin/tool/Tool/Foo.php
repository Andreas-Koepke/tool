<?php

declare(strict_types=1);

namespace Drupal\tool\Plugin\tool\Tool;

use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\ArgumentDefinition;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\Tool\ToolBase;

/**
 * Plugin implementation of the tool.
 */
#[Tool(
  id: 'foo',
  label: new TranslatableMarkup('Foo'),
  description: new TranslatableMarkup('Foo description.'),
  argument_definitions: [
    'bar' => new ArgumentDefinition(
      data_type: 'string',
      label: new TranslatableMarkup("Bar"),
      description: new TranslatableMarkup("The bar of the message."),
      constraints: [
        'Choice' => [
          'choices' => ['foo', 'bar', 'baz'],
          'message' => new TranslatableMarkup('The value must be one of: @choices.', ['@choices' => 'foo, bar, baz']),
        ],
      ],
    ),
  ],
)]
final class Foo extends ToolBase {

  protected function doExecute($bar) {

  }

}
