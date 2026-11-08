<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\Tool\Invoker;

/**
 * Requires an invoker some calls lack. Not registered as a service.
 */
final class NonNullableInvokerFixture {

  /**
   * Runs only when an invoker was set.
   */
  #[ToolMethod(id: 'fixture.non_nullable_invoker', permission: 'access content')]
  public function run(Invoker $invoker): void {
  }

}
