# Drush commands

The base Tool module ships four Drush commands for working with tools from the
command line. They need no submodule.

## tool:list

List every registered tool.

```bash
drush tool:list
```

Aliases: `tools`, `tlist`.

Options:

- `--format`: `table` (default) or `markdown`. Markdown prints full descriptions.
- `--operation`: filter by operation. One of `explain`, `read`, `transform`,
  `trigger`, `write`.

```bash
# Only read-only tools, as markdown.
drush tool:list --operation=read --format=markdown
```

## tool:search

Search tools by keyword against their label, ID, and description.

```bash
drush tool:search "email send"
```

Aliases: `tsearch`.

Options:

- `--match`: `or` (default, match any keyword) or `and` (match all keywords).
- `--format`: `table` (default) or `markdown`.
- `--operation`: filter by operation, as above.

```bash
drush tool:search "email send" --match=and
```

## tool:info

Show the full definition of one tool: its operation, flags, and input and output
definitions.

```bash
drush tool:info send_email
```

Aliases: `tinfo`.

Options:

- `--format`: `table` (default), `markdown`, or `json`.

The `json` format is useful for feeding a tool definition into other tooling.

## tool:run

Execute a tool with the inputs you provide.

```bash
drush tool:run send_email --input='{"recipient":"test@example.com","subject":"Test","message":"Hello"}'
```

Aliases: `trun`.

Options:

- `--input`: input values, either as a JSON object or as `key=value` pairs. Repeat
  the flag for multiple `key=value` inputs.
- `--json`: print the result as JSON.
- `--uid`: run as the given user ID. Defaults to `1`. The tool's access check runs
  against this account.

```bash
# key=value inputs, run as user 2.
drush tool:run send_email --uid=2 \
  --input=recipient=test@example.com \
  --input=subject=Test \
  --input=message=Hello
```

Because `tool:run` executes real actions, run it deliberately, especially for tools
whose operation is `write` or `trigger`.
