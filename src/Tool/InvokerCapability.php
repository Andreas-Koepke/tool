<?php

declare(strict_types=1);

namespace Drupal\tool\Tool;

/**
 * What an invoker declares at its boundary.
 *
 * A capability either asks Tool API to apply a behavior at the boundary, as
 * EntitiesAsHandles does, or states a fact about the invoker's callers that
 * tools can check, as Remote does. Other modules define their own enums for
 * behaviors they subscribe to; Invoker::has() accepts any enum case.
 */
enum InvokerCapability {

  // Content entities cross the boundary as handle strings.
  case EntitiesAsHandles;

  // The invoker relays calls from clients outside the site. The client, not
  // the site, picks the tool and its values and receives the result, as an
  // MCP client does through an MCP server. Every invoker that serves such
  // clients must set it. A tool that must not serve them checks
  // $this->getInvoker()?->has(InvokerCapability::Remote) in checkAccess(),
  // instead of keeping a list of invoker IDs.
  //
  // The invoker declares the capability; it does not authenticate the client.
  // Its absence does not prove that a call comes from inside the site: code
  // that calls a tool without an invoker, and an invoker that cannot tell
  // where its callers are, leave it unset.
  case Remote;

}
