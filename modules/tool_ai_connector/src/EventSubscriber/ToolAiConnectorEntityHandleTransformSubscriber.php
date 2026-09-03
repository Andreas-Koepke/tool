<?php

declare(strict_types=1);

namespace Drupal\tool_ai_connector\EventSubscriber;

use Drupal\tool\EventSubscriber\EntityHandleTransformSubscriberBase;
use Drupal\tool_ai_connector\ToolAiConnectorInvoker;

/**
 * Transforms content entities to and from handles for AI tool calls.
 */
final class ToolAiConnectorEntityHandleTransformSubscriber extends EntityHandleTransformSubscriberBase {

  /**
   * {@inheritdoc}
   */
  protected function getInvokerId(): string {
    return ToolAiConnectorInvoker::ID;
  }

}
