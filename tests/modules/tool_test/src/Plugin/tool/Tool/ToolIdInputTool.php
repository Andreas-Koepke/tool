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
 * A test tool whose input name collides with a connector protocol property.
 *
 * The fixed tool_execute function reserves 'tool_id' (and 'arguments') as
 * protocol property names. A tool input with the same name can only be
 * supplied through the nested arguments object, and reading it back through
 * the function call shadows the protocol value.
 */
#[Tool(
  id: 'tool_id_input_tool',
  label: new TranslatableMarkup('Tool ID Input Tool'),
  description: new TranslatableMarkup('A test tool with an input named tool_id.'),
  operation: ToolOperation::Transform,
  input_definitions: [
    'tool_id' => new InputDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Tool ID'),
      description: new TranslatableMarkup('An input that shares its name with the protocol property.'),
    ),
  ],
  output_definitions: [
    'echoed' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Echoed'),
      description: new TranslatableMarkup('The tool_id input value that was received.'),
    ),
  ],
)]
final class ToolIdInputTool extends ToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    return ExecutableResult::success(
      new TranslatableMarkup('Tool ID input test executed.'),
      ['echoed' => $values['tool_id']],
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    return $return_as_object ? AccessResult::allowed() : TRUE;
  }

}
