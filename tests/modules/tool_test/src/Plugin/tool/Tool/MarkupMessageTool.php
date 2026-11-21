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

/**
 * A test tool whose success message carries quotes, &, < and >.
 *
 * The message is HTML-safe, as the result contract requires: the characters
 * arrive through a placeholder and are escaped once. A consumer that renders
 * the message to plain text must hand them on as written, not escape them a
 * second time (#3583128).
 */
#[Tool(
  id: 'markup_message_tool',
  label: new TranslatableMarkup('Markup Message Tool'),
  description: new TranslatableMarkup('A test tool whose message contains characters HTML escapes.'),
  operation: ToolOperation::Read,
)]
final class MarkupMessageTool extends ToolBase {

  /**
   * The text the message carries, as the tool wrote it.
   */
  public const TEXT = 'Do not say "we" & <b>our site</b>.';

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    return ExecutableResult::success(new TranslatableMarkup('Rendered: @text', ['@text' => self::TEXT]));
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
    return $return_as_object ? AccessResult::allowed() : TRUE;
  }

}
