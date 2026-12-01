# Events

The Tool module dispatches events so other modules can transform values and
definitions based on the invoker. This is how the same tool behaves differently for a
deterministic caller, an AI agent, and a remote MCP client without the tool's own
code changing.

## The invoker

An invoker identifies the context calling a tool. You set it when creating a tool, or
with `setInvoker()`:

```php
$tool = $this->toolManager->createInstance('greeting_tool', [], 'ai_agents');
```

Every transform event carries the invoker as an `Invoker` object, so a subscriber
can apply a transformation only for the callers it cares about, and leave direct
programmatic calls untouched:

```php
if ($event->getInvoker()?->id !== 'ai_agents') {
  return;
}
```

An invoker can also declare what it needs from Tool API. Pass enum cases as
capabilities and Tool API's built-in subscribers act on them:

```php
$tool = $this->toolManager->createInstance(
  'greeting_tool',
  [],
  new Invoker('ai_agents', InvokerCapability::EntitiesAsHandles),
);
```

Any enum case is accepted, so a module can define capabilities for its own
subscribers and check them with `$event->getInvoker()?->has(MyCapability::Case)`.

### Callers outside the site

An invoker that relays calls from clients outside the site passes
`InvokerCapability::Remote`. With such an invoker the client, not the site,
picks the tool and its values and receives the result, as an MCP client does
through an MCP server. Every invoker that serves such clients must set it:

```php
new Invoker('my_bridge', InvokerCapability::EntitiesAsHandles, InvokerCapability::Remote);
```

A tool that must not serve those clients, for example because it can start a
paid AI provider call or return content the site does not share yet, checks
the capability instead of a list of invoker IDs. A list allows or denies a new
invoker by accident, because the tool has never heard of its ID:

```php
protected function checkAccess(array $values, AccountInterface $account, bool $return_as_object = FALSE): bool|AccessResultInterface {
  $access = $this->getInvoker()?->has(InvokerCapability::Remote)
    ? AccessResult::forbidden('Not available to clients outside the site.')
    : AccessResult::allowed();
  $access->setCacheMaxAge(0);
  return $return_as_object ? $access : $access->isAllowed();
}
```

A method tool makes the same check in its access callback, which receives the
invoker (see [Access](tool-methods.md#access)).

The capability is a statement by the invoker, not proof of where a call comes
from:

- Its absence does not mean the caller is inside the site. Code that creates
  a tool without an invoker sets none, and `ToolRunner::run()` substitutes the
  plain ID `php`. A module that runs tools for remote clients without passing
  an invoker looks the same. A tool that must keep those calls out too needs
  a second rule, such as a permission check when the invoker is `NULL` or
  `php`.
- Tool API's own invokers do not set it. `drush` serves an operator with
  shell access. The AI connector cannot tell an agent run on the site from a
  module that hands the same function calls to remote clients.
- The check runs in `checkAccess()`, after the caller's values were set and
  validated. A `permission` cannot express it, because it is about the
  caller, not the account.

## Transform events

These fire around execution and change the values that flow in and out.

### ToolInputTransformEvent

Dispatched from `setInputValue()`, before the value is stored. Use it to convert an
incoming value for the current invoker, for example resolving a handle back into a
real entity. The event exposes `getInputName()`, `getValue()`, `setValue()`,
`getTool()`, and `getInvoker()`.

### ToolOutputTransformEvent

Dispatched per output value from `getFormattedResult()`, after execution. Use it to
convert an outgoing value for the invoker, for example encoding an entity as a handle
or reducing a large value for a language model. A subscriber can also attach hint
messages that travel with the formatted result.

The base class applies these only through `getFormattedResult()`. Call `getResult()`
instead when you want the raw, untransformed values.

## Definition normalize events

These change how a tool's definitions are serialized, rather than the runtime values.

- **ToolInputDefinitionNormalizeEvent** and **ToolOutputDefinitionNormalizeEvent**
  let subscribers adjust the normalized form of input and output definitions, for
  example when producing the JSON schema an AI function or MCP tool advertises.

## A built in subscriber

`RecursiveToolValueTransformSubscriber` walks nested structures (maps and lists) and
applies value transforms recursively, so a transform that applies to a scalar type
also applies when that type appears inside a map or list. This means an entity nested
several levels deep in a structured output is still swapped for a handle.

## Registering a subscriber

Register an event subscriber the standard Drupal way, tagged `event_subscriber` in
your module's `*.services.yml`, and subscribe to the event classes above from
`Drupal\tool\Event`.
