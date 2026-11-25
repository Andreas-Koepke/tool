<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\Tool\Invoker;

/**
 * Takes the invoker twice. Not registered as a service.
 */
final class TwoInvokersFixture {

  /**
   * Compares the invoker with itself.
   */
  #[ToolMethod(id: 'fixture.two_invokers', permission: 'access content')]
  public function run(?Invoker $first, ?Invoker $second): void {
  }

}
