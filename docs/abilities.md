# Abilities API (AI / MCP)

The plugin provides its functions as abilities via the Abilities API of WordPress
(available since WordPress 6.9). AI agents can use them to manage external files in
the media library, e.g., via the MCP Adapter of WordPress.

All abilities

* use the prefix `external-files-in-media-library/`
* are assigned to the category `efml`
* are available via REST API (`show_in_rest`) and marked as public for the MCP Adapter
* return a `WP_Error` with a readable reason if something fails

## Settings

You find the settings for the abilities under *Settings > External files in Media Library > Advanced > Abilities*:

* **Enable abilities**: enabled by default. If disabled, neither the category nor any ability of this plugin is registered.
* **Mode for abilities**: `read only` (default) or `all`. In `read only` mode only the abilities marked as
  `readonly` in their annotations are registered (e.g., `get-file`, `list-files`, `get-log`, `list-sources`).
  Abilities which add, change or delete anything are only available if you explicitly choose `all`.
* **Status**: shows whether the Abilities API is available, which mode is active and which abilities are provided.

This plugin only provides the abilities. To use them with an AI agent you need an MCP plugin of your choice
which supports the Abilities API of WordPress, e.g., the MCP Adapter of WordPress.

Both settings can also be changed via hooks:

```
add_filter( 'efml_abilities_enabled', '__return_false' );
add_filter( 'efml_abilities_mode', function() { return 'all'; } );
```

## Abilities

### Files

| Ability | Description | Input |
|---|---|---|
| `add` | Add a single URL, returns the attachment ID | `url`, `login`, `password` |
| `import` | Import multiple URLs or directories, returns the files and the reason for each failed URL | `urls`, `source_id`, `login`, `password`, `queue`, `real_import`, `use_dates` |
| `get-file` | Return the data of an external file | `attachment_id` or `url` |
| `list-files` | Paginated list of external files | `source_id`, `mime_type`, `hosting`, `availability`, `search`, `url_contains`, `page`, `per_page` |
| `delete` | Delete an external file from the media library | `attachment_id` or `url` |
| `check-availability` | Check whether files are still reachable; without a file all files are checked in batches | `attachment_id` or `url`, `limit`, `offset` |
| `switch-to-local` | Save an external file locally | `attachment_id` or `url` |
| `switch-to-external` | Use the external URL of a locally saved file again | `attachment_id` or `url` |
| `reset-thumbnails` | Delete the generated thumbnails of a file | `attachment_id` or `url` |
| `reset-proxy-cache` | Delete the proxy cache | - |

### Information

| Ability | Description | Input |
|---|---|---|
| `get-statistics` | Amount and size of the files by hosting, service and file type | - |
| `get-help` | Help texts of this plugin, e.g., to answer questions or to explain an error message | `search` |
| `get-log` | Entries of the log, e.g., to find the reason for a failed import | `url`, `search`, `state`, `limit`, `offset` |
| `list-services` | Usable services with the fields they need | - |

### External sources and synchronization

| Ability | Description | Input |
|---|---|---|
| `list-sources` | Saved external sources of the actual user | `service` |
| `add-source` | Save a directory with its credentials as external source, the connection is tested before | `service`, `directory`, `fields` |
| `delete-source` | Delete an external source | `source_id` |
| `list-directory` | Files and subdirectories of an external source without importing them | `source_id`, `directory` |
| `sync-source` | Run the synchronization of an external source now | `source_id` |
| `get-sync-status` | Synchronization state, last run and next run of the external sources | `source_id` |
| `delete-synced-files` | Delete all synchronized files of an external source from the media library | `source_id` |

### Queue

| Ability | Description | Input |
|---|---|---|
| `queue-add` | Add URLs to the queue instead of importing them directly | `urls`, `source_id`, `login`, `password`, `real_import`, `use_dates` |
| `queue-status` | Amount of waiting and failed URLs and the newest entries | - |
| `queue-process` | Import the next URLs from the queue now | - |
| `queue-cleanup` | Remove failed URLs (`errors`) or every entry (`all`) | `mode` |

### Export

| Ability | Description | Input |
|---|---|---|
| `export-file` | Export a local file to the external sources which are enabled for the export | `attachment_id` |
| `set-export-state` | Enable or disable an external source as export target | `source_id`, `enabled` |

