<?php

declare(strict_types=1);

namespace Drupal\tool_ai_connector;

use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tool\FailureCategory;
use Drupal\tool\Tool\ToolDefinition;
use Drupal\tool\Tool\ToolInterface;
use Drupal\tool\Tool\ToolOperation;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Builds stand-in tool instances for tool IDs that do not resolve.
 *
 * The stand-in is built here rather than through the Tool plugin manager
 * precisely because there is no plugin definition to build it from.
 *
 * @see \Drupal\tool_ai_connector\UnresolvedTool
 */
final class UnresolvedToolFactory {

  /**
   * Constructs the unresolved tool factory.
   *
   * The arguments are the services ToolBase requires; UnresolvedTool needs none
   * of its own.
   */
  public function __construct(
    private readonly AccountInterface $currentUser,
    private readonly EventDispatcherInterface $eventDispatcher,
    private readonly LoggerChannelInterface $logger,
  ) {
  }

  /**
   * Creates a stand-in tool carrying a failure result.
   *
   * @param string $tool_id
   *   The tool ID that could not be resolved. Kept as the plugin ID of the
   *   stand-in so logs and result reads name the tool the caller asked for.
   * @param string $message
   *   The reason the tool could not be resolved.
   * @param \Drupal\tool\FailureCategory $category
   *   (optional) The failure category recorded on the result. Defaults to
   *   Input: a tool ID that does not resolve, or an arguments value of the
   *   wrong shape, is fixed by the caller sending different arguments.
   *
   * @return \Drupal\tool\Tool\ToolInterface
   *   A tool instance whose result is a failure reporting the message.
   */
  public function create(string $tool_id, string $message, FailureCategory $category = FailureCategory::Input): ToolInterface {
    $tool = new UnresolvedTool(
      [],
      $tool_id,
      new ToolDefinition([
        'id' => $tool_id,
        'class' => UnresolvedTool::class,
        'label' => new TranslatableMarkup('Unresolved tool'),
        'description' => new TranslatableMarkup('A tool ID that could not be resolved to a Tool plugin.'),
        'operation' => ToolOperation::Explain,
      ]),
      $this->currentUser,
      $this->eventDispatcher,
      $this->logger,
    );
    return $tool->setFailureResult(new TranslatableMarkup('@message', ['@message' => $message]), $category);
  }

}
