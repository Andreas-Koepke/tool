# AI function calling

The Tool - AI Connector submodule (`tool_ai_connector`) exposes the tools registered
on your site to the [AI module](https://www.drupal.org/project/ai) through three
fixed function calls. Once enabled, AI agents, the AI assistant, and chat features
can find a tool, inspect its inputs, and run it, without every tool being sent to
the model as its own function.

!!! warning
    This submodule is experimental.

## Requirements and install

```bash
composer require drupal/ai
drush en tool_ai_connector
```

Requires the base `tool` module, the AI module (`ai:ai`), and core's Serialization
module (`drupal:serialization`), which Drush enables automatically.

## How it works

The connector registers exactly three AI functions, grouped under a **Tools API**
function group. The number of advertised functions stays constant no matter how many
Tool plugins are installed, so token usage does not grow with the tool catalogue and
the model does not have to pick from a long list of near-identical functions.

| Function | Purpose |
|---|---|
| `tool_discovery` | Search installed tools by keyword and get compact metadata for the matches. |
| `tool_planning` | Get a chosen tool's current input and output schemas. |
| `tool_execute` | Validate and run a chosen tool with the supplied arguments. |

A model uses them in order: discover, plan, execute.

```json
tool_discovery  { "keywords": "load article" }
tool_planning   { "tool_id": "entity_load", "known_inputs": { "entity_type": "node" } }
tool_execute    { "tool_id": "entity_load", "arguments": { "entity_type": "node", "id": 12 } }
```

### Discovery

`tool_discovery` takes:

- `keywords` (required): space-separated terms describing the capability the model
  needs. Matching is substring-based against tool IDs, labels, and descriptions, so
  short word stems match best (`transform` also matches `transformation`).
- `match`: `or` (default) or `and`, controlling whether any or every keyword must
  match.
- `operation`: an optional filter on the tool's declared operation (`explain`,
  `read`, `transform`, `trigger`, or `write`).
- `limit`: the maximum number of results, from 1 to 50 (default 10).

Results are ordered by label and contain only compact metadata (`id`, `label`,
`description`, `operation`, `destructive`, `provider`), not the input schema. Tools
whose `checkRequirements()` fails are left out, so the model only sees tools that are
configured to run. When nothing matches, the message tells the model to retry with
shorter stems, broader terms, or synonyms rather than conclude no tool exists.

### Planning

`tool_planning` takes the `tool_id` returned by discovery and, optionally,
`known_inputs`: values the model has already decided on. Known inputs are applied
before the schema is generated, so tools that refine dependent inputs (an entity type
narrowing the allowed bundles, for example) return the more specific schema. The
response carries the tool's metadata, an `input_schema`, and an `output_schema`.

### Execution

`tool_execute` takes the `tool_id` and an `arguments` object that satisfies the
planning response's `input_schema`. Execution follows the normal Tool API lifecycle:
input transforms, typed input validation, the access check, execution, and output
transforms, so a tool behaves the same whether it is run by an agent, by Drush, or by
PHP code.

## Response shapes

Every call returns a JSON object with `success`, `message`, and `tool_id`. Discovery
adds `tools`, planning adds `tool`, `input_schema`, and `output_schema`, and execution
adds `outputs`. Hints added by transform subscribers (for example how to use a
returned handle) are appended to the message.

A failed execution includes the current `input_schema` only when different arguments
could fix the failure: invalid, missing, or unknown inputs, and malformed or expired
entity handles. Access denials and runtime errors omit the schema so the model is not
invited to retry something that arguments cannot fix.

The readable text handed to the model is the same JSON, pretty printed.

## Complex inputs

When a tool declares a map input (a structured object), the connector normalizes it
into a nested object schema so the model receives the correct parameter shape rather
than an opaque value. This is handled through the AI module's tools property alter
hook.

## Handles at the boundary

When a tool returns an entity, exposing the raw entity to a language model is both
unsafe and unhelpful. The Tool module's [entity handle](../developers/entity-handles.md)
system swaps entities for opaque handles as values cross the invoker boundary, and
swaps them back when a later call passes a handle in. This keeps entity references
stable across a multi step agent conversation without leaking entity internals to the
model. The connector opts into this by creating tools with an invoker that carries
the `EntitiesAsHandles` capability.

## Restricting tools per agent

The AI Agents module lets you restrict the properties of any function an agent may
call. Because the three functions are fixed, those restrictions apply to the protocol
properties, and the useful one is `tool_id`:

- **Only allow certain values** on `tool_id` gives the agent an allowlist of tools.
  The allowed IDs are advertised to the model as an `enum`, and any other value is
  rejected before the tool runs.
- **Force value** (optionally with **Hide property**) pins the agent to a single tool.
  The model never has to choose a `tool_id`; both planning and execution resolve the
  pinned tool.

Restrictions on an individual tool's own inputs are not available through the fixed
functions, because those inputs are nested under `arguments` rather than being
function properties.

## Using the Tool API from PHP

The same discovery, planning, and execution operations are available to any PHP
caller through the `tool.api` service (`Drupal\tool\Tool\ToolApi`), independent of
the AI module. An MCP bridge or another remote connector can reuse it instead of
exposing one remote function per tool.

```php
$api = \Drupal::service('tool.api');
$invoker = new Invoker('my_bridge', InvokerCapability::EntitiesAsHandles);

$found = $api->discover('load article', 'and');
$plan = $api->plan('entity_load', ['entity_type' => 'node'], $invoker);
$tool = $api->createInstance('entity_load', $invoker);
$result = $api->execute($tool, ['entity_type' => 'node', 'id' => 12]);
```

Pass an `Invoker` with the `EntitiesAsHandles` capability whenever your values cross
a serialization boundary; see [Events](../developers/events.md) for how invokers and
capabilities work.

## Upgrading from per-tool functions

Earlier versions of the connector derived one AI function per tool, named
`tool__<plugin_id>` and registered under the plugin ID `tool:<plugin_id>`. Those
derived functions, and the `ToolPluginBase` and `ToolPluginDeriver` classes that
produced them, have been removed. To upgrade:

- Enable the three **Tools API** functions on each agent that previously used
  derived tool functions. An agent configuration that still names a `tool:<plugin_id>`
  function will fail loudly until it is updated; there is no automatic migration.
- Send tool inputs nested under `arguments` instead of as top-level properties:
  `{"tool_id": "numeric_input_tool", "arguments": {"number": 21}}`.
- Call `tool_planning` before `tool_execute` when a tool refines its inputs
  dynamically, so the model works from the current schema.
- Replace property restrictions that targeted an individual tool's inputs with a
  `tool_id` restriction, as described above.
- Custom code that instantiated `ToolPluginBase` directly should call the `tool.api`
  service, or the `tool:execute` function call, instead.
