# Tool AI Connector

The Tool AI Connector exposes the Tool API to AI function-calling consumers
through three fixed functions. The number of advertised AI functions therefore
does not grow when additional Tool plugins are installed.

1. Call `tool_discovery` with keywords describing the required capability.
   The response contains compact Tool metadata, including the plugin ID and
   operation type.
2. Call `tool_planning` with a discovered `tool_id`. Optionally provide
   `known_inputs`; these are applied before schema generation so input
   definition refiners can return a more specific schema.
3. Call `tool_execute` with the same `tool_id` and an `arguments` object that
   satisfies the planning response's `input_schema`.

All calls return a structured response containing `success`, `message`, and
`tool_id`. Discovery adds `tools`, planning adds `tool`, `input_schema`, and
`output_schema`, and execution adds `outputs`. A failed execution also returns
the current `input_schema` when different arguments could fix the failure
(invalid or unknown inputs, a value that cannot be stored, or a bad entity
handle). Access
denials and runtime errors omit it, so the caller is not invited to retry
something that arguments cannot fix.

The underlying `tool.api` service is independent of the AI plugin layer so MCP
bridges and other invokers can reuse the same discovery, planning, and execution
semantics without exposing one remote function per Tool plugin.
