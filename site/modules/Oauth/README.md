# OAuth

Lets AI apps that sign in with OAuth (Claude.ai and ChatGPT connectors, and others) connect to
this site's MCP servers: the application's (`/api/mcp/`) and each website's
(`/api/cms/mcp/{site}/`). Optional: without it, connections use personal API keys.

## Install

Modules → Refresh → Install **OAuth**. It needs the Auth, ApiRouter, Mcp and Framework modules,
`OFFICE_URL` and/or `CMS_URL` in `.env` (the consent screens live in those apps) and HTTPS.

## Connecting an app

In the AI app, add a connector with the MCP server's URL, e.g.
`https://core.example.com/api/cms/mcp/acme/`. The app opens a browser window: log in to the
CMS (or Office), check what it asks for, and click **Allow**. Everything the app does is
recorded as you.

Only accounts allowed to use that MCP server can allow a connection.

## Disconnecting

`GET /api/oauth/connections/` lists your connected apps; `DELETE /api/oauth/connections/{id}/`
disconnects one. Removing the person's access (roles) also stops the app.
