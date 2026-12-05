<?php

declare(strict_types=1);

namespace Drupal\tool_test\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\EntityOutputDefinition;

/**
 * A test tool that returns NULL for a nullable entity output.
 *
 * Under a handle invoker the entity output is advertised as a string, so
 * the handle definition must keep the nullable flag for the NULL that is
 * sent to match its schema (#3583120).
 */
#[Tool(
  id: 'nullable_entity_output_tool',
  label: new TranslatableMarkup('Nullable Entity Output Tool'),
  description: new TranslatableMarkup('A test tool that finds no node.'),
  operation: ToolOperation::Read,
  output_definitions: [
    'node' => new EntityOutputDefinition(
      data_type: 'entity:node',
      label: new TranslatableMarkup('Node'),
      description: new TranslatableMarkup('A node or null.'),
      required: FALSE,
      nullable: TRUE,
    ),
  ],
)]
final class NullableEntityOutputTool extends ToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    return ExecutableResult::success(
      new TranslatableMarkup('Nullable entity output tool executed.'),
      ['node' => NULL],
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    return $return_as_object ? AccessResult::allowed() : TRUE;
  }

}
