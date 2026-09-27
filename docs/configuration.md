# Configuration

The Tool module has no global settings form. Tools are plugins discovered from code,
so there is nothing to configure for the base module beyond permissions.

## Permissions

The module defines two permissions:

| Permission | Machine name | Grants |
|---|---|---|
| Administer tools | `administer tool` | Browsing tool definitions and executing tools through the Tool Explorer. |
| View tool information | `view tool information` | Browsing tool definitions in the Tool Explorer, without the execute forms. |

Both permissions are marked restricted. Grant `administer tool` only to trusted
roles: a tool that runs behind the Explorer executes with the permissions of the
acting user, and each tool's own access check still applies, but the Explorer is
an administrative surface that lists every tool on the site. `view tool
information` grants the read-only half - browsing definitions and schemas - for
roles that audit tools without running them.

!!! warning
    Executing a tool can read data, write data, or trigger processes depending on
    the tool's operation. Treat `administer tool` as an administrative permission.

## Access control

Each tool decides its own access in a `checkAccess()` method. When a tool runs, the
runtime calls `access()` against the acting account. `checkAccess()` is abstract,
so there is no default: a tool is only executable if its author implements the
method and explicitly grants access.

`access()` answers "may this account run this tool with the values currently set
on it", so it resolves and validates the inputs before it consults
`checkAccess()`. Invalid input, or a required input that is not set, is denied
with the generic reason `Tool input validation failed.`; the violations are not
carried into the access reason.

A denial therefore has two meanings that the result alone does not separate: the
account may not do this, or the arguments are wrong and can be corrected. Call
`validateInputs()` before `access()` and report its violations, otherwise an
argument problem is reported to the user, or to a model, as a permission
problem:

```php
$violations = $tool->validateInputs();
if ($violations->count() > 0) {
  // Correctable: tell the caller what to fix.
}
elseif (!$tool->access($account)) {
  // Not correctable: the account may not run this tool.
}
```

The Drush [`tool:run`](usage/drush.md) command runs as anonymous by default,
including when you pass `--uid=0`. For a tool that requires permissions, pass
`--uid` with the ID of an enabled account that has those permissions. The tool's
access checks and execution use that account. Pass `--uid=1` only when you
deliberately want superuser execution.

## Config schema for tool inputs

A tool that accepts configuration should ship a config schema entry keyed
`tool.plugin.<plugin_id>`. The [Tool Explorer](usage/tool-explorer.md) view page
checks whether this schema exists and, when it is missing, prints a suggested schema
built from the tool's input definitions. Copy that suggestion into
`config/schema/<module>.schema.yml` in the module that provides the tool.

The suggested schema marks the root mapping `FullyValidatable`, which makes Drupal
validate the stored values against their constraints. See
[Input and output definitions](developers/input-output-definitions.md) for how input
definitions map to schema.
