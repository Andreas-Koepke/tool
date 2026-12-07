<?php

declare(strict_types=1);

namespace Drupal\tool\Tool;

/**
 * What an invoker tells Tool API and the tool about a call.
 *
 * Some cases ask Tool API to apply a behavior at its boundary. Others only
 * inform the tool. Other modules define their own enums for behaviors they
 * subscribe to; Invoker::has() accepts any enum case.
 */
enum InvokerCapability {

  // Content entities cross the boundary as handle strings.
  case EntitiesAsHandles;

  // A person decided this exact call before it ran: they approved a prompt
  // bound to these arguments, or they ran the call themselves. Not set when
  // a call runs without a prompt because of an earlier, broader approval.
  // Tool API applies nothing for it; a tool reads it with Invoker::has(),
  // for example to treat the input as the person's own.
  case PersonApproved;

}
