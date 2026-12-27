# Hooks

- [Actions](#actions)
- [Filters](#filters)

## Actions

### `efml_cli_arguments`

*Run additional tasks from extensions.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$arguments` | `array` | List of CLI arguments.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/Plugin/Cli.php](Plugin/Cli.php), [line 85](Plugin/Cli.php#L85-L91)

### `efml_setup_apply_option`

*Save the chosen value of an option of the setup.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$option` | `string` | The name of the option.
`$value` | `string` | The chosen value.
`$term_id` | `int` | The ID of the created external source.
`$service_obj` | `\ExternalFilesInMediaLibrary\Services\Service_Base\|null` | The service object.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/Plugin/Setup.php](Plugin/Setup.php), [line 2765](Plugin/Setup.php#L2765-L2774)

### `efml_setup_run_action`

*Run further tasks at the end of the setup.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$action` | `string` | The action of the goal.
`$term_id` | `int` | The ID of the created external source.
`$goal` | `array<string,mixed>` | The goal.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/Plugin/Setup.php](Plugin/Setup.php), [line 2966](Plugin/Setup.php#L2966-L2974)

### `efml_enqueue_service_logos`

*Enqueue the styles with the logos of the services of an extension, where this plugin shows them outside
of its pages: in the media dialog of the editors and in its tab "From external source".*

The logos use the rule ".efml-<name of the service>:before" (or ".efml-<name> > *:before"), their size is
set by this plugin. Use "efml-components" as dependency of the styles.


**Changelog**

Version | Description
------- | -----------
`6.1.0` | Available since 6.1.0.

Source: [app/Plugin/Helper.php](Plugin/Helper.php), [line 1219](Plugin/Helper.php#L1219-L1228)

### `efml_switch_to_local_before`

*Run tasks before we switch a file to local.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$instance` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The file object.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/File.php](ExternalFiles/File.php), [line 1051](ExternalFiles/File.php#L1051-L1057)

### `efml_switch_to_local_failed`

*Run additional tasks if the switch to local hosting of an external file failed.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$instance` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The file object.

**Changelog**

Version | Description
------- | -----------
`5.5.0` | Available since 5.5.0.

Source: [app/ExternalFiles/File.php](ExternalFiles/File.php), [line 1075](ExternalFiles/File.php#L1075-L1081)

### `efml_switch_to_local_failed`

*Run additional tasks if the switch to local hosting of an external file failed.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$instance` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The file object.

**Changelog**

Version | Description
------- | -----------
`5.5.0` | Available since 5.5.0.

Source: [app/ExternalFiles/File.php](ExternalFiles/File.php), [line 1110](ExternalFiles/File.php#L1110-L1116)

### `efml_switch_to_local_failed`

*Run additional tasks if the switch to local hosting of an external file failed.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$instance` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The file object.

**Changelog**

Version | Description
------- | -----------
`5.5.0` | Available since 5.5.0.

Source: [app/ExternalFiles/File.php](ExternalFiles/File.php), [line 1153](ExternalFiles/File.php#L1153-L1159)

### `efml_switch_to_local_failed`

*Run additional tasks if the switch to local hosting of an external file failed.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$instance` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The file object.

**Changelog**

Version | Description
------- | -----------
`5.5.0` | Available since 5.5.0.

Source: [app/ExternalFiles/File.php](ExternalFiles/File.php), [line 1184](ExternalFiles/File.php#L1184-L1190)

### `efml_switch_to_local_failed`

*Run additional tasks if the switch to local hosting of an external file failed.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$instance` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The file object.

**Changelog**

Version | Description
------- | -----------
`5.5.0` | Available since 5.5.0.

Source: [app/ExternalFiles/File.php](ExternalFiles/File.php), [line 1246](ExternalFiles/File.php#L1246-L1252)

### `efml_switch_to_local_after`

*Run tasks after we switch a file to local.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$this->get_id()` |  | 
`$instance` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The file object.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/File.php](ExternalFiles/File.php), [line 1262](ExternalFiles/File.php#L1262-L1269)

### `efml_switch_to_external_after`

*Run tasks after we switch a file to local.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$this->get_id()` |  | 
`$instance` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The file object.

**Changelog**

Version | Description
------- | -----------
`5.5.0` | Available since 5.5.0.

Source: [app/ExternalFiles/File.php](ExternalFiles/File.php), [line 1392](ExternalFiles/File.php#L1392-L1399)

### `efml_file_delete`

*Run additional tasks for URL deletion.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$external_file_obj` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The object, which has been deleted.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Files.php](ExternalFiles/Files.php), [line 369](ExternalFiles/Files.php#L369-L375)

### `efml_show_file_info`

*Add additional infos about this file.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$external_file_obj` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The external file object.

**Changelog**

Version | Description
------- | -----------
`4.0.0` | Available since 4.0.0.

Source: [app/ExternalFiles/Files.php](ExternalFiles/Files.php), [line 883](ExternalFiles/Files.php#L883-L889)

### `efml_sync_save_config`

*Run additional tasks during saving a new sync configuration.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$fields` | `array` | List of fields.
`$term_id` | `int` | The term ID.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/SynchronizationDialog.php](ExternalFiles/SynchronizationDialog.php), [line 324](ExternalFiles/SynchronizationDialog.php#L324-L331)

### `efml_before_import`

*Run any task before we start to import a given URL.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` | `string` | The given URL.
`$fields` | `array` | List of fields.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Import.php](ExternalFiles/Import.php), [line 213](ExternalFiles/Import.php#L213-L221)

### `efml_after_import`

*This action is documented in app/ExternalFiles/Import.php*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` |  | 
`$fields` |  | 

Source: [app/ExternalFiles/Import.php](ExternalFiles/Import.php), [line 282](ExternalFiles/Import.php#L282-L283)

### `efml_before_file_list`

*Run action just before we go through the list of resulting files.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` |  | 
`$files` |  | 

Source: [app/ExternalFiles/Import.php](ExternalFiles/Import.php), [line 365](ExternalFiles/Import.php#L365-L368)

### `efml_before_file_save`

*Run additional tasks before new external file will be added.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$file_data` | `array` | The array with the file data.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Import.php](ExternalFiles/Import.php), [line 432](ExternalFiles/Import.php#L432-L438)

### `efml_file_import_before_save`

*Run action just before the file is saved in the database.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$file_url` | `string` | The URL to import.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Import.php](ExternalFiles/Import.php), [line 493](ExternalFiles/Import.php#L493-L500)

### `efml_after_file_save`

*Run additional tasks after new external file has been added.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$external_file_obj` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The object of the external file.
`$file_data` | `array<string,mixed>` | The array with the file data.
`$file_url` | `string` | The source URL.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Import.php](ExternalFiles/Import.php), [line 604](ExternalFiles/Import.php#L604-L612)

### `efml_after_file_save`

*Run additional tasks after new external file has been added.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$external_file_obj` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The object of the external file.
`$file_data` | `array` | The array with the file data.
`$file_url` | `string` | The source URL.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Import.php](ExternalFiles/Import.php), [line 666](ExternalFiles/Import.php#L666-L674)

### `efml_after_import`

*Run tasks after the import.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` | `string` | The given URL.
`$fields` | `array` | List of fields.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Import.php](ExternalFiles/Import.php), [line 692](ExternalFiles/Import.php#L692-L700)

### `efml_real_import_local`

*Run additional tasks to save an external file as local file.*

For exported files, which have been restored (since 7.0.0), it runs after the
connection to the external source has been removed.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$external_file_obj` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The external file object.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Extensions/Real_Import.php](ExternalFiles/Extensions/Real_Import.php), [line 582](ExternalFiles/Extensions/Real_Import.php#L582-L591)

### `efml_file_unavailable`

*Run tasks, if the regular check found a file, which is not available anymore.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$external_file_obj` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The file.

**Changelog**

Version | Description
------- | -----------
`7.0.0` | Available since 7.0.0.

Source: [app/ExternalFiles/Extensions/Availability.php](ExternalFiles/Extensions/Availability.php), [line 349](ExternalFiles/Extensions/Availability.php#L349-L355)

### `efml_file_available_again`

*Run tasks, if the regular check found a file, which is available again.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$external_file_obj` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The file.

**Changelog**

Version | Description
------- | -----------
`7.0.0` | Available since 7.0.0.

Source: [app/ExternalFiles/Extensions/Availability.php](ExternalFiles/Extensions/Availability.php), [line 359](ExternalFiles/Extensions/Availability.php#L359-L365)

### `efml_queue_before_process`

*Run action before the queue is processed.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$urls_to_import` | `array` | List of URLs to import from the queue, which will be processed.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Extensions/Queue.php](ExternalFiles/Extensions/Queue.php), [line 475](ExternalFiles/Extensions/Queue.php#L475-L481)

### `efml_queue_after_process`

*Run action after the queue is processed.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$urls_to_import` | `array` | List of URLs to import from the queue, which has been processed.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Extensions/Queue.php](ExternalFiles/Extensions/Queue.php), [line 504](ExternalFiles/Extensions/Queue.php#L504-L510)

### `efml_queue_import_failed`

*Run tasks, if a URL could not be imported via the queue.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`(string) $url_data['url']` |  | 

**Changelog**

Version | Description
------- | -----------
`7.0.0` | Available since 7.0.0.

Source: [app/ExternalFiles/Extensions/Queue.php](ExternalFiles/Extensions/Queue.php), [line 612](ExternalFiles/Extensions/Queue.php#L612-L618)

### `efml_queue_import_failed`

*This action is documented in app/ExternalFiles/Extensions/Queue.php*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`(string) $url_data['url']` |  | 

Source: [app/ExternalFiles/Extensions/Queue.php](ExternalFiles/Extensions/Queue.php), [line 627](ExternalFiles/Extensions/Queue.php#L627-L628)

### `efml_subdirectory_skipped`

*Run action if a subdirectory has been skipped, as it could not be read.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` | `string` | The URL of the subdirectory.
`$instance` | `\ExternalFilesInMediaLibrary\ExternalFiles\Protocol_Base` | The protocol object.

**Changelog**

Version | Description
------- | -----------
`6.1.0` | Available since 6.1.0.

Source: [app/ExternalFiles/Protocol_Base.php](ExternalFiles/Protocol_Base.php), [line 663](ExternalFiles/Protocol_Base.php#L663-L670)

### `efml_sftp_directory_import_start`

*Run action on beginning of presumed directory import.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$this->get_url()` |  | 

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Protocols/Sftp.php](ExternalFiles/Protocols/Sftp.php), [line 284](ExternalFiles/Protocols/Sftp.php#L284-L291)

### `efml_sftp_directory_import_files`

*Run action if we have files to check.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$this->get_url()` |  | 
`$file_list` | `array` | List of files.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Protocols/Sftp.php](ExternalFiles/Protocols/Sftp.php), [line 304](ExternalFiles/Protocols/Sftp.php#L304-L312)

### `efml_sftp_directory_import_file_check`

*Run action just before the file check via SFTP-protocol.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$file_url` | `string` | The URL to import.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Protocols/Sftp.php](ExternalFiles/Protocols/Sftp.php), [line 345](ExternalFiles/Protocols/Sftp.php#L345-L352)

### `efml_listed_file_not_loaded`

*This action is documented in app/ExternalFiles/Protocols/Http.php*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$file_url` |  | 

Source: [app/ExternalFiles/Protocols/Sftp.php](ExternalFiles/Protocols/Sftp.php), [line 362](ExternalFiles/Protocols/Sftp.php#L362-L363)

### `efml_sftp_directory_import_file_before_to_list`

*Run action just before the file is added to the list.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$file_url` | `string` | The URL to import.
`$file_list` | `array` | List of files.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Protocols/Sftp.php](ExternalFiles/Protocols/Sftp.php), [line 373](ExternalFiles/Protocols/Sftp.php#L373-L381)

### `efml_file_directory_import_start`

*Run action on beginning of presumed directory import via file-protocol.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` | `string` | The URL to import.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Protocols/File.php](ExternalFiles/Protocols/File.php), [line 96](ExternalFiles/Protocols/File.php#L96-L103)

### `efml_file_directory_import_files`

*Run action if we have files to check via FILE-protocol.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` | `string` | The URL to import.
`$file_list` | `array<string,array<string,mixed>>` | List of files.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Protocols/File.php](ExternalFiles/Protocols/File.php), [line 124](ExternalFiles/Protocols/File.php#L124-L132)

### `efml_file_directory_import_file_check`

*Run action just before the file check via file-protocol.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$file_path` | `string` | The filepath to import.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Protocols/File.php](ExternalFiles/Protocols/File.php), [line 171](ExternalFiles/Protocols/File.php#L171-L178)

### `efml_listed_file_not_loaded`

*This action is documented in app/ExternalFiles/Protocols/Http.php*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$file_path` |  | 

Source: [app/ExternalFiles/Protocols/File.php](ExternalFiles/Protocols/File.php), [line 188](ExternalFiles/Protocols/File.php#L188-L189)

### `efml_file_directory_import_file_before_to_list`

*Run action just before the file is added to the list via file-protocol.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$file_path` | `string` | The filepath to import.
`$file_list` | `array<int\|string,mixed>` | List of files.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Protocols/File.php](ExternalFiles/Protocols/File.php), [line 198](ExternalFiles/Protocols/File.php#L198-L206)

### `efml_http_directory_import_start`

*Run action on beginning of presumed directory import.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$this->get_url()` |  | 

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Protocols/Http.php](ExternalFiles/Protocols/Http.php), [line 293](ExternalFiles/Protocols/Http.php#L293-L300)

### `efml_http_directory_import_files`

*Run action if we have files to check via HTTP-protocol.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$this->get_url()` |  | 
`$matches[1]` |  | 

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Protocols/Http.php](ExternalFiles/Protocols/Http.php), [line 357](ExternalFiles/Protocols/Http.php#L357-L365)

### `efml_http_directory_import_file_check`

*Run action just before the file check via HTTP-protocol.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$file_url` | `string` | The URL to import.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Protocols/Http.php](ExternalFiles/Protocols/Http.php), [line 415](ExternalFiles/Protocols/Http.php#L415-L422)

### `efml_listed_file_not_loaded`

*Run tasks for a file, which is listed on the external source, but could not be loaded (e.g. as
its server answers with an error). A synchronization keeps its existing file then.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$file_url` |  | 

**Changelog**

Version | Description
------- | -----------
`6.2.0` | Available since 6.2.0.

Source: [app/ExternalFiles/Protocols/Http.php](ExternalFiles/Protocols/Http.php), [line 432](ExternalFiles/Protocols/Http.php#L432-L440)

### `efml_http_directory_import_file_before_to_list`

*Run action just before the file is added to the list via HTTP-protocol.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$file_url` | `string` | The URL to import.
`$matches[1]` |  | 

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Protocols/Http.php](ExternalFiles/Protocols/Http.php), [line 448](ExternalFiles/Protocols/Http.php#L448-L456)

### `efml_ftp_directory_import_start`

*Run action on beginning of presumed directory import via FTP-protocol.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` | `string` | The URL to import.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Protocols/Ftp.php](ExternalFiles/Protocols/Ftp.php), [line 334](ExternalFiles/Protocols/Ftp.php#L334-L341)

### `efml_ftp_directory_import_files`

*Run action if we have files to check via FTP-protocol.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` | `string` | The URL to import.
`$file_list` | `array<string,mixed>` | List of files.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Protocols/Ftp.php](ExternalFiles/Protocols/Ftp.php), [line 356](ExternalFiles/Protocols/Ftp.php#L356-L364)

### `efml_ftp_directory_import_file_check`

*Run action just before the file check via FTP-protocol.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$file_url` | `string` | The URL to import.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Protocols/Ftp.php](ExternalFiles/Protocols/Ftp.php), [line 392](ExternalFiles/Protocols/Ftp.php#L392-L399)

### `efml_listed_file_not_loaded`

*This action is documented in app/ExternalFiles/Protocols/Http.php*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$file_url` |  | 

Source: [app/ExternalFiles/Protocols/Ftp.php](ExternalFiles/Protocols/Ftp.php), [line 409](ExternalFiles/Protocols/Ftp.php#L409-L410)

### `efml_ftp_directory_import_file_before_to_list`

*Run action just before the file is added to the list via FTP-protocol.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$file_url` | `string` | The URL to import.
`$file_list` | `array` | List of files to process.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Protocols/Ftp.php](ExternalFiles/Protocols/Ftp.php), [line 420](ExternalFiles/Protocols/Ftp.php#L420-L428)

### `efml_export_save_config`

*Run additional tasks after saving an export dialog.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$term_id` | `int` | The used term ID.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/ExportDialog.php](ExternalFiles/ExportDialog.php), [line 332](ExternalFiles/ExportDialog.php#L332-L338)

### `efml_export_before`

*Run additional tasks before we export a given file.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$attachment_id` | `int` | The attachment ID.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Export.php](ExternalFiles/Export.php), [line 1685](ExternalFiles/Export.php#L1685-L1691)

### `efml_export_before_on_service`

*Run additional tasks before we export a given file to a specific external source.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$listing_obj` | `\ExternalFilesInMediaLibrary\Services\Service_Base` | The used service object.
`$term_id` | `int` | The used term.
`$attachment_id` | `int` | The attachment ID.
`$file` | `string` | The absolute path to the file.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Export.php](ExternalFiles/Export.php), [line 1821](ExternalFiles/Export.php#L1821-L1830)

### `efml_filter_query`

*Filter the query.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`array(&$query)` |  | 

**Changelog**

Version | Description
------- | -----------
`4.0.0` | Available since 4.0.0.

Source: [app/ExternalFiles/Tables.php](ExternalFiles/Tables.php), [line 359](ExternalFiles/Tables.php#L359-L365)

### `efml_table_column_local_file`

*Run additional tasks to show more infos for local files here (e.g. why they are not exported).*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$attachment_id` | `int` | The ID of the attachment.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/Tables.php](ExternalFiles/Tables.php), [line 637](ExternalFiles/Tables.php#L637-L643)

### `efml_table_column_source`

*Run additional tasks for show more infos here.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$attachment_id` | `int` | The ID of the attachment.

**Changelog**

Version | Description
------- | -----------
`1.0.0` | Available since 1.0.0.

Source: [app/ExternalFiles/Tables.php](ExternalFiles/Tables.php), [line 743](ExternalFiles/Tables.php#L743-L749)

### `efml_before_sync`

*Allow to add additional tasks before sync is running.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` | `string` | The used URL.
`$term_data` | `array<string,string>` | The term data.
`$term_id` | `int` | The used term ID.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Synchronization.php](ExternalFiles/Synchronization.php), [line 886](ExternalFiles/Synchronization.php#L886-L894)

### `efml_after_sync`

*This action is documented in app/ExternalFiles/Synchronization.php*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` |  | 
`$term_data` |  | 
`$term_id` |  | 

Source: [app/ExternalFiles/Synchronization.php](ExternalFiles/Synchronization.php), [line 940](ExternalFiles/Synchronization.php#L940-L941)

### `efml_before_sync`

*This action is documented in app/ExternalFiles/Synchronization.php*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` |  | 
`$this->get_term_data($term_id)` |  | 
`$term_id` |  | 

Source: [app/ExternalFiles/Synchronization.php](ExternalFiles/Synchronization.php), [line 1160](ExternalFiles/Synchronization.php#L1160-L1161)

### `efml_after_sync`

*This action is documented in app/ExternalFiles/Synchronization.php*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` |  | 
`$this->get_term_data($term_id)` |  | 
`$term_id` |  | 

Source: [app/ExternalFiles/Synchronization.php](ExternalFiles/Synchronization.php), [line 1183](ExternalFiles/Synchronization.php#L1183-L1184)

### `efml_after_sync`

*Allow to add additional tasks after sync has been running.*

If the synchronization is continued in the background, this hook runs after each part of it.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` | `string` | The used URL.
`$term_data` | `array<string,string>` | The term data.
`$term_id` | `int` | The used term ID.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Synchronization.php](ExternalFiles/Synchronization.php), [line 1228](ExternalFiles/Synchronization.php#L1228-L1238)

### `efml_sync_completed`

*Run tasks after the synchronization has been completed, also if it was continued in the background.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` | `string` | The used URL.
`$term_data` | `array<string,string>` | The term data.
`$term_id` | `int` | The used term ID.
`'' === $problem` |  | 

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/Synchronization.php](ExternalFiles/Synchronization.php), [line 1247](ExternalFiles/Synchronization.php#L1247-L1256)

### `efml_sync_failed`

*Run tasks after a synchronization failed.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` | `string` | The used URL.
`$term_id` | `int` | The ID of the external source.
`$reason` | `string` | The reason: "not_readable", "empty" (no files anymore), "incomplete" (subdirectories have been skipped), "aborted" (e.g. by a timeout) or "unavailable" (the service could not be used).

**Changelog**

Version | Description
------- | -----------
`7.0.0` | Available since 7.0.0.

Source: [app/ExternalFiles/Synchronization.php](ExternalFiles/Synchronization.php), [line 1279](ExternalFiles/Synchronization.php#L1279-L1287)

### `efml_before_deleting_synced_files`

*Allow to add additional tasks before sync is running.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$term_id` | `int` | The used term ID.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Synchronization.php](ExternalFiles/Synchronization.php), [line 2592](ExternalFiles/Synchronization.php#L2592-L2598)

### `efml_after_deleting_synced_files`

*Run tasks after the synchronized files of an external source have been deleted with it.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$term_id` | `int` | The used term ID.

**Changelog**

Version | Description
------- | -----------
`6.1.0` | Available since 6.1.0.

Source: [app/ExternalFiles/Synchronization.php](ExternalFiles/Synchronization.php), [line 2615](ExternalFiles/Synchronization.php#L2615-L2621)

### `efml_content_scan_finished`

*Run additional tasks after the search for files in all contents has been finished.*


**Changelog**

Version | Description
------- | -----------
`7.0.0` | Available since 7.0.0.

Source: [app/ExternalFiles/Content_Scan.php](ExternalFiles/Content_Scan.php), [line 298](ExternalFiles/Content_Scan.php#L298-L303)

### `efml_import_run_failed`

*Run tasks, if the files of a directory could not be listed or not completely during an import or a synchronization.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$run` | `array<string,mixed>` | The run.

**Changelog**

Version | Description
------- | -----------
`7.0.0` | Available since 7.0.0.

Source: [app/ExternalFiles/Import_Runs.php](ExternalFiles/Import_Runs.php), [line 1632](ExternalFiles/Import_Runs.php#L1632-L1638)

### `efml_listed_file_not_loaded`

*This action is documented in app/ExternalFiles/Protocols/Http.php*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` |  | 

Source: [app/ExternalFiles/Import_Runs.php](ExternalFiles/Import_Runs.php), [line 2142](ExternalFiles/Import_Runs.php#L2142-L2143)

### `efml_import_run_finished`

*Run tasks after an import run has been finished.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$run` | `array<string,mixed>` | The run.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/Import_Runs.php](ExternalFiles/Import_Runs.php), [line 2535](ExternalFiles/Import_Runs.php#L2535-L2541)

### `efml_content_url_changed`

*Run additional tasks after the URL of a file in the output of contents has been changed, e.g. to clear page caches.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$post_ids` | `array<int,int>` | The posts, which use this file.
`$is_global` | `bool` | True if the file could be used in any page, e.g. in widgets or templates.
`$id` | `int` | The ID of the file in the index.

**Changelog**

Version | Description
------- | -----------
`7.0.0` | Available since 7.0.0.

Source: [app/ExternalFiles/Content_Files.php](ExternalFiles/Content_Files.php), [line 398](ExternalFiles/Content_Files.php#L398-L407)

### `efml_before_sync_preview`

*Run tasks before the files of an external source are listed for the preview of its synchronization.*

Use it to add the hooks, which decide during the synchronization which files are used.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$source_url` |  | 
`$term_data` | `array<string,mixed>` | The term data.
`$term_id` | `int` | The ID of the external source.

**Changelog**

Version | Description
------- | -----------
`7.0.0` | Available since 7.0.0.

Source: [app/ExternalFiles/Sync_Preview.php](ExternalFiles/Sync_Preview.php), [line 458](ExternalFiles/Sync_Preview.php#L458-L468)

### `efml_after_sync_preview`

*Run tasks after the files of an external source have been listed for the preview of its synchronization.*


**Changelog**

Version | Description
------- | -----------
`7.0.0` | Available since 7.0.0.

Source: [app/ExternalFiles/Sync_Preview.php](ExternalFiles/Sync_Preview.php), [line 527](ExternalFiles/Sync_Preview.php#L527-L532)

### `efml_file_restored`

*Run additional tasks after an exported file has been restored as local file.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$attachment_id` | `int` | The attachment ID.
`$url` | `string` | The former external URL of the file.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/Restore.php](ExternalFiles/Restore.php), [line 421](ExternalFiles/Restore.php#L421-L428)

### `efml_image_meta_data`

*Run additional tasks to add custom meta data on external hostet files.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$external_file_obj` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The external files object.
`$image_meta` | `array` | The image meta data.

**Changelog**

Version | Description
------- | -----------
`3.1.0` | Available since 3.1.0.

Source: [app/ExternalFiles/File_Types/Image.php](ExternalFiles/File_Types/Image.php), [line 202](ExternalFiles/File_Types/Image.php#L202-L209)

### `efml_audio_meta_data`

*Run additional tasks to add custom metadata on external hostet files.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$external_file_obj` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The external files object.

**Changelog**

Version | Description
------- | -----------
`3.1.0` | Available since 3.1.0.

Source: [app/ExternalFiles/File_Types/Audio.php](ExternalFiles/File_Types/Audio.php), [line 139](ExternalFiles/File_Types/Audio.php#L139-L145)

### `efml_video_meta_data`

*Run additional tasks to add custom metadata on external hostet files.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$external_file_obj` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The external files object.

**Changelog**

Version | Description
------- | -----------
`3.1.0` | Available since 3.1.0.

Source: [app/ExternalFiles/File_Types/Video.php](ExternalFiles/File_Types/Video.php), [line 132](ExternalFiles/File_Types/Video.php#L132-L138)

### `efml_import_ajax_start`

*Run additional tasks just before AJAX-related import of URLs is starting.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url_array` | `array` | List of URLs to import.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Forms.php](ExternalFiles/Forms.php), [line 497](ExternalFiles/Forms.php#L497-L503)

### `efml_import_ajax_end`

*Run additional tasks just before AJAX-related import of URLs is marked as completed.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url_array` | `array` | List of URLs to import.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Forms.php](ExternalFiles/Forms.php), [line 628](ExternalFiles/Forms.php#L628-L634)

### `efml_proxy_before`

*Run additional tasks before proxy tries to load a cached external file.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$external_file_obj` |  | 

Source: [app/ExternalFiles/Proxy.php](ExternalFiles/Proxy.php), [line 296](ExternalFiles/Proxy.php#L296-L299)

### `efml_service_main_settings`

*Run additional tasks after the main settings of a service have been added, e.g. to add further settings.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$section` | `\easySettingsForWordPress\Section` | The main settings section of this service.
`$instance` | `\ExternalFilesInMediaLibrary\Services\Service_Base` | The service object.

**Changelog**

Version | Description
------- | -----------
`5.6.0` | Available since 5.6.0.

Source: [app/Services/Service_Base.php](Services/Service_Base.php), [line 372](Services/Service_Base.php#L372-L379)

### `efml_dropbox_directory_import_files`

*Run action if we have files to check via Dropbox-protocol.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` | `string` | The URL to import.
`$entries` | `array<int\|string,mixed>` | List of matches (the URLs).

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/Services/DropBox/Protocol.php](Services/DropBox/Protocol.php), [line 168](Services/DropBox/Protocol.php#L168-L176)

### `efml_dropbox_directory_import_file_check`

*Run action just before the file check via Dropbox-protocol.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$file_url` | `string` | The URL to import.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/Services/DropBox/Protocol.php](Services/DropBox/Protocol.php), [line 189](Services/DropBox/Protocol.php#L189-L196)

### `efml_url_list_import_files`

*Run action before the files of a list are checked.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` | `string` | The address.
`array_keys($entries)` |  | 

**Changelog**

Version | Description
------- | -----------
`5.6.0` | Available since 5.6.0.

Source: [app/Services/Url_List_Base.php](Services/Url_List_Base.php), [line 2164](Services/Url_List_Base.php#L2164-L2171)

### `efml_url_list_import_file_check`

*Run action before a single file of a list is checked.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$file_url` | `string` | The URL of the file.

**Changelog**

Version | Description
------- | -----------
`5.6.0` | Available since 5.6.0.

Source: [app/Services/Url_List_Base.php](Services/Url_List_Base.php), [line 2223](Services/Url_List_Base.php#L2223-L2229)

### `efml_listed_file_not_loaded`

*This action is documented in app/ExternalFiles/Protocols/Http.php*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$file_url` |  | 

Source: [app/Services/Url_List_Base.php](Services/Url_List_Base.php), [line 2238](Services/Url_List_Base.php#L2238-L2239)

### `efml_url_list_import_file_before_to_list`

*Run action just before the file is added to the list of files to import.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$file_url` | `string` | The URL of the file.
`array_keys($entries)` |  | 

**Changelog**

Version | Description
------- | -----------
`5.6.0` | Available since 5.6.0.

Source: [app/Services/Url_List_Base.php](Services/Url_List_Base.php), [line 2258](Services/Url_List_Base.php#L2258-L2265)

## Filters

### `efml_is_website_copy`

*Filter whether the actual website is a copy of the main website (e.g. a staging site).*

On a copy, files are not exported to or deleted on external sources, and scheduled
synchronizations are paused.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$is_copy` | `bool` | True if the website is a copy.
`$fingerprint` | `array<string,string>` | The saved fingerprint of the main website.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/Plugin/Site_Copy.php](Plugin/Site_Copy.php), [line 236](Plugin/Site_Copy.php#L236-L246)

### `efml_current_language`

*Filter the resulting language.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$wp_language` | `string` | The language-name (e.g., "en").

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/Plugin/Languages.php](Plugin/Languages.php), [line 80](Plugin/Languages.php#L80-L87)

### `efml_notification_events`

*Filter the events, about which notifications could be sent. Each one gets a row in the settings.*

Use Notifications::add() to send a message for an own event.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$events` | `array<string,array{title: string, resolved: string, description: string}>` | List of events with the title, the title of the message, that the problem is solved, and the description.

**Changelog**

Version | Description
------- | -----------
`7.0.0` | Available since 7.0.0.

Source: [app/Plugin/Notifications.php](Plugin/Notifications.php), [line 238](Plugin/Notifications.php#L238-L246)

### `efml_notification_channels`

*Filter the channels, via which notifications could be sent. Each one gets a column in the settings.*

The callback gets the list of messages and returns true, if they have been sent. Each message contains the
"event", its "title", "resolved" (true, if the problem is solved), the "term_id" of the external source (0,
if it does not have an own email address), the "count" of entries and the first of them as "items" with
"text", "url" and "label".

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$channels` | `array<string,array{title: string, callback: callable}>` | List of channels.

**Changelog**

Version | Description
------- | -----------
`7.0.0` | Available since 7.0.0.

Source: [app/Plugin/Notifications.php](Plugin/Notifications.php), [line 266](Plugin/Notifications.php#L266-L277)

### `efml_notification_email_recipient`

*Filter the recipient of a notification via email.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$to` | `string` | The email address (several ones separated with comma), empty to prevent the email.
`$message` | `array<string,mixed>` | The message.

**Changelog**

Version | Description
------- | -----------
`7.0.0` | Available since 7.0.0.

Source: [app/Plugin/Notifications.php](Plugin/Notifications.php), [line 877](Plugin/Notifications.php#L877-L884)

### `efml_notification_slack_hosts`

*Filter the hosts, to which the notifications for Slack could be sent, e.g. for services, which accept the
same webhooks.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`array('hooks.slack.com', 'hooks.slack-gov.com')` |  | 

**Changelog**

Version | Description
------- | -----------
`7.0.0` | Available since 7.0.0.

Source: [app/Plugin/Notifications.php](Plugin/Notifications.php), [line 1031](Plugin/Notifications.php#L1031-L1038)

### `efml_command_palette_pages`

*Filter the settings, pages and documentations of this plugin, which could be found in the command palette.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<int,array{name: string, label: string, url: string, keywords: array<int,string>, external: bool}>` | List of entries.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/Plugin/Commands.php](Plugin/Commands.php), [line 296](Plugin/Commands.php#L296-L302)

### `efml_schedule_interval`

*Filter the interval for a single schedule.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$interval` | `string` | The interval.
`$instance` | `\ExternalFilesInMediaLibrary\Plugin\Schedules_Base` | The schedule-object.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/Plugin/Schedules_Base.php](Plugin/Schedules_Base.php), [line 79](Plugin/Schedules_Base.php#L79-L86)

### `efml_schedule_enabling`

*Filter whether to activate this schedule.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$false` | `bool` | True if this object should NOT be enabled.
`$instance` | `\ExternalFilesInMediaLibrary\Plugin\Schedules_Base` | Actual object.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/Plugin/Schedules_Base.php](Plugin/Schedules_Base.php), [line 237](Plugin/Schedules_Base.php#L237-L245)

### `efml_show_dashboard_widget`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$show` |  | 

Source: [app/Plugin/Dashboard.php](Plugin/Dashboard.php), [line 128](Plugin/Dashboard.php#L128-L128)

### `efml_dashboard_problems`

*Filter the problems, which are shown in the widget in the dashboard.*

Do not request external sources here, as this would slow down the dashboard.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$problems` | `array<int,array{text: string, url: string, label: string}>` | List of problems: the text (simple HTML is allowed), the URL to solve it (could be empty) and the label of its link.

**Changelog**

Version | Description
------- | -----------
`7.0.0` | Available since 7.0.0.

Source: [app/Plugin/Dashboard.php](Plugin/Dashboard.php), [line 337](Plugin/Dashboard.php#L337-L345)

### `efml_set_template_directory`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$directory` |  | 

Source: [app/Plugin/Templates.php](Plugin/Templates.php), [line 81](Plugin/Templates.php#L81-L81)

### `efml_capability_sets`

*Filter the list of possible capability sets.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<int,string>` | List of capability set objects.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/Plugin/CapabilitySets.php](Plugin/CapabilitySets.php), [line 71](Plugin/CapabilitySets.php#L71-L77)

### `efml_configurations`

*Filter the list of possible configurations.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<int,string>` | List of configurations objects.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/Plugin/Configurations.php](Plugin/Configurations.php), [line 78](Plugin/Configurations.php#L78-L84)

### `efml_intervals`

*Filter the list of possible intervals.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<int,string>` | List of our interval objects.

**Changelog**

Version | Description
------- | -----------
`5.4.0` | Available since 5.4.0.

Source: [app/Plugin/Intervals.php](Plugin/Intervals.php), [line 80](Plugin/Intervals.php#L80-L86)

### `efml_assistant_use_ai`

*Filter whether questions about this plugin could be answered by AI. Return false to use only the search in the
knowledge base.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$available` | `bool` | True if AI could be used.

**Changelog**

Version | Description
------- | -----------
`7.0.0` | Available since 7.0.0.

Source: [app/Plugin/Assistant.php](Plugin/Assistant.php), [line 101](Plugin/Assistant.php#L101-L108)

### `efml_assistant_limit`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$limit` |  | 

Source: [app/Plugin/Assistant.php](Plugin/Assistant.php), [line 293](Plugin/Assistant.php#L293-L293)

### `efml_assistant_models`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$models` |  | 

Source: [app/Plugin/Assistant.php](Plugin/Assistant.php), [line 371](Plugin/Assistant.php#L371-L371)

### `efml_network_delete_right`

*Filter the right of a website to delete files of the central media library.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$right` | `string` | The right: "none", "own" or "all".
`$blog_id` | `int` | The ID of the website.

**Changelog**

Version | Description
------- | -----------
`6.1.0` | Available since 6.1.0.

Source: [app/Plugin/Network/Media_Library.php](Plugin/Network/Media_Library.php), [line 586](Plugin/Network/Media_Library.php#L586-L593)

### `efml_network_file_visible`

*Filter whether a website could use a file of the central media library.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$visible` | `bool` | True if the website could use the file.
`$attachment_id` | `int` | The attachment ID in the central media library.
`$blog_id` | `int` | The ID of the website.

**Changelog**

Version | Description
------- | -----------
`6.1.0` | Available since 6.1.0.

Source: [app/Plugin/Network/Media_Library.php](Plugin/Network/Media_Library.php), [line 688](Plugin/Network/Media_Library.php#L688-L696)

### `efml_network_time_limit`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$time_limit` |  | 

Source: [app/Plugin/Network/Propagation.php](Plugin/Network/Propagation.php), [line 341](Plugin/Network/Propagation.php#L341-L341)

### `efml_log_table_filter`

*Filter the list before output.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array` | List of filter.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/Plugin/Tables/Logs.php](Plugin/Tables/Logs.php), [line 282](Plugin/Tables/Logs.php#L282-L288)

### `efml_queue_table_filter`

*Filter the list before output.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<string,string>` | List of filter.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/Plugin/Tables/Queue.php](Plugin/Tables/Queue.php), [line 297](Plugin/Tables/Queue.php#L297-L303)

### `efml_setup_config`

*Filter the configuration of the setup.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$config` | `array<string,mixed>` | The configuration.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/Plugin/Setup.php](Plugin/Setup.php), [line 402](Plugin/Setup.php#L402-L408)

### `efml_setup_goals`

*Filter the goals of the setup.*

Each goal is an array with the keys label, description, icon, features, service, options, defaults
and action. See Setup::get_goals() for details.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$goals` | `array<string,array<string,mixed>>` | List of goals.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/Plugin/Setup.php](Plugin/Setup.php), [line 797](Plugin/Setup.php#L797-L806)

### `efml_setup_option_definitions`

*Filter the options the goals of the setup could offer.*

Use the action "efml_setup_apply_option" to save the chosen value of an own option.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$options` | `array<string,array<string,mixed>>` | List of options with their field configuration.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/Plugin/Setup.php](Plugin/Setup.php), [line 903](Plugin/Setup.php#L903-L911)

### `efml_setup_option_available`

*Filter whether an option of the setup could be offered for the given service.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$available` | `bool` | True if the option could be offered.
`$option` | `string` | The name of the option.
`$service_obj` | `\ExternalFilesInMediaLibrary\Services\Service_Base\|null` | The service object.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/Plugin/Setup.php](Plugin/Setup.php), [line 938](Plugin/Setup.php#L938-L946)

### `efml_setup_process_completed_text`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$text` |  | 
`$this->process_messages` |  | 

Source: [app/Plugin/Setup.php](Plugin/Setup.php), [line 3215](Plugin/Setup.php#L3215-L3215)

### `efml_log_with_debug`

*Filter whether a log entry should be saved, if the debug mode is enabled.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$should_log` | `bool` | Whether the entry should be saved.
`$context['categories']` |  | 
`$context['service']` |  | 
`$state` | `string` | The state of this entry.
`$message` | `string` | The text of this entry.
`$level` | `int` | The former log level of this entry.

**Changelog**

Version | Description
------- | -----------
`6.1.0` | Available since 6.1.0.

Source: [app/Plugin/Log.php](Plugin/Log.php), [line 343](Plugin/Log.php#L343-L354)

### `efml_log_without_debug`

*Filter whether a log entry should be saved, if the debug mode is disabled.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$should_log` | `bool` | Whether the entry should be saved.
`$context['categories']` |  | 
`$context['service']` |  | 
`$state` | `string` | The state of this entry.
`$message` | `string` | The text of this entry.
`$level` | `int` | The former log level of this entry.

**Changelog**

Version | Description
------- | -----------
`6.1.0` | Available since 6.1.0.

Source: [app/Plugin/Log.php](Plugin/Log.php), [line 363](Plugin/Log.php#L363-L374)

### `efml_log_categories`

*Filter the list of categories for the log.*

Categories of services use the prefix "service_" followed by the name of the service.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<string,string>` | List of categories with their labels.

**Changelog**

Version | Description
------- | -----------
`6.1.0` | Available since 6.1.0.

Source: [app/Plugin/Log.php](Plugin/Log.php), [line 680](Plugin/Log.php#L680-L688)

### `efml_log_class_categories`

*Filter the classes with the categories their log entries get.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<string,string>` | List of class names (or namespaces ending with a backslash) with their categories.

**Changelog**

Version | Description
------- | -----------
`6.1.0` | Available since 6.1.0.

Source: [app/Plugin/Log.php](Plugin/Log.php), [line 809](Plugin/Log.php#L809-L815)

### `efml_log_csv_separator`

*Filter the separator of the columns in the CSV-file of the log.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`','` |  | 

**Changelog**

Version | Description
------- | -----------
`6.1.0` | Available since 6.1.0.

Source: [app/Plugin/Log.php](Plugin/Log.php), [line 1015](Plugin/Log.php#L1015-L1021)

### `efml_hide_intro`

*Hide intro via hook.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$false` | `bool` | Return true to hide the intro.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0

Source: [app/Plugin/Intro.php](Plugin/Intro.php), [line 72](Plugin/Intro.php#L72-L79)

### `efml_intro_pdf_url`

*Filter the intro PDF URL.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` | `string` | The URL.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/Plugin/Intro.php](Plugin/Intro.php), [line 385](Plugin/Intro.php#L385-L391)

### `efml_is_settings_request`

*Filter whether the settings of this plugin are shown or saved in this request.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$is_settings_request` | `bool` | True, if the settings are shown or saved.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/Plugin/Settings.php](Plugin/Settings.php), [line 122](Plugin/Settings.php#L122-L128)

### `efml_settings_moved_tabs`

*Filter the list of tabs, which are sub-tabs of other tabs, with the names of their parent tabs.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<string,string>` | List of tab names (key) with the names of their parent tabs (value).

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/Plugin/Settings.php](Plugin/Settings.php), [line 355](Plugin/Settings.php#L355-L361)

### `efml_setting_description_attachment_pages`

*Filter the description to setting to disable the attachment pages.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$description` | `string` | The description.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/Plugin/Settings.php](Plugin/Settings.php), [line 792](Plugin/Settings.php#L792-L798)

### `efml_supported_mime_types`

*Filter the possible mime types this plugin could support. This is the list used for the setting in the backend.*

To add files of type "your/mime" with file extension ".yourmime" use this example:

```
add_filter( 'efml_supported_mime_types', function( $list ) {
 $list['your/mime'] = array(
     'label' => 'Title of your mime',
     'ext' => 'yourmime'
 );
 return $list;
} );
```

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$mime_types` | `array<string,array<string,string>>` | List of supported mime types.

**Changelog**

Version | Description
------- | -----------
`1.0.0` | Available since 1.0.0.

Source: [app/Plugin/Helper.php](Plugin/Helper.php), [line 264](Plugin/Helper.php#L264-L283)

### `efml_get_mime_types`

*Filter the list of possible mime types. This is the list used by the plugin during file-checks
and is invisible or editable in the backend.*

To add files of type "your/mime" with file extension ".yourmime" use this example:

```
add_filter( 'efml_get_mime_types', function( $mime_types ) {
 $mime_types[] = 'your/mime';
 return $mime_types;
} );
```

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$mime_types` | `string[]` | List of mime types.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/Plugin/Helper.php](Plugin/Helper.php), [line 461](Plugin/Helper.php#L461-L478)

### `efml_enqueued_file_version`

*Filter the used file version (for JS- and CSS-files, which get enqueued).*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$plugin_version` | `string` | The plugin-version.
`$filepath` | `string` | The absolute path to the requested file.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/Plugin/Helper.php](Plugin/Helper.php), [line 1262](Plugin/Helper.php#L1262-L1270)

### `efml_file_base`

*Filter the allowed base directory for local files.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$base` | `null\|string` | The detected base directory.

**Changelog**

Version | Description
------- | -----------
`5.2.0` | Available since 5.2.0.

Source: [app/Plugin/Helper.php](Plugin/Helper.php), [line 1421](Plugin/Helper.php#L1421-L1427)

### `efml_allow_private_networks`

*Filter whether requests for files to private or reserved networks are allowed.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$allowed` | `bool` | True if they are allowed.

**Changelog**

Version | Description
------- | -----------
`6.2.0` | Available since 6.2.0.

Source: [app/Plugin/Helper.php](Plugin/Helper.php), [line 1499](Plugin/Helper.php#L1499-L1506)

### `efml_url_of_shared_source`

*Filter whether a URL belongs to an external source of another user, so its credentials could be used for it.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$result` | `bool` | True if it belongs to the external source.
`$url` | `string` | The URL.
`$term_id` | `int` | The ID of the external source.

**Changelog**

Version | Description
------- | -----------
`7.0.0` | Available since 7.0.0.

Source: [app/Plugin/Admin/Source_Sharing.php](Plugin/Admin/Source_Sharing.php), [line 320](Plugin/Admin/Source_Sharing.php#L320-L328)

### `efml_help_tabs`

*Filter the list of help tabs with its contents.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<string,mixed>` | List of help tabs.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/Plugin/Admin/Help_System.php](Plugin/Admin/Help_System.php), [line 216](Plugin/Admin/Help_System.php#L216-L222)

### `efml_site_health_endpoints`

*Filter the endpoints for Site Health this plugin is using.*

Hint: these are just arrays, which define the endpoints.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<int,array<string,mixed>>` | List of endpoints.

Source: [app/Plugin/Admin/Site_Health.php](Plugin/Admin/Site_Health.php), [line 85](Plugin/Admin/Site_Health.php#L85-L92)

### `efml_plugin_sources`

*Filter the list of possible plugin sources for services of this plugin.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<int,string>` | List of plugin sources.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/Plugin/Admin/Plugins.php](Plugin/Admin/Plugins.php), [line 453](Plugin/Admin/Plugins.php#L453-L459)

### `efml_directory_translations`

*Filter the translations to use for directory listings.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$translations` | `array<string,mixed>` | List of translations.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/Plugin/Admin/Directory_Listing.php](Plugin/Admin/Directory_Listing.php), [line 748](Plugin/Admin/Directory_Listing.php#L748-L754)

### `efml_source_platform_url`

*Filter the URL of the platform of an external source (e.g. the website of DropBox).*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$platform_url` | `string` | The URL (empty, if not available).
`$term` | `\WP_Term` | The external source.

**Changelog**

Version | Description
------- | -----------
`6.1.0` | Available since 6.1.0.

Source: [app/Plugin/Admin/Directory_Listing.php](Plugin/Admin/Directory_Listing.php), [line 1399](Plugin/Admin/Directory_Listing.php#L1399-L1406)

### `efml_service_plugins`

*Filter the list of available service plugins.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<string,\ExternalFilesInMediaLibrary\Services\Service_Plugin_Base>` | The list.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/Plugin/Admin/Directory_Listing.php](Plugin/Admin/Directory_Listing.php), [line 1598](Plugin/Admin/Directory_Listing.php#L1598-L1604)

### `efml_plugin_row_meta`

*Filter the links in row meta of our plugin in plugin list.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$row_meta` | `array` | List of links.

**Changelog**

Version | Description
------- | -----------
`3.1.0` | Available since 3.1.0.

Source: [app/Plugin/Admin/Admin.php](Plugin/Admin/Admin.php), [line 411](Plugin/Admin/Admin.php#L411-L417)

### `efml_knowledge_base_entries`

*Filter the entries of the knowledge base.*

The first matching entry explains an error message. Add own entries at the start of the list, if they should be
used before the entries of this plugin.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<int,string>` | List of class names, which extend Knowledge_Base_Entry.

**Changelog**

Version | Description
------- | -----------
`7.0.0` | Available since 7.0.0.

Source: [app/Plugin/Knowledge_Base.php](Plugin/Knowledge_Base.php), [line 144](Plugin/Knowledge_Base.php#L144-L153)

### `efml_knowledge_base_groups`

*Filter the groups of the knowledge base. Each group is a tab in the help.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$groups` | `array<string,string>` | List of groups (internal name => title).

**Changelog**

Version | Description
------- | -----------
`7.0.0` | Available since 7.0.0.

Source: [app/Plugin/Knowledge_Base.php](Plugin/Knowledge_Base.php), [line 204](Plugin/Knowledge_Base.php#L204-L210)

### `efml_knowledge_base_text`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$text` |  | 
`$entry` |  | 

Source: [app/Plugin/Knowledge_Base.php](Plugin/Knowledge_Base.php), [line 230](Plugin/Knowledge_Base.php#L230-L230)

### `efml_knowledge_base_entry_for_message`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$name` |  | 
`$message` |  | 

Source: [app/Plugin/Knowledge_Base.php](Plugin/Knowledge_Base.php), [line 297](Plugin/Knowledge_Base.php#L297-L297)

### `efml_statistics_batch_size`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`self::BATCH_SIZE` |  | 

Source: [app/Plugin/Statistics.php](Plugin/Statistics.php), [line 318](Plugin/Statistics.php#L318-L318)

### `efml_files_query`

*This filter is documented in app/ExternalFiles/Files.php*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$query` |  | 

Source: [app/Plugin/Statistics.php](Plugin/Statistics.php), [line 343](Plugin/Statistics.php#L343-L344)

### `efml_sizes_per_service`

*Filter the resulting list of file sizes per service.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$sizes` | `array<string,int>` | List of service name => size in bytes.

**Changelog**

Version | Description
------- | -----------
`5.5.0` | Available since 5.5.0.

Source: [app/Plugin/Statistics.php](Plugin/Statistics.php), [line 558](Plugin/Statistics.php#L558-L564)

### `efml_schedule_our_events`

*Filter the list of our own events,
e.g., to check if all, which are enabled in setting are active.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$our_events` | `array<string,array<string,mixed>>` | List of our own events in WP-cron.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/Plugin/Schedules.php](Plugin/Schedules.php), [line 118](Plugin/Schedules.php#L118-L126)

### `efml_disable_cron_check`

*Disable the additional cron check.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$false` | `bool` | True if check should be disabled.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/Plugin/Schedules.php](Plugin/Schedules.php), [line 144](Plugin/Schedules.php#L144-L150)

### `efml_schedules`

*Add custom schedule-objects to use.*

This must be objects based on ExternalFilesInMediaLibrary\Plugin\Schedules_Base.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list_of_schedules` | `string[]` | List of additional schedules.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/Plugin/Schedules.php](Plugin/Schedules.php), [line 282](Plugin/Schedules.php#L282-L291)

### `efml_is_media_directory`

*Filter whether a directory is used for the uploads of the media library.*

All other directories belong to other plugins: names of their files are not changed and their local files are
kept after the export. Use this hook, if your website saves the files of its media library in own folders.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$is_media_directory` | `bool` | True, if the directory is used for the uploads of the media library.
`$directory` | `string` | The absolute path of the directory, without trailing slash.

**Changelog**

Version | Description
------- | -----------
`7.0.0` | Available since 7.0.0.

Source: [app/ExternalFiles/Upload_Directories.php](ExternalFiles/Upload_Directories.php), [line 146](ExternalFiles/Upload_Directories.php#L146-L156)

### `efml_export_keep_local_files`

*Filter whether the local files of an attachment are kept after its export, as another plugin uses them.*

This is the case for files in the own directories of other plugins. The setting "Do not delete local files"
keeps the local files independent of this hook.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$keep` | `bool` | True to keep the local files.
`$attachment_id` | `int` | The attachment ID.

**Changelog**

Version | Description
------- | -----------
`7.0.0` | Available since 7.0.0.

Source: [app/ExternalFiles/Upload_Directories.php](ExternalFiles/Upload_Directories.php), [line 213](ExternalFiles/Upload_Directories.php#L213-L223)

### `efml_export_is_protected_file`

*Filter whether the direct access to the local file of an attachment is denied.*

Such files are only exported to external sources with prevented direct access and restricted access to their
files. Directories, which are only protected in the configuration of the web server (e.g. nginx), are not
detected: use this hook for them.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$is_protected` | `bool` | True, if the direct access is denied.
`$attachment_id` | `int` | The attachment ID.
`$file` | `string` | The absolute path of the file (empty, if unknown).

**Changelog**

Version | Description
------- | -----------
`7.0.0` | Available since 7.0.0.

Source: [app/ExternalFiles/Upload_Directories.php](ExternalFiles/Upload_Directories.php), [line 265](ExternalFiles/Upload_Directories.php#L265-L277)

### `efml_former_proxy_url_redirect`

*Filter the URL, to which a request for the former proxy URL of a file is redirected. The file has been an
external file before, e.g. before its real import or the restore of an exported file.*

Return an empty string to prevent the redirect.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` | `string` | The actual URL of the file.
`$attachment_id` | `int` | The attachment ID.
`$name` | `string` | The requested name in the proxy.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/Former_Proxy_Urls.php](ExternalFiles/Former_Proxy_Urls.php), [line 286](ExternalFiles/Former_Proxy_Urls.php#L286-L297)

### `efml_image_variant_formats`

*Filter the formats, which could be used as variants of images (mime type => file extension).*

The order is the order of the delivery via the proxy: the first format the browser supports is used.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$formats` | `array<string,string>` | The formats.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/Variants.php](ExternalFiles/Variants.php), [line 80](ExternalFiles/Variants.php#L80-L88)

### `efml_image_variants`

*Filter the variants of an image in other formats (e.g. WebP or AVIF), which exist locally.*

Each entry names the size (or "full" for the image itself), the absolute local path of the variant and its
mime type. Only existing files in the content directory of WordPress in the formats of the hook
"efml_image_variant_formats" are used. Entries with "kind" => "backup" are backups of the plugin (e.g. of
the image before its optimization) in any image format: they are exported, deleted and restored together
with the image, but never delivered. The optional "name" sets the name on the external source, e.g. for
backups with the same name as the file of the image in another directory.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`array()` |  | 
`$attachment_id` | `int` | The attachment ID.
`$paths` | `array<string,string>` | The absolute paths of the files of the image (size name => path).

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/Variants.php](ExternalFiles/Variants.php), [line 114](ExternalFiles/Variants.php#L114-L129)

### `efml_file_types`

*Filter the list of supported file types.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<int,string>` | List of class names for the file type handlers.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/File_Types.php](ExternalFiles/File_Types.php), [line 211](ExternalFiles/File_Types.php#L211-L218)

### `efml_result_objects`

*Filter the list of possible result objects.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<int,string>` | List of result objects.

**Changelog**

Version | Description
------- | -----------
`5.4.0` | Available since 5.4.0.

Source: [app/ExternalFiles/Results.php](ExternalFiles/Results.php), [line 207](ExternalFiles/Results.php#L207-L213)

### `efml_dialog_settings`

*Filter the given settings for the import dialog.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$settings` | `array<string,mixed>` | The requested settings.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/ImportDialog.php](ExternalFiles/ImportDialog.php), [line 107](ExternalFiles/ImportDialog.php#L107-L114)

### `efml_add_dialog`

*Filter the dialog. This is the main handling to extend the import dialog.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$dialog` | `array<string,mixed>` | The dialog configuration.
`$settings` | `array<string,mixed>` | The requested settings.

**Changelog**

Version | Description
------- | -----------
`3.0.0` | Available since 3.0.0.

Source: [app/ExternalFiles/ImportDialog.php](ExternalFiles/ImportDialog.php), [line 154](ExternalFiles/ImportDialog.php#L154-L161)

### `efml_user_settings`

*Filter the possible user settings for import dialog.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$settings` | `array<string,array<string,mixed>>` | List of settings.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/ImportDialog.php](ExternalFiles/ImportDialog.php), [line 362](ExternalFiles/ImportDialog.php#L362-L368)

### `efml_user_settings`

*Filter the possible user settings for import dialog.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$settings` | `array<string,array<string,mixed>>` | List of settings.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/ImportDialog.php](ExternalFiles/ImportDialog.php), [line 431](ExternalFiles/ImportDialog.php#L431-L437)

### `efml_dialog_settings`

*Filter the given settings for the import dialog.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$settings` | `array<string,mixed>` | The requested settings.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/ImportDialog.php](ExternalFiles/ImportDialog.php), [line 703](ExternalFiles/ImportDialog.php#L703-L710)

### `efml_add_dialog`

*Filter the dialog. This is the main handling to extend the import dialog.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$dialog` | `array<string,mixed>` | The dialog configuration.
`$settings` | `array<string,mixed>` | The requested settings.

**Changelog**

Version | Description
------- | -----------
`3.0.0` | Available since 3.0.0.

Source: [app/ExternalFiles/ImportDialog.php](ExternalFiles/ImportDialog.php), [line 715](ExternalFiles/ImportDialog.php#L715-L722)

### `efml_import_dialog_extensions_default`

*Filter the list of default extensions.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<int,string>` | List of names of the default extensions.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/ImportDialog.php](ExternalFiles/ImportDialog.php), [line 807](ExternalFiles/ImportDialog.php#L807-L813)

### `efml_migrations`

*Filter the list of migrations from other offload plugins.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<int,string>` | List of class names of objects, which extend Migration_Base.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/Migrations.php](ExternalFiles/Migrations.php), [line 131](ExternalFiles/Migrations.php#L131-L137)

### `efml_migration_batch_size`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`50` |  | 

Source: [app/ExternalFiles/Migrations.php](ExternalFiles/Migrations.php), [line 439](ExternalFiles/Migrations.php#L439-L439)

### `efml_extension_types`

*Filter the list of supported extension types.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array` | List of supported extension types.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Extension_Types.php](ExternalFiles/Extension_Types.php), [line 73](ExternalFiles/Extension_Types.php#L73-L79)

### `efml_file_prevent_proxied_url`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$true` |  | 
`$instance` |  | 

Source: [app/ExternalFiles/File.php](ExternalFiles/File.php), [line 156](ExternalFiles/File.php#L156-L156)

### `efml_file_public_url`

*Filter the public URL of a URL of an external file.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$public_url` | `string` | The public URL (the given URL, if none is known).
`$url` | `string` | The given URL.
`$instance` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The external file object.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/File.php](ExternalFiles/File.php), [line 206](ExternalFiles/File.php#L206-L214)

### `efml_file_availability`

*Filter and return the availability of an external file.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$this->availability` |  | 
`$instance` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The file object.

**Changelog**

Version | Description
------- | -----------
`1.0.0` | Available since 1.0.0.

Source: [app/ExternalFiles/File.php](ExternalFiles/File.php), [line 349](ExternalFiles/File.php#L349-L357)

### `efml_file_proxy_required`

*Filter whether the given file must be delivered via the proxy, independent of the proxy setting
of its file type.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$required` | `bool` | True if the proxy is required.
`$this` |  | 

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/File.php](ExternalFiles/File.php), [line 533](ExternalFiles/File.php#L533-L541)

### `efml_local_file_name`

*Filter the file name to use, if this file is saved locally.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$file_name` | `string` | The file name.
`$instance` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The external file object.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/File.php](ExternalFiles/File.php), [line 1312](ExternalFiles/File.php#L1312-L1319)

### `efml_attachment_link`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$false` |  | 
`$url` |  | 
`$attachment_id` |  | 

Source: [app/ExternalFiles/Files.php](ExternalFiles/Files.php), [line 268](ExternalFiles/Files.php#L268-L268)

### `efml_files_query`

*Filter the query to load all external files.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$query` | `array<string,mixed>` | The query.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Files.php](ExternalFiles/Files.php), [line 308](ExternalFiles/Files.php#L308-L314)

### `efml_protected_meta_keys`

*Filter the list of post meta keys of this plugin, which are protected against manual changes.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$meta_keys` | `array<int,string>` | List of meta keys.

**Changelog**

Version | Description
------- | -----------
`5.5.0` | Available since 5.5.0.

Source: [app/ExternalFiles/Files.php](ExternalFiles/Files.php), [line 521](ExternalFiles/Files.php#L521-L527)

### `efml_file_platform_url`

*Filter the URL of the platform, where the file is saved (e.g. the website of DropBox).*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$platform_url` | `string` | The URL (empty, if not available).
`$external_file_obj` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The external file object.
`$instance` | `\ExternalFilesInMediaLibrary\ExternalFiles\Files` | The files object.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/Files.php](ExternalFiles/Files.php), [line 790](ExternalFiles/Files.php#L790-L798)

### `efml_files_check_content_type`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$true` |  | 
`$url` |  | 

Source: [app/ExternalFiles/Files.php](ExternalFiles/Files.php), [line 1944](ExternalFiles/Files.php#L1944-L1944)

### `efml_sync_dialog_extensions_default`

*Filter the list of default extensions.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<int,string>` | List of names of the default extensions.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/SynchronizationDialog.php](ExternalFiles/SynchronizationDialog.php), [line 94](ExternalFiles/SynchronizationDialog.php#L94-L100)

### `efml_sync_configure_form`

*Filter the form to configure this external directory.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$form` | `string` | The form HTML-code.
`$term_id` | `int` | The term ID.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/SynchronizationDialog.php](ExternalFiles/SynchronizationDialog.php), [line 190](ExternalFiles/SynchronizationDialog.php#L190-L197)

### `efml_sync_config_dialog`

*Filter the dialog to configure an export.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$dialog` | `array<string,mixed>` | The dialog.
`$term_id` | `int` | The term ID.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/SynchronizationDialog.php](ExternalFiles/SynchronizationDialog.php), [line 233](ExternalFiles/SynchronizationDialog.php#L233-L240)

### `efml_sync_validate_config`

*Run additional tasks to validate given values during saving a new sync configuration.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$false` | `bool` | True to prevent saving.
`$fields` | `array` | List of fields.
`$dialog` | `array` | The response dialog.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/SynchronizationDialog.php](ExternalFiles/SynchronizationDialog.php), [line 292](ExternalFiles/SynchronizationDialog.php#L292-L300)

### `efml_folder_structure_integrations`

*Filter the integrations of folder plugins, which could take over the structure of subdirectories.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<int,mixed>` | List of integrations (objects with Folder_Structure_Interface).

**Changelog**

Version | Description
------- | -----------
`6.1.0` | Available since 6.1.0.

Source: [app/ExternalFiles/Folder_Structure.php](ExternalFiles/Folder_Structure.php), [line 102](ExternalFiles/Folder_Structure.php#L102-L108)

### `efml_import_url`

*Filter the URL to import.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` | `string` | The URL.
`$fields` | `array` | The fields.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Import.php](ExternalFiles/Import.php), [line 188](ExternalFiles/Import.php#L188-L195)

### `efml_prevent_import`

*Prevent import of this single URL.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$false` | `bool` | Return true if normal import should not be started.
`$url` | `string` | The given URL.
`$fields` | `array` | List of fields necessary for the connection.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Import.php](ExternalFiles/Import.php), [line 198](ExternalFiles/Import.php#L198-L209)

### `efml_file_import_user`

*Filter the user_id for a single file during import.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$user_id` | `int` | The title generated by the importer.
`$url` | `string` | The requested external URL.

**Changelog**

Version | Description
------- | -----------
`1.1.0` | Available since 1.1.0

Source: [app/ExternalFiles/Import.php](ExternalFiles/Import.php), [line 352](ExternalFiles/Import.php#L352-L360)

### `efml_prevent_file_import`

*Prevent the import of this file.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$false` | `bool` | Set to true to prevent the import.
`$file_data` | `array` | The file data.
`$url` | `string` | The used URL.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Import.php](ExternalFiles/Import.php), [line 381](ExternalFiles/Import.php#L381-L389)

### `efml_file_import_title`

*Filter the title for a single file during import.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$title` | `string` | The title generated by the importer.
`$file_url` | `string` | The requested external URL.
`$file_data` | `array<string,mixed>` | List of file settings detected by the importer.

**Changelog**

Version | Description
------- | -----------
`1.1.0` | Available since 1.1.0

Source: [app/ExternalFiles/Import.php](ExternalFiles/Import.php), [line 447](ExternalFiles/Import.php#L447-L456)

### `efml_file_import_file_url`

*Filter the URL for a single file during import.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$file_url` | `string` | The file URL.
`$file_data` | `array<string,mixed>` | List of file settings detected by the importer.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0

Source: [app/ExternalFiles/Import.php](ExternalFiles/Import.php), [line 458](ExternalFiles/Import.php#L458-L466)

### `efml_file_import_attachment`

*Filter the attachment settings*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$post_array` | `array<string,mixed>` | The attachment settings.
`$file_url` | `string` | The requested external URL.
`$file_data` | `array<string,mixed>` | List of file settings detected by the importer.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0

Source: [app/ExternalFiles/Import.php](ExternalFiles/Import.php), [line 479](ExternalFiles/Import.php#L479-L488)

### `efml_import_no_external_file`

*Filter whether we import no external files.*

Return true if we only import files in the media library without external URL settings.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$no_external_object` | `bool` | The marker, must be true to import the file of external URL as local file.
`$url` | `string` | The used URL.
`$file_data` | `array<string,mixed>` | The file data.
`$external_file_obj` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The resulting external file (without any configuration yet).

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Import.php](ExternalFiles/Import.php), [line 586](ExternalFiles/Import.php#L586-L600)

### `efml_file_import_error`

*Filter the error, which prevents the import of a single file.*

Return a text to prevent the import of this file. The text is shown as error to the user.
The filter is used before the content of the file is loaded (if the protocol supports it)
and before the file is saved in the media library.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`''` |  | 
`$file_data` | `array<string,mixed>` | The file data.
`$url` | `string` | The URL used for the import.

**Changelog**

Version | Description
------- | -----------
`5.6.0` | Available since 5.6.0.

Source: [app/ExternalFiles/Import.php](ExternalFiles/Import.php), [line 726](ExternalFiles/Import.php#L726-L738)

### `efml_user_agent`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$string_to_add` |  | 

Source: [app/ExternalFiles/Import.php](ExternalFiles/Import.php), [line 1111](ExternalFiles/Import.php#L1111-L1111)

### `efml_export_file_filename`

*File the filename for JSON-download of single file.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$filename` | `string` | The generated filename.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Extensions/Import_Export.php](ExternalFiles/Extensions/Import_Export.php), [line 353](ExternalFiles/Extensions/Import_Export.php#L353-L360)

### `efml_file_size_limits_services_without_size`

*Filter the list of services, whose files do not have a file size. They do not get settings for the
limits of the file size.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<int,string>` | List of service names.

**Changelog**

Version | Description
------- | -----------
`5.6.0` | Available since 5.6.0.

Source: [app/ExternalFiles/Extensions/File_Size_Limits.php](ExternalFiles/Extensions/File_Size_Limits.php), [line 316](ExternalFiles/Extensions/File_Size_Limits.php#L316-L323)

### `efml_file_size_limits`

*Filter the limits for the file size of a single file.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$limits` | `array{min: array{size: int, source: string}, max: array{size: int, source: string}}` | The limits (in bytes) with their source.
`$mime_type` | `string` | The mime type of the file (empty if not known).
`$service` | `string` | The name of the used service (empty if no service is used).

**Changelog**

Version | Description
------- | -----------
`5.6.0` | Available since 5.6.0.

Source: [app/ExternalFiles/Extensions/File_Size_Limits.php](ExternalFiles/Extensions/File_Size_Limits.php), [line 463](ExternalFiles/Extensions/File_Size_Limits.php#L463-L471)

### `efml_import_job_id`

*Filter the job ID for the files of this import, e.g. to use one job for all files of a directory, which
are imported one by one.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`uniqid('', true)` |  | 

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/Extensions/Jobs.php](ExternalFiles/Extensions/Jobs.php), [line 108](ExternalFiles/Extensions/Jobs.php#L108-L115)

### `efml_import_options`

*Filter the options used for import of this URL via queue.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$options` | `array` | List of options.
`$url` | `string` | The used URL.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Extensions/Queue.php](ExternalFiles/Extensions/Queue.php), [line 396](ExternalFiles/Extensions/Queue.php#L396-L403)

### `efml_queue_urls`

*Filter the list of URLs from the queue before they are processed.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$urls_to_import` | `array` | List of URLs to import from the queue.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Extensions/Queue.php](ExternalFiles/Extensions/Queue.php), [line 464](ExternalFiles/Extensions/Queue.php#L464-L470)

### `efml_queue_retry_delays`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$delays` |  | 
`$type` |  | 

Source: [app/ExternalFiles/Extensions/Queue.php](ExternalFiles/Extensions/Queue.php), [line 1573](ExternalFiles/Extensions/Queue.php#L1573-L1573)

### `efml_export_queue_max_attempts`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`3` |  | 
`$attachment_id` |  | 

Source: [app/ExternalFiles/Extensions/Queue.php](ExternalFiles/Extensions/Queue.php), [line 1827](ExternalFiles/Extensions/Queue.php#L1827-L1827)

### `efml_deletion_queue_max_attempts`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`5` |  | 
`$term_id` |  | 

Source: [app/ExternalFiles/Extensions/Queue.php](ExternalFiles/Extensions/Queue.php), [line 2010](ExternalFiles/Extensions/Queue.php#L2010-L2010)

### `efml_private_files_lifetime`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$lifetime` |  | 

Source: [app/ExternalFiles/Private_Files.php](ExternalFiles/Private_Files.php), [line 151](ExternalFiles/Private_Files.php#L151-L151)

### `efml_private_file_signed_url`

*Filter the signed URL for a private file.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` | `string` | The signed URL (empty, if not available).
`$external_file_obj` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The external file object.
`$start` | `int` | The start of the validity as timestamp.
`$expires` | `int` | The end of the validity as timestamp.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/Private_Files.php](ExternalFiles/Private_Files.php), [line 215](ExternalFiles/Private_Files.php#L215-L224)

### `efml_local_url_hooks`

*Filter the hooks, whose content is checked for local URLs of exported and migrated files and, since 7.0.0, for the
URLs of external files (see Content_Urls), if the complete page could not be changed.*

Template parts of block themes (e.g. header and footer) are checked since 6.2.0. The templates themselves
are not checked, as they have no hook for their whole content: requests for their local URLs are redirected.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`array('the_content', 'the_excerpt', 'widget_text_content', 'widget_block_content', 'theme_mod_header_image', 'theme_mod_background_image', 'wp_get_custom_css', 'render_block_core/template-part')` |  | 

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/Local_Urls.php](ExternalFiles/Local_Urls.php), [line 175](ExternalFiles/Local_Urls.php#L175-L185)

### `efml_local_urls_backfill_size`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`500` |  | 

Source: [app/ExternalFiles/Local_Urls.php](ExternalFiles/Local_Urls.php), [line 386](ExternalFiles/Local_Urls.php#L386-L386)

### `efml_redirect_missing_uploads`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$true` |  | 
`$file` |  | 

Source: [app/ExternalFiles/Local_Urls.php](ExternalFiles/Local_Urls.php), [line 622](ExternalFiles/Local_Urls.php#L622-L622)

### `efml_tcp_protocols`

*Filter the protocols.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$tcp_protocols` | `array<string,int>` | List of protocols of this object (e.g., 'http' or 'ftp').
`$instance` | `\ExternalFilesInMediaLibrary\ExternalFiles\Protocol_Base` | The actual object.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Protocol_Base.php](ExternalFiles/Protocol_Base.php), [line 115](ExternalFiles/Protocol_Base.php#L115-L122)

### `efml_file_list_page_size`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`500` |  | 
`$instance` |  | 

Source: [app/ExternalFiles/Protocol_Base.php](ExternalFiles/Protocol_Base.php), [line 294](ExternalFiles/Protocol_Base.php#L294-L294)

### `efml_include_subdirectories`

*Filter whether the files of subdirectories should be used.*

The setting of the synchronization uses this filter during a synchronization.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$default` | `bool` | True to use the files of subdirectories (the default of the protocol or the service).
`$url` | `string` | The URL of the directory.
`$instance` | `\ExternalFilesInMediaLibrary\ExternalFiles\Protocol_Base\|null` | The protocol object, null if the files are not listed via a protocol (e.g. in archives).

**Changelog**

Version | Description
------- | -----------
`6.1.0` | Available since 6.1.0.

Source: [app/ExternalFiles/Protocol_Base.php](ExternalFiles/Protocol_Base.php), [line 406](ExternalFiles/Protocol_Base.php#L406-L416)

### `efml_subdirectories_max_depth`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`10` |  | 
`$instance` |  | 

Source: [app/ExternalFiles/Protocol_Base.php](ExternalFiles/Protocol_Base.php), [line 441](ExternalFiles/Protocol_Base.php#L441-L441)

### `efml_subdirectories_excluded`

*Filter the names of the directories, which are never used as subdirectories.*

The list is used for each protocol (e.g. FTP, SFTP or local directories). Use the protocol object or its
name to change the list for a single service.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<int,string>` | List of directory names.
`$instance` | `\ExternalFilesInMediaLibrary\ExternalFiles\Protocol_Base` | The protocol object.

**Changelog**

Version | Description
------- | -----------
`6.1.0` | Available since 6.1.0.

Source: [app/ExternalFiles/Protocol_Base.php](ExternalFiles/Protocol_Base.php), [line 462](ExternalFiles/Protocol_Base.php#L462-L472)

### `efml_protocol_import_allowed`

*Filter whether files could be imported with this protocol in the actual request.*

Return true to allow the import of URLs of this protocol for users without the capability of its service,
like before version 6.2.0.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$allowed` | `bool` | True if the import is allowed.
`$this` |  | 
`$service_name` | `string` | The name of the service.

**Changelog**

Version | Description
------- | -----------
`6.2.0` | Available since 6.2.0.

Source: [app/ExternalFiles/Protocol_Base.php](ExternalFiles/Protocol_Base.php), [line 825](ExternalFiles/Protocol_Base.php#L825-L837)

### `efml_duplicate_check`

*Filter to prevent duplicate check.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$false` | `bool` | Must be true to prevent check.
`$url` | `string` | The used URL.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Protocol_Base.php](ExternalFiles/Protocol_Base.php), [line 913](ExternalFiles/Protocol_Base.php#L913-L920)

### `efml_mime_type_for_multiple_files`

*Filter whether the given mime type could provide multiple files.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$false` | `bool` | Set to true for URL with multiple files.
`$mime_type` | `string` | The given mime type.
`$url` | `string` | The used URL.

**Changelog**

Version | Description
------- | -----------
`4.0.0` | Available since 4.0.0.

Source: [app/ExternalFiles/Protocol_Base.php](ExternalFiles/Protocol_Base.php), [line 1111](ExternalFiles/Protocol_Base.php#L1111-L1120)

### `efml_tools`

*Filter the list of main tools for external files.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<int,string>` | List of tools.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Tools.php](ExternalFiles/Tools.php), [line 118](ExternalFiles/Tools.php#L118-L124)

### `efml_url_index_backfill_size`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`500` |  | 

Source: [app/ExternalFiles/Url_Index.php](ExternalFiles/Url_Index.php), [line 329](ExternalFiles/Url_Index.php#L329-L329)

### `efml_external_files_infos`

*Filter list of files during this import.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$files` | `array<int,array<string,mixed>>` | List of files.
`$instance` | `\ExternalFilesInMediaLibrary\ExternalFiles\Protocol_Base` | The import object.

**Changelog**

Version | Description
------- | -----------
`3.0.0` | Available since 3.0.0

Source: [app/ExternalFiles/Protocols/Sftp.php](ExternalFiles/Protocols/Sftp.php), [line 407](ExternalFiles/Protocols/Sftp.php#L407-L414)

### `efml_external_file_infos`

*Filter the data of a single file during import.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$results` | `array` | List of detected file settings.
`$url` | `string` | The requested external URL.
`$response_headers` | `array` | The response header.

**Changelog**

Version | Description
------- | -----------
`1.1.0` | Available since 1.1.0

Source: [app/ExternalFiles/Protocols/Sftp.php](ExternalFiles/Protocols/Sftp.php), [line 546](ExternalFiles/Protocols/Sftp.php#L546-L555)

### `efml_filter_file_response`

*Filter the file with custom import methods.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$files` |  | 
`$url` | `string` | The URL to import.
`$instance` | `\ExternalFilesInMediaLibrary\ExternalFiles\Protocols\File` | The actual protocol object.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Protocols/File.php](ExternalFiles/Protocols/File.php), [line 69](ExternalFiles/Protocols/File.php#L69-L77)

### `efml_external_files_infos`

*Filter list of files during this import.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$files` | `array<int,array<string,mixed>>` | List of files.
`$instance` | `\ExternalFilesInMediaLibrary\ExternalFiles\Protocol_Base` | The import object.
`$url` | `string` | The used URL.

**Changelog**

Version | Description
------- | -----------
`3.0.0` | Available since 3.0.0

Source: [app/ExternalFiles/Protocols/File.php](ExternalFiles/Protocols/File.php), [line 236](ExternalFiles/Protocols/File.php#L236-L244)

### `efml_file_check_existence`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$true` |  | 
`$file_path` |  | 

Source: [app/ExternalFiles/Protocols/File.php](ExternalFiles/Protocols/File.php), [line 408](ExternalFiles/Protocols/File.php#L408-L408)

### `efml_external_file_infos`

*Filter the data of a single file during import.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$results` | `array<string,mixed>` | List of detected file settings.
`$file_path` |  | 
`$response_headers` | `array<string,mixed>` | The response header.

**Changelog**

Version | Description
------- | -----------
`1.1.0` | Available since 1.1.0

Source: [app/ExternalFiles/Protocols/File.php](ExternalFiles/Protocols/File.php), [line 473](ExternalFiles/Protocols/File.php#L473-L482)

### `efml_save_temp_file`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$true` |  | 
`$url` |  | 

Source: [app/ExternalFiles/Protocols/File.php](ExternalFiles/Protocols/File.php), [line 567](ExternalFiles/Protocols/File.php#L567-L567)

### `efml_file_base`

*Filter the allowed base directory for local files.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$base` | `null\|string` | The detected base directory.

**Changelog**

Version | Description
------- | -----------
`5.2.0` | Available since 5.2.0.

Source: [app/ExternalFiles/Protocols/File.php](ExternalFiles/Protocols/File.php), [line 720](ExternalFiles/Protocols/File.php#L720-L726)

### `efml_check_url_before`

*Filter the URL before we check it.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` | `string` | The URL.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available 5.0.0.

Source: [app/ExternalFiles/Protocols/Http.php](ExternalFiles/Protocols/Http.php), [line 71](ExternalFiles/Protocols/Http.php#L71-L77)

### `efml_check_url`

*Filter the resulting for checking an external URL.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$return` | `bool` | The result of this check.
`$url` | `string` | The requested external URL.

**Changelog**

Version | Description
------- | -----------
`1.1.0` | Available since 1.1.0

Source: [app/ExternalFiles/Protocols/Http.php](ExternalFiles/Protocols/Http.php), [line 92](ExternalFiles/Protocols/Http.php#L92-L100)

### `efml_http_check_content_type_existence`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$true` |  | 
`$url` |  | 

Source: [app/ExternalFiles/Protocols/Http.php](ExternalFiles/Protocols/Http.php), [line 139](ExternalFiles/Protocols/Http.php#L139-L139)

### `efml_http_check_content_type`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$true` |  | 
`$url` |  | 

Source: [app/ExternalFiles/Protocols/Http.php](ExternalFiles/Protocols/Http.php), [line 158](ExternalFiles/Protocols/Http.php#L158-L158)

### `efml_check_url_availability`

*Filter the result of checking an external URL.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$return` | `bool` | The result of this check.
`$url` | `string` | The requested external URL.

**Changelog**

Version | Description
------- | -----------
`1.1.0` | Available since 1.1.0

Source: [app/ExternalFiles/Protocols/Http.php](ExternalFiles/Protocols/Http.php), [line 170](ExternalFiles/Protocols/Http.php#L170-L178)

### `efml_http_header_response`

*Filter the HTTP header response for an external URL.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$response` | `array\|\WP_Error` | The response.
`$instance` | `\ExternalFilesInMediaLibrary\ExternalFiles\Protocols\HTTP` | The actual object.
`$url` | `string` | The requested URL.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Protocols/Http.php](ExternalFiles/Protocols/Http.php), [line 209](ExternalFiles/Protocols/Http.php#L209-L217)

### `efml_filter_url_response`

*Filter the URL with custom import methods.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$results` |  | 
`$this->get_url()` |  | 
`$instance` | `\ExternalFilesInMediaLibrary\ExternalFiles\Protocols\Http` | The actual protocol object.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Protocols/Http.php](ExternalFiles/Protocols/Http.php), [line 263](ExternalFiles/Protocols/Http.php#L263-L271)

### `efml_http_directory_regex`

*Filter the content with regex via HTTP-protocol.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$matches` |  | 
`$content` | `string` | The content to parse.
`$url` | `string` | The used URL.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Protocols/Http.php](ExternalFiles/Protocols/Http.php), [line 331](ExternalFiles/Protocols/Http.php#L331-L342)

### `efml_external_files_infos`

*Filter list of files during this import.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$files` | `array<int,array<string,mixed>>` | List of files.
`$instance` | `\ExternalFilesInMediaLibrary\ExternalFiles\Protocol_Base` | The import object.

**Changelog**

Version | Description
------- | -----------
`3.0.0` | Available since 3.0.0

Source: [app/ExternalFiles/Protocols/Http.php](ExternalFiles/Protocols/Http.php), [line 494](ExternalFiles/Protocols/Http.php#L494-L501)

### `efml_external_file_infos`

*Filter the data of a single file during import.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$results` | `array<string,mixed>` | List of detected file settings.
`$url` | `string` | The requested external URL.
`$response_headers` | `array<string,mixed>` | The response header.

**Changelog**

Version | Description
------- | -----------
`1.1.0` | Available since 1.1.0

Source: [app/ExternalFiles/Protocols/Http.php](ExternalFiles/Protocols/Http.php), [line 591](ExternalFiles/Protocols/Http.php#L591-L600)

### `efml_http_ssl`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$true` |  | 
`$url` |  | 

Source: [app/ExternalFiles/Protocols/Http.php](ExternalFiles/Protocols/Http.php), [line 687](ExternalFiles/Protocols/Http.php#L687-L687)

### `efml_http_save_local`

*Filter if an HTTP-file should be saved local or not.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$result` | `bool` | True if file should be saved local.
`$url` | `string` | The used URL.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Protocols/Http.php](ExternalFiles/Protocols/Http.php), [line 705](ExternalFiles/Protocols/Http.php#L705-L712)

### `efml_http_ssl`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$true` |  | 
`$url` |  | 

Source: [app/ExternalFiles/Protocols/Http.php](ExternalFiles/Protocols/Http.php), [line 743](ExternalFiles/Protocols/Http.php#L743-L743)

### `efml_http_save_local`

*Filter whether the HTTP-file should be saved local or not.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$result` | `bool` | True if file should be saved local.
`$url` | `string` | The used URL.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Protocols/Http.php](ExternalFiles/Protocols/Http.php), [line 756](ExternalFiles/Protocols/Http.php#L756-L764)

### `efml_http_header_args`

*Filter the resulting header.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$args` | `array<string,mixed>` | List of headers.
`$instance` | `\ExternalFilesInMediaLibrary\ExternalFiles\Protocols\HTTP` | The protocol object.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Protocols/Http.php](ExternalFiles/Protocols/Http.php), [line 799](ExternalFiles/Protocols/Http.php#L799-L806)

### `efml_http_states`

*Filter the list of allowed http states.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<int,int>` | List of http states.
`$url` | `string` | The requested URL.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Protocols/Http.php](ExternalFiles/Protocols/Http.php), [line 836](ExternalFiles/Protocols/Http.php#L836-L843)

### `efml_locale_file_check`

*Filter to prevent locale file check.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$false` | `bool` | Must be true to prevent check.
`$url` | `string` | The used URL.

**Changelog**

Version | Description
------- | -----------
`3.0.0` | Available since 3.0.0.

Source: [app/ExternalFiles/Protocols/Http.php](ExternalFiles/Protocols/Http.php), [line 868](ExternalFiles/Protocols/Http.php#L868-L875)

### `efml_save_temp_file`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$true` |  | 
`$url` |  | 

Source: [app/ExternalFiles/Protocols/Http.php](ExternalFiles/Protocols/Http.php), [line 973](ExternalFiles/Protocols/Http.php#L973-L973)

### `efml_http_temp_file`

*Filter the temporary file for the given URL before it is downloaded via HTTP.*

Return the absolute path of a temporary file to use it instead of the download, e.g. if a service could
load the file via its API.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`null` |  | 
`$url` | `string` | The given URL.
`$instance` | `\ExternalFilesInMediaLibrary\ExternalFiles\Protocols\Http` | The protocol object.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/Protocols/Http.php](ExternalFiles/Protocols/Http.php), [line 982](ExternalFiles/Protocols/Http.php#L982-L993)

### `efml_check_url`

*Filter the resulting for checking an external URL.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$return` | `bool` | The result of this check.
`$this->get_url()` |  | 

**Changelog**

Version | Description
------- | -----------
`1.1.0` | Available since 1.1.0

Source: [app/ExternalFiles/Protocols/Ftp.php](ExternalFiles/Protocols/Ftp.php), [line 122](ExternalFiles/Protocols/Ftp.php#L122-L130)

### `efml_external_files_infos`

*Filter list of files during this import.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$files` | `array<int,array<string,mixed>>` | List of files.
`$instance` | `\ExternalFilesInMediaLibrary\ExternalFiles\Protocol_Base` | The import object.

**Changelog**

Version | Description
------- | -----------
`3.0.0` | Available since 3.0.0

Source: [app/ExternalFiles/Protocols/Ftp.php](ExternalFiles/Protocols/Ftp.php), [line 463](ExternalFiles/Protocols/Ftp.php#L463-L470)

### `efml_external_file_infos`

*Filter the data of a single file during import.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$results` | `array` | List of detected file settings.
`$file_path` |  | 
`$response_headers` | `array` | The response header.

**Changelog**

Version | Description
------- | -----------
`1.1.0` | Available since 1.1.0

Source: [app/ExternalFiles/Protocols/Ftp.php](ExternalFiles/Protocols/Ftp.php), [line 554](ExternalFiles/Protocols/Ftp.php#L554-L563)

### `efml_ftp_use_pasv_address`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$use_pasv_address` |  | 
`$url` |  | 

Source: [app/ExternalFiles/Protocols/Ftp.php](ExternalFiles/Protocols/Ftp.php), [line 690](ExternalFiles/Protocols/Ftp.php#L690-L690)

### `efml_save_temp_file`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$true` |  | 
`$url` |  | 

Source: [app/ExternalFiles/Protocols/Ftp.php](ExternalFiles/Protocols/Ftp.php), [line 760](ExternalFiles/Protocols/Ftp.php#L760-L760)

### `efml_replace_content_urls`

*Filter whether the URLs of external files are replaced in the output of the actual request.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$allowed` | `bool` | True to replace them.

**Changelog**

Version | Description
------- | -----------
`7.0.0` | Available since 7.0.0.

Source: [app/ExternalFiles/Content_Urls.php](ExternalFiles/Content_Urls.php), [line 129](ExternalFiles/Content_Urls.php#L129-L136)

### `efml_content_url`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$target` |  | 
`$url` |  | 
`$attachment_id` |  | 

Source: [app/ExternalFiles/Content_Urls.php](ExternalFiles/Content_Urls.php), [line 348](ExternalFiles/Content_Urls.php#L348-L348)

### `efml_export_dialog_extensions_default`

*Filter the list of default extensions.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<int,string>` | List of names of the default extensions.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/ExportDialog.php](ExternalFiles/ExportDialog.php), [line 94](ExternalFiles/ExportDialog.php#L94-L100)

### `efml_export_config_dialog`

*Filter the dialog to configure an export.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$dialog` | `array<string,mixed>` | The dialog.
`$term_id` | `int` | The term ID.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/ExportDialog.php](ExternalFiles/ExportDialog.php), [line 222](ExternalFiles/ExportDialog.php#L222-L229)

### `efml_export_save_config_dialog`

*Filter the dialog after saving an updated export configuration.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$dialog` | `array` | The dialog.
`$term_id` | `int` | The term ID.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/ExportDialog.php](ExternalFiles/ExportDialog.php), [line 361](ExternalFiles/ExportDialog.php#L361-L368)

### `efml_export_configuration_url_state`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$result` |  | 
`$url` |  | 

Source: [app/ExternalFiles/ExportDialog.php](ExternalFiles/ExportDialog.php), [line 422](ExternalFiles/ExportDialog.php#L422-L422)

### `efml_export_delete_local_files_later`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$later` |  | 
`$attachment_id` |  | 

Source: [app/ExternalFiles/New_Uploads.php](ExternalFiles/New_Uploads.php), [line 162](ExternalFiles/New_Uploads.php#L162-L162)

### `efml_export_actions`

*Filter the actions for export handlings on the external source terms.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$actions` | `array<int,string>` | The action.
`$term_id` | `int` | The term ID.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Export.php](ExternalFiles/Export.php), [line 784](ExternalFiles/Export.php#L784-L791)

### `efml_export_source_usable`

*Filter whether an external source could be used for exports at the moment.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$result` | `bool` | True if it could be used.
`$term_id` | `int` | The ID of the external source.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/Export.php](ExternalFiles/Export.php), [line 1134](ExternalFiles/Export.php#L1134-L1141)

### `efml_export_check_sources_on_screen`

*Filter whether the external sources for the export are checked on the actual page in the backend.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$is_screen` | `bool` | True, if they are checked.
`$screen` | `\WP_Screen` | The actual page.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/Export.php](ExternalFiles/Export.php), [line 1275](ExternalFiles/Export.php#L1275-L1282)

### `efml_export_prevent_reason`

*Filter the reason, why the export of a file is prevented via the hook "efml_prevent_export" or
"efml_prevent_export_on_service". It is shown in the log.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$reason` | `string` | The reason (a sentence) or an empty string.
`$external_file_obj` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The file object.
`$term_id` | `int` | The ID of the external source or 0.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/Export.php](ExternalFiles/Export.php), [line 1510](ExternalFiles/Export.php#L1510-L1519)

### `efml_export_is_upload`

*Filter whether the metadata of an attachment are created for an upload, which is exported then.*

Return true to export also existing local files, whose metadata are created again (e.g. by a plugin to
regenerate the sizes of images), like before version 6.0.0.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$is_upload` | `bool` | True if this is an upload.
`$attachment_id` | `int` | The attachment ID.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/Export.php](ExternalFiles/Export.php), [line 1590](ExternalFiles/Export.php#L1590-L1600)

### `efml_prevent_export`

*Filter whether the given file should be exported.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$false` | `bool` | True for prevent the export.
`$external_file_obj` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The external file object to use.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Export.php](ExternalFiles/Export.php), [line 1644](ExternalFiles/Export.php#L1644-L1651)

### `efml_prevent_export_on_service`

*Filter whether the given file should be exported.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$false` | `bool` | True for prevent the export.
`$external_file_obj` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The external file object to use.
`$term_id` | `int` | The ID of the external source.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Export.php](ExternalFiles/Export.php), [line 1798](ExternalFiles/Export.php#L1798-L1806)

### `efml_prevent_export`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$false` |  | 
`$external_file_obj` |  | 

Source: [app/ExternalFiles/Export.php](ExternalFiles/Export.php), [line 2398](ExternalFiles/Export.php#L2398-L2398)

### `efml_export_object`

*Filter the detected service object for export views.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$listing_obj` | `object\|false` | The object.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Export.php](ExternalFiles/Export.php), [line 2912](ExternalFiles/Export.php#L2912-L2918)

### `efml_export_unique_filename_max_tries`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`100` |  | 
`$filename` |  | 

Source: [app/ExternalFiles/Export.php](ExternalFiles/Export.php), [line 3387](ExternalFiles/Export.php#L3387-L3387)

### `efml_export_cache_control`

*Filter the value of the header "Cache-Control" for exported files.*

Used by services, which save it with the file (e.g. AWS S3 and Google Cloud Storage). Return an empty
string to save no value.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$cache_control` | `string` | The value of the header.
`$attachment_id` | `int` | The attachment ID.
`$is_private` | `bool` | Whether the file is saved privately.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/Export.php](ExternalFiles/Export.php), [line 3684](ExternalFiles/Export.php#L3684-L3695)

### `efml_export_private`

*Filter whether files should be saved privately on the given external source.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$private` | `bool` | True if files should be saved privately.
`$term_id` | `int` | The term ID of the external source.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/Export.php](ExternalFiles/Export.php), [line 3719](ExternalFiles/Export.php#L3719-L3726)

### `efml_export_folder_placeholders`

*Filter the placeholders for the structure of the folders for exported files.*

Each placeholder must be replaced via the hook "efml_export_folder".

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$placeholders` | `array<string,string>` | List of placeholders (without "%") with their labels.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/Export.php](ExternalFiles/Export.php), [line 3765](ExternalFiles/Export.php#L3765-L3773)

### `efml_export_folder`

*Filter the folder for an exported file.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$folder` | `string` | The folder (e.g. "2026/11").
`$attachment_id` | `int` | The attachment ID (0 for a new file, which is uploaded now).
`$export_time` | `int` | The time of the export.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/Export.php](ExternalFiles/Export.php), [line 3840](ExternalFiles/Export.php#L3840-L3848)

### `efml_export_check_filename_on_target`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$true` |  | 
`$term_id` |  | 

Source: [app/ExternalFiles/Export.php](ExternalFiles/Export.php), [line 3903](ExternalFiles/Export.php#L3903-L3903)

### `efml_export_large_file_size`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$size` |  | 

Source: [app/ExternalFiles/Export.php](ExternalFiles/Export.php), [line 4284](ExternalFiles/Export.php#L4284-L4284)

### `efml_export_in_background`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$true` |  | 

Source: [app/ExternalFiles/Export.php](ExternalFiles/Export.php), [line 4335](ExternalFiles/Export.php#L4335-L4335)

### `efml_export_upload_delay`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`0` |  | 
`$attachment_id` |  | 

Source: [app/ExternalFiles/Delayed_Uploads.php](ExternalFiles/Delayed_Uploads.php), [line 142](ExternalFiles/Delayed_Uploads.php#L142-L142)

### `efml_export_upload_ready`

*Filter whether other plugins have finished their work with the local files of an upload.*

The export is postponed by 5 minutes, if not, but one hour after the upload at most.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`!$this->is_busy($attachment_id)` |  | 
`$attachment_id` | `int` | The attachment ID.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/Delayed_Uploads.php](ExternalFiles/Delayed_Uploads.php), [line 345](ExternalFiles/Delayed_Uploads.php#L345-L354)

### `efml_filter_options`

*Filter the possible options.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$options` | `array<string,string>` | The list of possible options.

**Changelog**

Version | Description
------- | -----------
`4.0.0` | Available since 4.0.0.

Source: [app/ExternalFiles/Tables.php](ExternalFiles/Tables.php), [line 148](ExternalFiles/Tables.php#L148-L154)

### `efml_table_column_file_source_dialog`

*Filter the dialog for this file info.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$dialog` | `array<string,mixed>` | The dialog.
`$external_file_obj` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The external file object.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Tables.php](ExternalFiles/Tables.php), [line 716](ExternalFiles/Tables.php#L716-L723)

### `efml_table_column_source_title`

*Filter the title for show in source column in the media table for external files.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$title` | `string` | The title to use.
`$attachment_id` | `int` | The post ID of the attachment.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Tables.php](ExternalFiles/Tables.php), [line 728](ExternalFiles/Tables.php#L728-L735)

### `efml_import_info_timeout`

*Filter the timeout for the AJAX-info-request.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$info_timeout` | `int` | The timeout in ms (default 200ms).

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Synchronization.php](ExternalFiles/Synchronization.php), [line 354](ExternalFiles/Synchronization.php#L354-L360)

### `efml_prevent_sync`

*Filter whether the given URL should be synchronized.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$false` | `bool` | True for prevent the synchronization.
`$url` | `string` | The URL to synchronize.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Synchronization.php](ExternalFiles/Synchronization.php), [line 801](ExternalFiles/Synchronization.php#L801-L811)

### `efml_sync_listing_complete`

*Filter whether the files of the external source could be listed completely during the synchronization.*

Only then files, which are not in the list, are deleted. By default, this is the case if any file has been
imported. Services, which skip unchanged files, use it to mark a complete list without imported files.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$import_result` | `bool` | True if the files could be listed completely.
`$url` | `string` | The URL of the external source.
`$term_id` | `int` | The ID of the external source.

**Changelog**

Version | Description
------- | -----------
`6.1.0` | Available since 6.1.0.

Source: [app/ExternalFiles/Synchronization.php](ExternalFiles/Synchronization.php), [line 950](ExternalFiles/Synchronization.php#L950-L961)

### `efml_sync_lock_timeout`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`HOUR_IN_SECONDS` |  | 
`$term_id` |  | 

Source: [app/ExternalFiles/Synchronization.php](ExternalFiles/Synchronization.php), [line 1140](ExternalFiles/Synchronization.php#L1140-L1140)

### `efml_sync_supports_subdirectories`

*Filter whether the files of subdirectories could be used during the synchronization of the given external source.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$supports` | `bool` | True if subdirectories are supported.
`$term_id` | `int` | The ID of the external source.

**Changelog**

Version | Description
------- | -----------
`6.1.0` | Available since 6.1.0.

Source: [app/ExternalFiles/Synchronization.php](ExternalFiles/Synchronization.php), [line 1560](ExternalFiles/Synchronization.php#L1560-L1567)

### `efml_sync_subdirectories_default`

*Filter whether the files of subdirectories are used by default during the synchronization of the given
external source (the default of its service).*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$default` | `bool` | True if subdirectories are used by default.
`$term_id` | `int` | The ID of the external source.

**Changelog**

Version | Description
------- | -----------
`6.1.0` | Available since 6.1.0.

Source: [app/ExternalFiles/Synchronization.php](ExternalFiles/Synchronization.php), [line 1586](ExternalFiles/Synchronization.php#L1586-L1594)

### `efml_sync_prevent_deletion`

*Filter whether the deletion of a synchronized file in the media library is prevented.*

It is only prevented if the option "Delete synchronized files" is enabled.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$prevent` | `bool` | True to prevent the deletion.
`$post` | `\WP_Post` | The attachment.

**Changelog**

Version | Description
------- | -----------
`6.1.0` | Available since 6.1.0.

Source: [app/ExternalFiles/Synchronization.php](ExternalFiles/Synchronization.php), [line 2551](ExternalFiles/Synchronization.php#L2551-L2562)

### `efml_local_copies_file_usable`

*Filter whether an exported file is usable on its external source, before its local copies are deleted.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$result` | `bool` | True if the file has been loaded from its external source.
`$external_file_obj` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The external file object.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/Local_Copies.php](ExternalFiles/Local_Copies.php), [line 363](ExternalFiles/Local_Copies.php#L363-L370)

### `efml_content_files`

*Filter the URLs of files, which have been found in a text.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$files` | `array<string,bool>` | The URLs. The value is false, if it is unknown whether it is a file.
`$text` | `string` | The text.

**Changelog**

Version | Description
------- | -----------
`7.0.0` | Available since 7.0.0.

Source: [app/ExternalFiles/Content_Scan.php](ExternalFiles/Content_Scan.php), [line 517](ExternalFiles/Content_Scan.php#L517-L525)

### `efml_content_scan_post_types`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$post_types` |  | 

Source: [app/ExternalFiles/Content_Scan.php](ExternalFiles/Content_Scan.php), [line 753](ExternalFiles/Content_Scan.php#L753-L753)

### `efml_local_work_information_callers`

*Filter the functions, which request the path of the original image of an exported image only for
information (e.g. its name). For them, the files are not downloaded.*

Use "Class::method" for methods.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$callers` | `array<int,string>` | The list of functions and methods.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/Local_Work.php](ExternalFiles/Local_Work.php), [line 149](ExternalFiles/Local_Work.php#L149-L158)

### `efml_local_work_allowed`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$allowed` |  | 
`$attachment_id` |  | 

Source: [app/ExternalFiles/Local_Work.php](ExternalFiles/Local_Work.php), [line 226](ExternalFiles/Local_Work.php#L226-L226)

### `efml_sync_run_timeout`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`DAY_IN_SECONDS` |  | 
`$run` |  | 

Source: [app/ExternalFiles/Import_Runs.php](ExternalFiles/Import_Runs.php), [line 1202](ExternalFiles/Import_Runs.php#L1202-L1202)

### `efml_import_options`

*Filter the options used for the import of this URL. Same as for the queue.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`array()` |  | 
`$url` | `string` | The used URL.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Import_Runs.php](ExternalFiles/Import_Runs.php), [line 1237](ExternalFiles/Import_Runs.php#L1237-L1244)

### `efml_import_run_time_limit`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`20` |  | 

Source: [app/ExternalFiles/Import_Runs.php](ExternalFiles/Import_Runs.php), [line 1353](ExternalFiles/Import_Runs.php#L1353-L1353)

### `efml_background_import_threshold`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`500` |  | 

Source: [app/ExternalFiles/Import_Runs.php](ExternalFiles/Import_Runs.php), [line 1380](ExternalFiles/Import_Runs.php#L1380-L1380)

### `efml_background_import_direct_count`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`20` |  | 

Source: [app/ExternalFiles/Import_Runs.php](ExternalFiles/Import_Runs.php), [line 1396](ExternalFiles/Import_Runs.php#L1396-L1396)

### `efml_import_run_files`

*Filter the files of a directory, which will be added to the queue of the import run.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$files` | `array<int,array<string,mixed>>` | List of files with their URLs.
`$run` | `array<string,mixed>` | The run.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/Import_Runs.php](ExternalFiles/Import_Runs.php), [line 1645](ExternalFiles/Import_Runs.php#L1645-L1652)

### `efml_export_run_page_size`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`500` |  | 

Source: [app/ExternalFiles/Import_Runs.php](ExternalFiles/Import_Runs.php), [line 1726](ExternalFiles/Import_Runs.php#L1726-L1726)

### `efml_duplicate_check`

*Filter to prevent duplicate check.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$false` | `bool` | Must be true to prevent check.
`$url` | `string` | The used URL.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Import_Runs.php](ExternalFiles/Import_Runs.php), [line 1926](ExternalFiles/Import_Runs.php#L1926-L1935)

### `efml_import_run_max_attempts`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`3` |  | 

Source: [app/ExternalFiles/Import_Runs.php](ExternalFiles/Import_Runs.php), [line 3002](ExternalFiles/Import_Runs.php#L3002-L3002)

### `efml_file_access_rules`

*Filter the rules, which define who could load an external file via this website.*

Each rule has a mode ("public", "users" or "selected"), a list of roles and a list of user IDs. A user must
match all rules. Use the hook "efml_file_access_allowed" to check other conditions.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$result` | `array{origin: string, rules: array<int,array{mode: string, roles: array<int,string>, users: array<int,int>}>}` | The rules and their origin ("file", "source" or "global").
`$attachment_id` | `int` | The attachment ID.
`$ignore_own` | `bool` | True, if the own rule of the file is ignored.

**Changelog**

Version | Description
------- | -----------
`7.0.0` | Available since 7.0.0.

Source: [app/ExternalFiles/Access_Rules.php](ExternalFiles/Access_Rules.php), [line 542](ExternalFiles/Access_Rules.php#L542-L553)

### `efml_file_access_allowed`

*Filter whether a user is allowed to load an external file via this website.*

Could be used for own conditions, e.g. an active membership. This is only used for files with a rule: public
files are not checked.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$allowed` | `bool` | True if the user is allowed to load it.
`$attachment_id` | `int` | The attachment ID.
`$user_id` | `int` | The ID of the user (0 for visitors, who are not logged in).

**Changelog**

Version | Description
------- | -----------
`7.0.0` | Available since 7.0.0.

Source: [app/ExternalFiles/Access_Rules.php](ExternalFiles/Access_Rules.php), [line 597](ExternalFiles/Access_Rules.php#L597-L608)

### `efml_protocols`

*Filter the list of available protocols.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `string[]` | List of protocol handler.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Protocols.php](ExternalFiles/Protocols.php), [line 68](ExternalFiles/Protocols.php#L68-L74)

### `efml_sizes_retry_max_attempts`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`3` |  | 
`$attachment_id` |  | 

Source: [app/ExternalFiles/Sizes.php](ExternalFiles/Sizes.php), [line 387](ExternalFiles/Sizes.php#L387-L387)

### `efml_import_url`

*This filter is documented in app/ExternalFiles/Import.php*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$source_url` |  | 
`$fields` |  | 

Source: [app/ExternalFiles/Sync_Preview.php](ExternalFiles/Sync_Preview.php), [line 445](ExternalFiles/Sync_Preview.php#L445-L446)

### `efml_import_run_files`

*This filter is documented in app/ExternalFiles/Import_Runs.php*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$files` |  | 
`$run` |  | 

Source: [app/ExternalFiles/Sync_Preview.php](ExternalFiles/Sync_Preview.php), [line 575](ExternalFiles/Sync_Preview.php#L575-L576)

### `efml_prevent_file_import`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$false` |  | 
`$file_data` |  | 
`$file_url` |  | 

Source: [app/ExternalFiles/Sync_Preview.php](ExternalFiles/Sync_Preview.php), [line 728](ExternalFiles/Sync_Preview.php#L728-L728)

### `efml_sync_preview_dialog`

*Filter the dialog with the preview of a synchronization.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`array('className' => 'efml efml-sync-preview', 'title' => __('Preview of the synchronization', 'external-files-in-media-library'), 'callback' => 'efml_sync_update_button', 'texts' => $texts, 'buttons' => $buttons)` |  | 
`$term_id` | `int` | The ID of the external source.
`$counts` | `array<string,int>` | The number of files for each kind of change.

**Changelog**

Version | Description
------- | -----------
`7.0.0` | Available since 7.0.0.

Source: [app/ExternalFiles/Sync_Preview.php](ExternalFiles/Sync_Preview.php), [line 980](ExternalFiles/Sync_Preview.php#L980-L999)

### `efml_restore_download_urls`

*Filter the URLs, from which an exported file is downloaded for its restore. They are tried one by one.*

E.g. Dropbox adds the path of the file for its API, as the public URL of an exported file could expire.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`array($url)` |  | 
`$external_file_obj` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The external file object.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/Restore.php](ExternalFiles/Restore.php), [line 682](ExternalFiles/Restore.php#L682-L691)

### `efml_image_proxy_enabled`

*Filter whether the proxy is used for an image.*

The external file object is given if the check is for a specific file, otherwise it is false.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$enabled` | `bool` | True if the proxy is enabled.
`$this->get_file()` |  | 

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/File_Types/Image.php](ExternalFiles/File_Types/Image.php), [line 341](ExternalFiles/File_Types/Image.php#L341-L350)

### `efml_extensions`

*Filter the list of available file handling extensions.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<int,string>` | List of extensions.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Extensions.php](ExternalFiles/Extensions.php), [line 154](ExternalFiles/Extensions.php#L154-L160)

### `efml_import_info_timeout`

*Filter the timeout for the AJAX-info-request.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$info_timeout` | `int` | The timeout in ms (default 200ms).

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Forms.php](ExternalFiles/Forms.php), [line 138](ExternalFiles/Forms.php#L138-L144)

### `efml_import_urls`

*Filter the URLs for use for this import.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url_array` | `array` | The list of URLs to add.
`$urls` | `string` | The original list of URLs from request (since 5.0.0).

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Forms.php](ExternalFiles/Forms.php), [line 511](ExternalFiles/Forms.php#L511-L518)

### `efml_import_fields`

*Filter the given fields array to import URLs.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$fields` | `array<string,mixed>` | List of fields.
`$url_array` | `array<int,string>` | List of URLs to import.
`$urls` | `string` | The original list of URLs from request.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available 5.0.0.

Source: [app/ExternalFiles/Forms.php](ExternalFiles/Forms.php), [line 520](ExternalFiles/Forms.php#L520-L528)

### `efml_import_url`

*Filter single URL before it will be added as external file.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` | `string` | The URL.

**Changelog**

Version | Description
------- | -----------
`3.0.0` | Available since 3.0.0.

Source: [app/ExternalFiles/Forms.php](ExternalFiles/Forms.php), [line 562](ExternalFiles/Forms.php#L562-L568)

### `efml_import_urls_errors`

*Filter the errors during an AJAX-request to add URLs.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$errors` | `array` | List of errors.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Forms.php](ExternalFiles/Forms.php), [line 588](ExternalFiles/Forms.php#L588-L594)

### `efml_dialog_after_adding`

*Filter the dialog after adding files.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$dialog` | `array<string,mixed>` | The dialog configuration.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ExternalFiles/Forms.php](ExternalFiles/Forms.php), [line 725](ExternalFiles/Forms.php#L725-L731)

### `efml_import_url`

*Filter single URL before it will be added as external file.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` | `string` | The URL.

**Changelog**

Version | Description
------- | -----------
`3.0.0` | Available since 3.0.0.

Source: [app/ExternalFiles/Forms.php](ExternalFiles/Forms.php), [line 895](ExternalFiles/Forms.php#L895-L901)

### `efml_import_urls_errors`

*Filter the errors during an AJAX-request to add URLs.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$errors` | `array` | List of errors.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Forms.php](ExternalFiles/Forms.php), [line 918](ExternalFiles/Forms.php#L918-L924)

### `efml_file_type_compatibility_result`

*Filter the result of file type compatibility check.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$result` | `bool` | The result (true or false).
`$external_file_obj` | `\ExternalFilesInMediaLibrary\ExternalFiles\File\|false` | The external file object.
`$mime_type` | `string` | The used mime type (added in 3.0.0).

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/File_Types_Base.php](ExternalFiles/File_Types_Base.php), [line 99](ExternalFiles/File_Types_Base.php#L99-L108)

### `efml_file_type_supported_mime_types`

*Filter the supported mime types of single file type.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$mime_type` | `array` | List of mime types.
`$external_file_obj` | `\ExternalFilesInMediaLibrary\ExternalFiles\File\|false` | The file object.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/File_Types_Base.php](ExternalFiles/File_Types_Base.php), [line 139](ExternalFiles/File_Types_Base.php#L139-L146)

### `efml_proxy_allow_delivery`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$true` |  | 
`$external_file_obj` |  | 

Source: [app/ExternalFiles/Proxy.php](ExternalFiles/Proxy.php), [line 275](ExternalFiles/Proxy.php#L275-L275)

### `efml_proxy_cache_control`

*Filter the value of the header "Cache-Control" for a file delivered by the proxy.*

Use e.g. "private, no-cache" for files, which are only delivered to some users.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$cache_control` | `string` | The value of the header.
`$external_file_obj` | `\ExternalFilesInMediaLibrary\ExternalFiles\File` | The external file object.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ExternalFiles/Proxy.php](ExternalFiles/Proxy.php), [line 487](ExternalFiles/Proxy.php#L487-L496)

### `efml_proxy_file_version`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$version` |  | 
`$attachment_id` |  | 

Source: [app/ExternalFiles/Proxy.php](ExternalFiles/Proxy.php), [line 736](ExternalFiles/Proxy.php#L736-L736)

### `efml_proxy_slug`

*Filter the slug for the proxy-URL.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$slug` | `string` | The slug.

**Changelog**

Version | Description
------- | -----------
`1.0.0` | Available since 1.0.0.

Source: [app/ExternalFiles/Proxy.php](ExternalFiles/Proxy.php), [line 985](ExternalFiles/Proxy.php#L985-L992)

### `efml_proxy_path`

*Filter the cache directory.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$path` | `string` | The absolute path to the directory.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ExternalFiles/Proxy.php](ExternalFiles/Proxy.php), [line 1011](ExternalFiles/Proxy.php#L1011-L1017)

### `efml_fs_chmod`

*Filter the filesystem permissions.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$mode` | `int` | The mode as int, e.g., 0644.

**Changelog**

Version | Description
------- | -----------
`5.2.0` | Available since 5.2.0.

Source: [app/ExternalFiles/Proxy.php](ExternalFiles/Proxy.php), [line 1189](ExternalFiles/Proxy.php#L1189-L1195)

### `efml_cache_file_index_php`

*Change content of index.php to prevent access of cache file directory.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$index_php` | `string` | The content of the file.

**Changelog**

Version | Description
------- | -----------
`5.2.0` | Available since 5.2.0.

Source: [app/ExternalFiles/Proxy.php](ExternalFiles/Proxy.php), [line 1202](ExternalFiles/Proxy.php#L1202-L1208)

### `efml_cache_file_htaccess`

*Change content of .htaccess to prevent access of cache files.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$htaccess` | `string` | The content of the file.

**Changelog**

Version | Description
------- | -----------
`5.2.0` | Available since 5.2.0.

Source: [app/ExternalFiles/Proxy.php](ExternalFiles/Proxy.php), [line 1219](ExternalFiles/Proxy.php#L1219-L1225)

### `efml_cache_file_web_config`

*Change content of web.config to prevent access of cache files.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$web_config` |  | 

**Changelog**

Version | Description
------- | -----------
`5.2.0` | Available since 5.2.0.

Source: [app/ExternalFiles/Proxy.php](ExternalFiles/Proxy.php), [line 1236](ExternalFiles/Proxy.php#L1236-L1242)

### `efml_abilities`

*Filter the list of abilities this plugin provides for the Abilities API.*

Remove an entry to prevent its registration.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$abilities` | `array<string,array<string,mixed>>` | List of abilities, the key is the name without the plugin prefix.

**Changelog**

Version | Description
------- | -----------
`5.5.0` | Available since 5.5.0.

Source: [app/ExternalFiles/Abilities.php](ExternalFiles/Abilities.php), [line 223](ExternalFiles/Abilities.php#L223-L231)

### `efml_abilities_enabled`

*Filter whether the abilities of this plugin are enabled.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$enabled` | `bool` | True if they are enabled.

**Changelog**

Version | Description
------- | -----------
`5.5.0` | Available since 5.5.0.

Source: [app/ExternalFiles/Abilities.php](ExternalFiles/Abilities.php), [line 268](ExternalFiles/Abilities.php#L268-L274)

### `efml_abilities_mode`

*Filter the mode for the abilities of this plugin.*

Use "read" to provide only the abilities which do not change anything, or "all" for all abilities.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`is_string($mode) ? $mode : 'read'` |  | 

**Changelog**

Version | Description
------- | -----------
`5.5.0` | Available since 5.5.0.

Source: [app/ExternalFiles/Abilities.php](ExternalFiles/Abilities.php), [line 285](ExternalFiles/Abilities.php#L285-L293)

### `efml_protected_file_names`

*Filter the names of the files of an attachment, which are moved to the protected directory.*

Add names here, if a plugin creates further files next to the file. Names of missing files are ignored.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$names` | `array<int,string>` | The names of the files without path.
`$attachment_id` | `int` | The attachment ID.

**Changelog**

Version | Description
------- | -----------
`7.0.0` | Available since 7.0.0.

Source: [app/ExternalFiles/Protected_Files.php](ExternalFiles/Protected_Files.php), [line 467](ExternalFiles/Protected_Files.php#L467-L476)

### `efml_service_modes`

*Filter the list of possible modes of this service.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$modes` | `array<string,string>` | List of modes.
`$instance` | `\ExternalFilesInMediaLibrary\Services\Service_Base` | The service object.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/Services/Service_Base.php](Services/Service_Base.php), [line 416](Services/Service_Base.php#L416-L423)

### `efml_service_oauth_return_url`

*Filter the URL to return to after a service has been connected via OAuth.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` | `string` | The URL.
`$instance` | `\ExternalFilesInMediaLibrary\Services\Service_Base` | The service object.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/Services/Service_Base.php](Services/Service_Base.php), [line 496](Services/Service_Base.php#L496-L503)

### `efml_connection_test_file_name`

*Filter the name of the test file of the connection test.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$file_name` | `string` | The file name.
`$instance` | `\ExternalFilesInMediaLibrary\Services\Service_Base` | The service object.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/Services/Service_Base.php](Services/Service_Base.php), [line 1105](Services/Service_Base.php#L1105-L1112)

### `efml_service_fields`

*Filter the fields of a service incl. their values before they are used.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$fields` | `array<string,array<string,mixed>>` | List of fields.
`$instance` | `\ExternalFilesInMediaLibrary\Services\Service_Base` | The service object.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/Services/Service_Base.php](Services/Service_Base.php), [line 1678](Services/Service_Base.php#L1678-L1685)

### `efml_service_setup_guide`

*Filter the help for the setup of a service, which explains where to find the access data.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$guide` | `array<string,mixed>` | The help with the keys intro, steps, hints, code and links.
`$instance` | `\ExternalFilesInMediaLibrary\Services\Service_Base` | The service object.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/Services/Service_Base.php](Services/Service_Base.php), [line 1998](Services/Service_Base.php#L1998-L2005)

### `efml_service_field_constant_name`

*Filter the name of the constant for a field of a service.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$constant_name` | `string` | The name of the constant.
`$field_name` | `string` | The name of the field.
`$instance` | `\ExternalFilesInMediaLibrary\Services\Service_Base` | The service object.
`$connection` | `string` | The name of the connection ("default" for the constants without connection name).

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/Services/Service_Base.php](Services/Service_Base.php), [line 2122](Services/Service_Base.php#L2122-L2131)

### `efml_service_connections_constant_name`

*Filter the name of the constant, which contains the list of named connections of a service.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$constant_name` | `string` | The name of the constant.
`$instance` | `\ExternalFilesInMediaLibrary\Services\Service_Base` | The service object.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/Services/Service_Base.php](Services/Service_Base.php), [line 2145](Services/Service_Base.php#L2145-L2152)

### `efml_service_required_fields_for_constants`

*Filter the list of fields of a service, which must all be defined via constants,
before any constant of this service is used.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$required_fields` | `array<int,string>` | List of field names.
`$instance` | `\ExternalFilesInMediaLibrary\Services\Service_Base` | The service object.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/Services/Service_Base.php](Services/Service_Base.php), [line 2418](Services/Service_Base.php#L2418-L2426)

### `efml_service_constants_connection`

*Filter the connection, whose constants should be used for the given fields and URL.*

Return null to use no constants.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$result` | `string\|null` | The name of the connection or null.
`$fields` | `array<string,mixed>` | List of fields.
`$url` | `string` | The URL.
`$instance` | `\ExternalFilesInMediaLibrary\Services\Service_Base` | The service object.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/Services/Service_Base.php](Services/Service_Base.php), [line 2653](Services/Service_Base.php#L2653-L2663)

### `efml_service_url_matching_constants`

*Filter whether the given URL is using the server defined via constants for this service.*

Only if true is returned, the values of the constants are used for this URL.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$result` | `bool` | True if the URL is matching.
`$url` | `string` | The URL.
`$server` | `string` | The server defined via constant.
`$instance` | `\ExternalFilesInMediaLibrary\Services\Service_Base` | The service object.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/Services/Service_Base.php](Services/Service_Base.php), [line 2784](Services/Service_Base.php#L2784-L2794)

### `efml_service_fields_matching_constants`

*Filter whether the given fields are for the target (e.g. a bucket) defined via constants.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$result` | `bool` | True if the fields are matching.
`$fields` | `array<string,mixed>` | List of fields.
`$instance` | `\ExternalFilesInMediaLibrary\Services\Service_Base` | The service object.
`$connection` | `string` | The name of the connection ("default" for the constants without connection name).

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/Services/Service_Base.php](Services/Service_Base.php), [line 2896](Services/Service_Base.php#L2896-L2905)

### `efml_service_search_keywords`

*Filter the search terms of a service, e.g. for the command palette of WordPress.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`array_values(array_unique($keywords))` |  | 
`$instance` | `\ExternalFilesInMediaLibrary\Services\Service_Base` | The service object.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/Services/Service_Base.php](Services/Service_Base.php), [line 3187](Services/Service_Base.php#L3187-L3194)

### `efml_service_features`

*Filter the features of a service, which are shown e.g. on the tiles to choose a service.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$features` | `array<string,bool>` | List of features.
`$instance` | `\ExternalFilesInMediaLibrary\Services\Service_Base` | The service object.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/Services/Service_Base.php](Services/Service_Base.php), [line 3228](Services/Service_Base.php#L3228-L3235)

### `efml_include_subdirectories`

*This filter is documented in app/ExternalFiles/Protocol_Base.php*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$true` |  | 
`$file_path` |  | 
`null` |  | 

Source: [app/Services/Zip.php](Services/Zip.php), [line 386](Services/Zip.php#L386-L387)

### `efml_zip_objects`

*Filter the list of available zip object names.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$zip_objects` | `array<int,string>` | List of object names.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/Services/Zip.php](Services/Zip.php), [line 998](Services/Zip.php#L998-L1004)

### `efml_zip_max_size_limit`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$limit` |  | 
`$settings` |  | 

Source: [app/Services/Zip.php](Services/Zip.php), [line 1197](Services/Zip.php#L1197-L1197)

### `efml_service_dropbox_hide_file`

*Filter whether the given DropBox entry should be hidden.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$false` | `bool` | True if it should be hidden.
`$dropbox_entry['path_lower']` |  | 
`$directory` | `string` | The requested directory.
`'folder' === $dropbox_entry['.tag']` |  | 

**Changelog**

Version | Description
------- | -----------
`5.6.0` | Available since 5.6.0.

Source: [app/Services/DropBox.php](Services/DropBox.php), [line 1151](Services/DropBox.php#L1151-L1163)

### `efml_dropbox_access_token_url`

*Filter the URL where Dropbox user will find their access token.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` | `string` | The URL.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/Services/DropBox.php](Services/DropBox.php), [line 1982](Services/DropBox.php#L1982-L1988)

### `efml_dropbox_oauth_url`

*Filter the DropBox OAuth URL.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` | `string` | The URL.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/Services/DropBox.php](Services/DropBox.php), [line 2062](Services/DropBox.php#L2062-L2068)

### `efml_dropbox_client`

*Filter the DropBox client to use, e.g. for tests. Return a client to use it instead of the default one.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`null` |  | 

**Changelog**

Version | Description
------- | -----------
`5.5.2` | Available since 5.5.2.

Source: [app/Services/DropBox.php](Services/DropBox.php), [line 2196](Services/DropBox.php#L2196-L2202)

### `efml_dropbox_oauth_url_step_2`

*Filter the DropBox OAuth URL for step 2*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$url` | `string` | The URL.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/Services/DropBox.php](Services/DropBox.php), [line 2227](Services/DropBox.php#L2227-L2233)

### `efml_services_support`

*Filter the list of third party support.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<int,string>` | List of third party support.

**Changelog**

Version | Description
------- | -----------
`3.0.0` | Available since 3.0.0.

Source: [app/Services/Services.php](Services/Services.php), [line 262](Services/Services.php#L262-L268)

### `efml_source_blocked_by_constants`

*Filter whether an external source is not usable, because the credentials of its service
are defined via constants for another server.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$result` | `bool` | True if the source is not usable.
`$term_id` | `int` | The ID of the external source.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/Services/Services.php](Services/Services.php), [line 364](Services/Services.php#L364-L372)

### `efml_service_names_for_blocking`

*Filter the names of the services, to which URLs of a protocol belong. If the credentials of such a
service are defined via constants, URLs of this protocol could only be used on their server.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$names` | `array<int,string>` | List of service names.
`$name` | `string` | The name of the protocol.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/Services/Services.php](Services/Services.php), [line 469](Services/Services.php#L469-L477)

### `efml_service_names_for_constants`

*Filter the names of the services, whose constants could be used for a service or protocol.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$names` | `array<int,string>` | List of service names.
`$name` | `string` | The name of the service or protocol.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/Services/Services.php](Services/Services.php), [line 502](Services/Services.php#L502-L509)

### `efml_service_feature_definitions`

*Filter the definitions of the features of services.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<string,array{label: string, icon: string, dashicon: string}>` | List of features.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/Services/Services.php](Services/Services.php), [line 617](Services/Services.php#L617-L623)

### `efml_services_overview`

*Filter the list of services for the overview in the settings.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$services` | `array<int,\ExternalFilesInMediaLibrary\Services\Service_Base>` | List of services.
`$instance` | `\ExternalFilesInMediaLibrary\Services\Services` | The services object.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/Services/Services.php](Services/Services.php), [line 740](Services/Services.php#L740-L747)

### `efml_export_service_filename`

*File the filename for JSON-download of a service file.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$filename` | `string` | The generated filename.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/Services/Services.php](Services/Services.php), [line 915](Services/Services.php#L915-L922)

### `efml_service_features`

*This filter is documented in app/Services/Service_Base.php*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$features` |  | 
`$instance` |  | 

Source: [app/Services/Service_Plugin_Base.php](Services/Service_Plugin_Base.php), [line 48](Services/Service_Plugin_Base.php#L48-L49)

### `efml_service_plugin_provided_services`

*Filter the services, which a not installed plugin provides.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$services` | `array<string,string>` | List of service names with their labels.
`$instance` | `\ExternalFilesInMediaLibrary\Services\Service_Plugin_Base` | The object of the plugin.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/Services/Service_Plugin_Base.php](Services/Service_Plugin_Base.php), [line 227](Services/Service_Plugin_Base.php#L227-L234)

### `efml_service_rest_hide_file`

*Filter whether given local file should be hidden.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$false` | `bool` | True if it should be hidden.
`$mime_type` | `string` | The used mime type.
`$directory` | `string` | The requested directory.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/Services/Rest.php](Services/Rest.php), [line 563](Services/Rest.php#L563-L574)

### `efml_external_file_infos`

*Filter the data of a single file during import.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$entry` |  | 
`$url` | `string` | The requested external URL.
`$response_headers` | `array<string,mixed>` | The response header.

**Changelog**

Version | Description
------- | -----------
`1.1.0` | Available since 1.1.0

Source: [app/Services/Rest.php](Services/Rest.php), [line 1004](Services/Rest.php#L1004-L1013)

### `efml_directory_listing_rest_paths`

*Filter the possible WordPress REST API paths.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<int,string>` | List of possible WordPress REST API paths.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/Services/Rest.php](Services/Rest.php), [line 1068](Services/Rest.php#L1068-L1074)

### `efml_service_rest_default_endpoint`

*Filter the default REST API endpoint for service REST API.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$default_endpoint` | `string` | The default endpoint.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/Services/Rest.php](Services/Rest.php), [line 1142](Services/Rest.php#L1142-L1148)

### `efml_service_rest_file_data`

*Filter the REST API file results.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$results` |  | 
`$file_path` |  | 
`$file` |  | 

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0

Source: [app/Services/Rest.php](Services/Rest.php), [line 1244](Services/Rest.php#L1244-L1253)

### `efml_targzip_max_extracted_size`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$max_size` |  | 
`$instance` |  | 

Source: [app/Services/Zip/TarGzip.php](Services/Zip/TarGzip.php), [line 187](Services/Zip/TarGzip.php#L187-L187)

### `efml_zip_max_file_size`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$max_size` |  | 
`$instance` |  | 

Source: [app/Services/Zip/Zip_Base.php](Services/Zip/Zip_Base.php), [line 398](Services/Zip/Zip_Base.php#L398-L398)

### `efml_service_multisite_hide_file`

*Filter whether the given file of the other website should be hidden.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$false` | `bool` | True if it should be hidden.
`$post->post_mime_type` |  | 
`$post` | `\WP_Post` | The attachment.

**Changelog**

Version | Description
------- | -----------
`5.6.0` | Available since 5.6.0.

Source: [app/Services/Multisite.php](Services/Multisite.php), [line 239](Services/Multisite.php#L239-L250)

### `efml_multisite_blog_allowed`

*Filter whether the actual user is allowed to access the media files of the given blog.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$allowed` | `bool` | True if the access is allowed.
`$blog_id` | `int` | The requested blog ID.

**Changelog**

Version | Description
------- | -----------
`5.5.0` | Available since 5.5.0.

Source: [app/Services/Multisite.php](Services/Multisite.php), [line 403](Services/Multisite.php#L403-L410)

### `efml_service_ftp_hide_file`

*Filter whether given FTP file should be hidden.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$false` | `bool` | True if it should be hidden.
`$path` | `string` | Absolute path to the given file.
`$directory` | `string` | The requested directory.
`$is_dir` | `bool` | True if this entry is a directory.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/Services/Ftp.php](Services/Ftp.php), [line 440](Services/Ftp.php#L440-L452)

### `efml_service_ftp_user_settings`

*Filter the list of possible user settings for the FTP.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<string,mixed>` | The list of settings.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/Services/Ftp.php](Services/Ftp.php), [line 825](Services/Ftp.php#L825-L831)

### `efml_save_temp_file`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`true` |  | 
`$url` |  | 

Source: [app/Services/Multisite/Protocol.php](Services/Multisite/Protocol.php), [line 224](Services/Multisite/Protocol.php#L224-L224)

### `efml_save_temp_file`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`true` |  | 
`$url` |  | 

Source: [app/Services/Multisite/Protocol.php](Services/Multisite/Protocol.php), [line 275](Services/Multisite/Protocol.php#L275-L275)

### `efml_filter_url_response`

*This filter is documented in app/ExternalFiles/Protocols/Http.php*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$results` |  | 
`$this->get_url()` |  | 
`$instance` |  | 

Source: [app/Services/Multisite/Protocol.php](Services/Multisite/Protocol.php), [line 406](Services/Multisite/Protocol.php#L406-L407)

### `efml_external_files_infos`

*This filter is documented in app/ExternalFiles/Protocols/Http.php*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$files` |  | 
`$instance` |  | 

Source: [app/Services/Multisite/Protocol.php](Services/Multisite/Protocol.php), [line 452](Services/Multisite/Protocol.php#L452-L453)

### `efml_youtube_api_url`

*Filter the YouTube API URL to use.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$api_url` | `string` | The API URL.

**Changelog**

Version | Description
------- | -----------
`3.0.0` | Available since 3.0.0.

Source: [app/Services/Youtube.php](Services/Youtube.php), [line 883](Services/Youtube.php#L883-L889)

### `efml_youtube_channel_url`

*Filter the YouTube channel URL to use.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$channel_url` | `string` | The API URL.

**Changelog**

Version | Description
------- | -----------
`4.0.0` | Available since 4.0.0.

Source: [app/Services/Youtube.php](Services/Youtube.php), [line 903](Services/Youtube.php#L903-L909)

### `efml_service_youtube_user_settings`

*Filter the list of possible user settings for YouTube.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<string,mixed>` | The list of settings.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/Services/Youtube.php](Services/Youtube.php), [line 1235](Services/Youtube.php#L1235-L1241)

### `efml_url_list_check_interval`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`60` |  | 
`$url` |  | 

Source: [app/Services/Url_List_Base.php](Services/Url_List_Base.php), [line 1225](Services/Url_List_Base.php#L1225-L1225)

### `efml_url_list_max_size`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`wp_max_upload_size()` |  | 
`$url` |  | 

Source: [app/Services/Url_List_Base.php](Services/Url_List_Base.php), [line 1377](Services/Url_List_Base.php#L1377-L1377)

### `efml_url_list_max_records`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`100000` |  | 
`$attachment_id` |  | 

Source: [app/Services/Url_List_Base.php](Services/Url_List_Base.php), [line 1623](Services/Url_List_Base.php#L1623-L1623)

### `efml_url_list_role_names`

*Filter the possible names of fields for each role during the automatic detection of the mapping for lists.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$names` | `array<string,array<int,string>>` | List of names per role.
`$instance` | `\ExternalFilesInMediaLibrary\Services\Url_List_Base` | The service object.

**Changelog**

Version | Description
------- | -----------
`5.6.0` | Available since 5.6.0.

Source: [app/Services/Url_List_Base.php](Services/Url_List_Base.php), [line 1998](Services/Url_List_Base.php#L1998-L2005)

### `efml_woocommerce_download_lifetime`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`5 * MINUTE_IN_SECONDS` |  | 
`$external_file_obj` |  | 

Source: [app/ThirdParty/WooCommerce.php](ThirdParty/WooCommerce.php), [line 764](ThirdParty/WooCommerce.php#L764-L764)

### `efml_is_import_running_for_mcs`

*Prevent import of external URLs via Media Cloud Sync.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$prevent_import` | `bool` | True to prevent the import of external URLs in Media Cloud Sync.
`$url` | `string` | The used URL.

**Changelog**

Version | Description
------- | -----------
`5.0.0` | Available since 5.0.0.

Source: [app/ThirdParty/MediaCloudSync.php](ThirdParty/MediaCloudSync.php), [line 84](ThirdParty/MediaCloudSync.php#L84-L93)

### `efml_supported_plugin_files`

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$files` |  | 

Source: [app/ThirdParty/ThirdPartySupport.php](ThirdParty/ThirdPartySupport.php), [line 211](ThirdParty/ThirdPartySupport.php#L211-L211)

### `efml_third_party_support`

*Filter the list of third party support.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `string[]` | List of third party support.

**Changelog**

Version | Description
------- | -----------
`2.0.0` | Available since 2.0.0.

Source: [app/ThirdParty/ThirdPartySupport.php](ThirdParty/ThirdPartySupport.php), [line 322](ThirdParty/ThirdPartySupport.php#L322-L328)

### `efml_media_cleaner_check_external_files`

*Filter whether Media Cleaner may check the usage of files imported from external sources.*

Media Cleaner could not detect their usage via their external URL, so they are considered as used by
default. Return true to use the result of Media Cleaner (e.g. if they are only used via their ID).

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`false` |  | 
`$attachment_id` | `int` | The attachment ID.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ThirdParty/MediaCleaner.php](ThirdParty/MediaCleaner.php), [line 248](ThirdParty/MediaCleaner.php#L248-L258)

### `efml_instant_images_possible_providers`

*Filter the list of platforms of Instant Images, which could be used as external source.*

Only add platforms which allow the permanent usage of their image URLs.

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<string,string>` | List of platforms (slug => label).

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ThirdParty/InstantImages.php](ThirdParty/InstantImages.php), [line 305](ThirdParty/InstantImages.php#L305-L313)

### `efml_instant_images_providers_without_proxy`

*Filter the list of platforms of Instant Images, whose images must not be delivered via proxy.*

**Arguments**

Argument | Type | Description
-------- | ---- | -----------
`$list` | `array<int,string>` | List of platform slugs.

**Changelog**

Version | Description
------- | -----------
`6.0.0` | Available since 6.0.0.

Source: [app/ThirdParty/InstantImages.php](ThirdParty/InstantImages.php), [line 324](ThirdParty/InstantImages.php#L324-L330)


<p align="center"><a href="https://github.com/pronamic/wp-documentor"><img src="https://cdn.jsdelivr.net/gh/pronamic/wp-documentor@main/logos/pronamic-wp-documentor.svgo-min.svg" alt="Pronamic WordPress Documentor" width="32" height="32"></a><br><em>Generated by <a href="https://github.com/pronamic/wp-documentor">Pronamic WordPress Documentor</a> <code>1.2.0</code></em><p>