### Files in contents

| Ability | Description | Input |
|---|---|---|
| `scan-content` | Search in the contents for files, which are embedded by their URL. Repeat the call until `running` is false | - |
| `list-content-files` | Paginated list of the found files with their status, usage and possible actions | `cases`, `statuses`, `search`, `page`, `per_page` |
| `handle-content-file` | Run an action for a file: `import`, `deliver`, `stop`, `export`, `ignore` or `unignore` | `id`, `action` |

See [files in your contents](content-files.md).

### Central media libraries (multisite)

| Ability | Description | Input |
|---|---|---|
| `network-status` | Groups of the network with their central media library and the state of their websites | - |
| `network-file-usage` | Websites, which use a file of a central media library, with the number of contents | `central`, `attachment_id` |
| `network-set-visibility` | Change, which websites could use a file of a central media library | `central`, `attachment_id`, `mode`, `sites` |

## Permissions

Each ability checks the capabilities which are also used in the backend:

* All abilities require the capability to manage external files (`eml_manage_files`).
* `get-log`, `queue-process` and `queue-cleanup` additionally require `manage_options` (like the queue in the settings).
* `sync-source` and `delete-synced-files` require the capability for the synchronization.
* `sync-source` refuses an external source, whose synchronization is already running (error `efml_sync_running`, status 409).
* `export-file` and `set-export-state` require the capability for the export.
* `add-source` and `delete-source` require the capabilities to manage and to delete external sources.
* `delete-source` refuses an external source, to which files of the media library have been exported (error `efml_source_has_exported_files`, status 409).
* `network-status` requires `manage_network_options`, `network-file-usage` and `network-set-visibility` require it or the right to edit the file in the central media library. They exist only if a central media library is used (see [multisite](multisite.md)).
* `import` with `real_import` requires the capability for the real import.
* `delete` checks whether the user is allowed to delete the attachment, `export-file`, `switch-to-local`, `switch-to-external`, `reset-thumbnails` and `check-availability` (for a single file) whether the user is allowed to edit it.
* Users on the list "Prevent access for these users" can not use any ability.
* External sources saved by other users can only be used by administrators (or if the setting to show all sources is enabled).
* Shared external sources: `list-sources`, `list-directory` and `import` are also possible for the users they are shared with. `import` refuses URLs, which do not belong to the external source (error `efml_url_not_in_source`, status 403).
* The service of an external source must be allowed for the actual user.

## Credentials

Credentials are never returned by any ability.

To prevent that credentials are part of the conversation with an AI agent, save them once as
external source (in the backend or with `add-source`) and use its `source_id` for `import`,
`queue-add`, `list-directory` and `sync-source`. The credentials are saved encrypted.

## Usage via REST API

The abilities can be run via the REST API of WordPress:

`/wp-json/wp-abilities/v1/abilities/external-files-in-media-library/<name>/run`

* Read-only abilities require `GET`, the input is sent as query parameter `input`.
* `delete`, `delete-source`, `delete-synced-files` and `queue-cleanup` require `DELETE`.
* All other abilities require `POST` with the input as JSON: `{"input":{"url":"https://example.com/file.pdf"}}`

## Customize the abilities

Use the hook `efml_abilities` to remove or change abilities before they are registered:

```
add_filter( 'efml_abilities', function( $abilities ) {
    unset( $abilities['delete-source'], $abilities['delete-synced-files'] );
    return $abilities;
});
```

## Notes

* With `source_id` the values returned as `url` by `list-directory` are used unchanged for `import` and `queue-add`,
  even if they are no real URLs (e.g., `DropBox/my file.pdf`). Paths relative to the directory of the external source
  are possible, too.
* The import and the synchronization of files from ZIP archives depend on the form in the backend and are not
  possible via abilities. The services YouTube and WordPress REST API read the used service from this form, too,
  so their imports might not work via abilities.
* The services are initialized for the actual user before an ability is executed, so services like DropBox are
  also usable if the user is not known during the initialization of WordPress (e.g., via an MCP server).
* Services which are connected via OAuth (e.g., DropBox) must be connected in the backend.
* The synchronization and the export must be enabled in the plugin settings to use their abilities.
* It is not possible to delete automatically synchronized files with `delete`. Use `delete-synced-files` for this.
