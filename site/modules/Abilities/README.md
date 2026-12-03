# Abilities

Defines the actions this site offers to apps and AI clients. An action is written once and is
then available everywhere:

- in PHP, for other modules;
- over REST, at `/api/abilities/…`;
- in the API docs at `/api/openapi/ui/`;
- as MCP tools, so Claude, ChatGPT and similar clients can use it (with the **Mcp** module).

Each ability has a name, a description, the input it expects, a permission and the code that
runs. The module checks the permission, validates the input and logs each call before the
code runs.

## Adding an ability

Create a PHP file in `site/abilities/`, or in the `abilities/` folder of a site module. The file
name becomes the ability's name: `site/abilities/contact-request.php` is
`site/contact-request`. `site/modules/Blueprint/abilities/find-items.php` is a working example.

Developer details are in `AGENTS.md` (file format, run pipeline, REST) and `API.md` (PHP API).

## Settings

**Modules → Configure → Abilities**

- **Log ability calls**: writes a line per call to the `abilities` log (Setup → Logs). Input
  values are never logged.
- **Registered abilities**: lists every ability and the file it comes from.

## Requirements

ProcessWire 3.0.200+, PHP 8.2+, and the Auth and ApiRouter modules.
