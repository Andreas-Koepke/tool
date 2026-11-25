<?php

declare(strict_types=1);

namespace Drupal\tool_test\Method;

use Drupal\tool\Attribute\ToolInput;
use Drupal\tool\Attribute\ToolMethod;
use Drupal\tool\Tool\Invoker;

/**
 * Declares the runner-filled invoker as an input. Not registered as a service.
 */
final class InvokerInputFixture {

  /**
   * Runs for whoever claims to call it.
   */
  #[ToolMethod(id: 'fixture.invoker_input', permission: 'access content')]
  public function run(#[ToolInput(data_type: 'string')] ?Invoker $invoker): void {
  }

}
