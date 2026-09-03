<?php

declare(strict_types=1);

namespace Drupal\tool_test\EventSubscriber;

use Drupal\tool\EventSubscriber\EntityHandleTransformSubscriberBase;

/**
 * Test subscriber that transforms entity values to and from handles.
 */
final class TestEntityHandleTransformSubscriber extends EntityHandleTransformSubscriberBase {

  /**
   * The invoker ID this subscriber responds to.
   */
  const INVOKER_ID = 'complex_entity_handle_invoker';

  /**
   * {@inheritdoc}
   */
  protected function getInvokerId(): string {
    return self::INVOKER_ID;
  }

}
