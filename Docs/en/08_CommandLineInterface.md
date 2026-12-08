Command Line Interface      {#cli}
====================

[TOC]

The depage-cms command line interface (`bin/depage`) provides maintenance and administration tasks that can be run outside the web interface. It is useful for:

- Updating the database schema after upgrades
- Managing projects programmatically
- Starting long-running processes like the websocket server or task runner
- Clearing caches and regenerating stylesheets

## Installation

The CLI tool is located at `bin/depage` in the installation root. It requires PHP with the CLI SAPI and the project's composer dependencies installed.

```bash
# from the installation root
php bin/depage help
```

## Global Options

These options can be used with any command, before or after the command name:

- `--dp-path=PATH` — Path to the depage-cms installation root. By default, it is looked up automatically, similar to how the web front controller does it. Use this when running the CLI from a different directory than the docroot.
- `--conf-url=URL` — URL which is used to select the configuration section for the command. Defaults to `/`, which matches the default configuration section.

## Configuration and `--conf-url`

The configuration of depage-cms lives in `conf/dpconf.php` (or the file set by the `DEPAGE_CONF` environment variable). The file is an array of configuration sections keyed by URL patterns, so a single file can describe the settings of every host, subdirectory and path pattern of an installation.

When a request comes in, the section that matches the request URL is used. In the CLI there is no request, so the URL is taken from the `--conf-url` option instead. This is how a command can be told which configuration section to use:

```bash
# start the websocket server with the configuration of the staging host
./bin/depage serve websocket --dp-path . --conf-url https://example.com
```

The patterns in the configuration file support:

| Pattern | Matches |
|---|---|
| `*` | any characters except `/` |
| `**` | any characters, including `/` |
| `?` | a single character except `/` |

The longest pattern wins, so a specific section overrides a general one. For example, with the default configuration file:

- `--conf-url /` matches the global `*` section, which holds the database credentials
- `--conf-url localhost/depage-cms/` matches the more specific `localhost/depage-cms/` section, which additionally sets the cache and graphics settings

If no `--conf-url` is given, `/` is used, which matches the `*` section and therefore the default configuration.

## Available Commands

### `updateschema`

Updates the database schema of the installation. This command should be run after updating depage-cms or when schema changes are required.

```bash
php bin/depage updateschema [options]
```

**Options:**

- `--project=NAME` — Only update this project instead of all of them
- `--xml-templates` — Also rewrite the XML templates of the projects (requires confirmation unless `--yes` is given)

**Examples:**

```bash
# Update all projects
php bin/depage updateschema

# Update only the "myproject" project
php bin/depage updateschema --project=myproject

# Update all projects and rewrite XML templates (unattended)
php bin/depage updateschema --xml-templates --yes
```

### `project`

Runs commands on individual projects. This command provides subcommands for common project operations.

```bash
php bin/depage project <subcommand> [project] [options]
```

**Subcommands:**

- `list` — Lists all projects in the installation
- `info <project>` — Shows details about a specific project including its path, languages, and templates
- `update <project>` — Updates the schema and syncs the file library for a project
- `css <project>` — Regenerates the colorscheme stylesheets for a project
- `cache <project>` — Clears the transform and xmldb caches for a project
- `library <project>` — Syncs the file library of a project

**Options:**

- `--xml-templates` — With `update`: also rewrite the XML templates

**Examples:**

```bash
# List all projects
php bin/depage project list

# Show information about a project
php bin/depage project info myproject

# Update a project's schema and sync its file library
php bin/depage project update myproject

# Regenerate colorscheme stylesheets
php bin/depage project css myproject

# Clear caches for a project
php bin/depage project cache myproject

# Sync file library
php bin/depage project library myproject

# Update with XML template rewriting (unattended)
php bin/depage project update myproject --xml-templates --yes
```

### `serve`

Starts one of the long-running processes of depage-cms. These processes are typically managed by a process supervisor (like systemd or supervisord) in production environments.

```bash
php bin/depage serve <process> [options]
```

**Processes:**

- `websocket` — Starts the websocket server for real-time updates
- `taskrunner` — Runs the queued tasks
- `scheduler` — Schedules recurring tasks
- `all` — Runs all three processes (output is interleaved)

**Examples:**

```bash
# Start the websocket server
php bin/depage serve websocket

# Start the task runner
php bin/depage serve taskrunner

# Start all processes
php bin/depage serve all

# Start the task runner with watch mode
php bin/depage serve taskrunner --watch
```

## Running from Different Directories

If you need to run the CLI from a directory other than the installation root, use the `--dp-path` option:

```bash
cd /some/other/directory
php /path/to/depage-cms/bin/depage --dp-path=/path/to/depage-cms project list
```

Both global options can also be combined, for example to start the websocket server with the configuration of a specific host:

```bash
./bin/depage serve websocket --dp-path . --conf-url https://example.com
```

## Exit Codes

- `0` — Success
- `1` — Error or failure

## See Also

- [Get Started](@ref get-started) — Introduction to depage-cms
- [Changelog](@ref changelog) — Version history and changes