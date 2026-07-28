<?php

declare(strict_types=1);

namespace Drupal\tool_test\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\Plugin\Context\EntityContextDefinition;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\ExecutableResult;
use Drupal\tool\Tool\ToolBase;
use Drupal\tool\Tool\ToolOperation;
use Drupal\user\Entity\User;

/**
 * A tool with mixed scalar and entity outputs for testing structured output.
 */
#[Tool(
  id: 'entity_output_tool',
  label: new TranslatableMarkup('Entity Output Tool'),
  description: new TranslatableMarkup('A test tool with both scalar and entity outputs.'),
  operation: ToolOperation::Read,
  output_definitions: [
    'count' => new ContextDefinition(
      data_type: 'integer',
      label: new TranslatableMarkup('Count'),
      description: new TranslatableMarkup('A scalar output.'),
    ),
    'owner' => new EntityContextDefinition(
      data_type: 'entity:user',
      label: new TranslatableMarkup('Owner'),
      description: new TranslatableMarkup('A user entity output.'),
    ),
  ],
)]
final class EntityOutputTool extends ToolBase {

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    $user = User::load(1) ?? User::create(['name' => 'test_entity_output_user', 'status' => 1]);
    return ExecutableResult::success(
      new TranslatableMarkup('Done.'),
      ['count' => 7, 'owner' => $user],
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    return $return_as_object ? AccessResult::allowed() : TRUE;
  }

}
