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
| `convert-to-real-file` | Save an external file as real file in the media library and remove its connection to the external source | `attachment_id` or `url`, `confirm` |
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
| `test-source` | Check whether an external source could be reached and read, without saving anything on it | `source_id` |
| `preview-sync` | Number and names of the files, which a synchronization would add, update and remove. Repeat the call until `done` is true | `source_id` |
| `set-sync-settings` | Enable or disable the automatic synchronization of an external source and set its interval | `source_id`, `enabled`, `interval` |
| `delete-synced-files` | Delete all synchronized files of an external source from the media library | `source_id` |

### Access

| Ability | Description | Input |
|---|---|---|
| `get-file-access` | Who can load an external file via the website, where this rule comes from and hints about gaps in its protection | `attachment_id` or `url` |
| `get-source-access` | With whom an external source is shared and who can load its files | `source_id` |

These abilities only read the settings. Change them in the backend, see [access to files](file-access.md).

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
* `sync-source`, `preview-sync`, `set-sync-settings` and `delete-synced-files` require the capability for the synchronization.
* `preview-sync` also requires the capability for the preview, which must be enabled in the settings (error `efml_preview_disabled`, status 403).
* `sync-source` and `preview-sync` refuse an external source, whose synchronization is already running (error `efml_sync_running`, status 409).
* `export-file` and `set-export-state` require the capability for the export.
* `add-source` and `delete-source` require the capabilities to manage and to delete external sources.
* `delete-source` refuses an external source, to which files of the media library have been exported (error `efml_source_has_exported_files`, status 409).
* `network-status` requires `manage_network_options`, `network-file-usage` and `network-set-visibility` require it or the right to edit the file in the central media library. They exist only if a central media library is used (see [multisite](multisite.md)).
* `import` with `real_import` and `convert-to-real-file` require the capability for the real import.
* `convert-to-real-file` refuses files, which have been exported or which only certain users can load, until the call is repeated with `confirm` (error `efml_confirmation_required`, status 409): the copy on the external source is deleted or everyone can load the file afterwards.
* `get-file-access` and `get-source-access` require the capability for the access to files. `get-source-access` is only possible for the owner of an external source and administrators.
* `delete` checks whether the user is allowed to delete the attachment, `export-file`, `switch-to-local`, `switch-to-external`, `convert-to-real-file`, `get-file-access`, `reset-thumbnails` and `check-availability` (for a single file) whether the user is allowed to edit it.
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
* `test-source` does not save a test file. Use the connection test in the backend to check whether files could be exported.
* `set-sync-settings` only changes the interval and the state. All other settings of the synchronization are kept.
* There are no abilities for tasks, which affect the complete media library or only concern the maintenance (e.g., to export or
  restore all files, to reset the plugin or to clear the log). Use the backend or [WP-CLI](cli.md) for them.
* It is not possible to delete automatically synchronized files with `delete`. Use `delete-synced-files` for this.
