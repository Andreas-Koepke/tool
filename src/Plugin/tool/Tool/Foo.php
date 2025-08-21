<?php

declare(strict_types=1);

namespace Drupal\tool\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\ExecutableResult;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\Tool\ToolBase;

/**
 * Plugin implementation of the tool.
 */
#[Tool(
  id: 'foo',
  label: new TranslatableMarkup('Foo'),
  description: new TranslatableMarkup('Foo description.'),
  input_definitions: [
    'bar' => new InputDefinition(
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
class Foo extends ToolBase {

  protected function doExecute(array $values): ExecutableResult {
    ['bar' => $bar] = $values;
    return ExecutableResult::success($this->t('Foo executed with bar: @bar', ['@bar' => $bar]));
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, ?AccountInterface $account = NULL, $return_as_object = FALSE): bool|AccessResultInterface {
    return $return_as_object ? AccessResult::allowed() : AccessResult::allowed()->isAllowed();
  }

}
