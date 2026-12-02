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

## Call events

These fire from `ToolRunner::run()`, so one subscriber sees the calls of every
invoker that uses the runner. They report a call and cannot change it: an exception
thrown by a subscriber is logged and the call goes on.

### ToolCallStartedEvent

Dispatched at the start of `run()`, before the permission check, so denied calls are
seen too. The event exposes `getCallId()`, `getToolId()`, `getValues()` (as the caller
passed them), `getInvoker()`, `getAccount()` (the account access is checked for), and
`getContext()`.

### ToolCallFinishedEvent

Dispatched on every exit from `run()`, after the account switch-back. It has the
same `getCallId()` as its started event, and either `getInvocation()` or, when
`run()` threw, `getThrowable()`. A call denied before the tool was instantiated has an
invocation without a tool or resolved inputs. `getContext()` returns the same context
as the started event.

### Caller context

A caller can pass data about the call, such as its own ID for it, as the last
argument of `run()`. The runner passes it unchanged to both events and does not read
it, so it changes no input, access check or result. Pass plain values: an object or
a PHP reference in the context is shared with every subscriber and the caller. Key it
by your module name:

```php
$runner->run($tool_id, $values, invoker: $invoker, context: [
  'my_module' => ['request_id' => $request_id],
]);
```

The AI connector sets `['tool_ai_connector' => ['tool_call_id' => $id]]` when the
function call has an ID. This is usually the model's tool call ID, which a subscriber
can record as the OpenTelemetry attribute `gen_ai.tool.call.id`. ai_agents sets a
generated ID on the default information tools it runs itself, and that ID can repeat
within a run, so use `getCallId()` when you need a unique one. Without a context,
`getContext()` returns an empty array.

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
