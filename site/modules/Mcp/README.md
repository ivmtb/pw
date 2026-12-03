# MCP

Lets the people who use the site work on its content from an AI assistant such as Claude or
ChatGPT. An editor connects their assistant once, and can then ask things like *"Find last
week's articles about the conference"* or *"Draft an article from these notes and add this
photo"*. The assistant does this through the site's API, with that editor's own permissions.

Only content is exposed. Templates, fields and code are not.

## What the assistant can do

The developer chooses, per content type, which operations to allow: **find**, **get**,
**create**, **update** and **trash**. This is part of the site's schema, so it is versioned
and deployed with the code. Each operation is a separate tool with the real fields of that
content type, for example "Create Article" with title, summary, body, category and images.

To see what a content type exposes, open **Setup → Templates**, edit the template and open
the **MCP** tab. It shows whether the type is available to assistants, the tools it gets,
which roles can use each one, how each field is seen, and the code the developer changes to
adjust it. The tab is read-only: changes are made in the migration files, so they are
reviewed and deployed like the rest of the schema.

Safety rules:

- New pages are saved as **unpublished drafts**, unless the assistant is asked to publish and
  the user has publish permission.
- **Trash** moves pages to the trash, where an editor can restore them. Nothing is deleted
  permanently.
- Images and files can be added from public web addresses. Addresses inside your own network
  are refused.
- Every call is logged (Setup → Logs → abilities).

## Giving someone access

1. Give the user a role that includes the **mcp_use** permission and access to the content
   types they should work on. This is set in migration files by the developer.
2. In **Access → Users**, edit the user. Under **API key**, choose **Generate a key** and save.
   The key (`pwk_…`) is shown once, so copy it right away. Generating again replaces it, and
   **Revoke** removes it.
3. In the AI client, add an MCP server:
   - URL: `https://your-site/api/mcp/`
   - Header: `Authorization: Bearer pwk_…`

   For example, in Claude Code:

   ```bash
   claude mcp add --transport http my-site https://your-site/api/mcp/ \
     --header "Authorization: Bearer pwk_…"
   ```

## Settings

**Modules → Configure → MCP**

- **Server title**: the name shown in the AI client.
- **Instructions for the model**: house rules, for example the tone or language of articles.
- **Maximum file size** for files added by URL.

Developer documentation: `AGENTS.md`.
