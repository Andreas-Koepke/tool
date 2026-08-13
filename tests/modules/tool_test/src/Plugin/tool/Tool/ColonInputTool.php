<?php

declare(strict_types=1);

namespace Drupal\tool_test\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinition;

/**
 * A test tool with a colon-containing top-level input name.
 *
 * Connectors whose providers restrict property names advertise such names
 * escaped ('field:count' as 'field__colon__count'). Under the fixed
 * discovery/planning/execution protocol every tool input is nested inside
 * the connector's 'arguments' value, so escaped names must be unescaped
 * before they are matched against the declared input definitions.
 */
#[Tool(
  id: 'colon_input_tool',
  label: new TranslatableMarkup('Colon Input Tool'),
  description: new TranslatableMarkup('A test tool with a colon in a top-level input name.'),
  operation: ToolOperation::Transform,
  input_definitions: [
    'field:count' => new InputDefinition(
      data_type: 'integer',
      label: new TranslatableMarkup('Field count'),
      description: new TranslatableMarkup('A colon-containing top-level input.'),
    ),
  ],
  output_definitions: [
    'count' => new ContextDefinition(
      data_type: 'integer',
      label: new TranslatableMarkup('Count'),
      description: new TranslatableMarkup('The count that was received.'),
    ),
  ],
)]
final class ColonInputTool extends ToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    return ExecutableResult::success(
      new TranslatableMarkup('Colon input test executed.'),
      ['count' => $values['field:count']],
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    return $return_as_object ? AccessResult::allowed() : TRUE;
  }

}
