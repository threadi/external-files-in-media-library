# Changelog

## [7.0.0] - unreleased

### Added

- Added search for files, which your contents load directly from other servers, incl. the data of more than 20 page builders: you decide for each file, whether it is added to and delivered via your media library. Your contents are not changed, only the URLs in their output (overview requires WordPress 7.0 or newer)
- Added offloading of single files from the list of the files in your contents and adding of local files, which are not in the media library
- Added hints about files from other servers in Site Health and the dashboard widget, and the contents using a file in its details
- Added goal in the quickstart, WP CLI commands and abilities for files in contents
- Added clearing of the affected pages in page caches after a file in a content has been changed
- Added search, sorting and a choice between grid and table for the services in "Add External Files" (requires WordPress 7.0 or newer, older versions show the tiles as before)
- Added search, sorting, filters and a choice between table and grid for your external sources, with the state of synchronization and export and the interval at a glance (requires WordPress 7.0 or newer, older versions show the table as before)
- Added option to turn the automatic synchronization of an external source on and off in its settings
- Added option to choose which additional actions are shown for external sources: share, access to files and export as JSON (after an update, only the export is shown as before)
- Added saving of the settings of these views for each user, removed during uninstallation
- Added sharing of single external sources with roles and users by administrators: they can open them and import files from them, but not change or delete them
- Added option to define who can load external files via your website: everyone, logged-in users or selected roles and users, for all files, for each external source and for each file
- Added protected directory for locally saved files, which not everyone can load
- Added permission to define who can set the access to files (only administrators by default)
- Added widget in the dashboard: what has to be done, what is running, the next synchronizations and the amount of external files
- Added preview of manual synchronizations: shows how many files would be added, updated, removed or could not be processed, you choose which changes are made (could be disabled in the settings, per role and by each user)
- Added option for synchronizations how changed files are handled, globally and for each external source: overwrite the existing file, keep it, keep it and log the change or keep it until the change is confirmed
- Added detailed report of the connection test: shows whether files could be imported and exported, what does not work and what you can do. It also checks the login, the download of files and the free storage space (if the service tells it), and supports SFTP
- Added connection test in the list of your external sources, at external sources which could not be loaded, in the preview of synchronizations and in the dashboard widget
- Added filter in the media library for external files, which are not available on their external source, if there are any
- Added notifications via email and Slack about completed and failed synchronizations, lost connections to external sources, files, which are not available anymore, low storage space and failed imports: you choose in the settings, what is sent where (all disabled by default). Each problem is reported once, with a message as soon as it is solved. The template of the emails can be overridden in the child theme
- Added check of the signature of our extensions during their installation and updates: changed or unsigned files are not installed. Extensions of other developers do not need a signature
- Added knowledge base with 50 texts: answers for common questions and explanations of error messages. You find them grouped by topic in the help of WordPress
- Added understandable explanations with solutions instead of technical error messages in the dialogs, and below the entries in the log, in the connection test and during the installation of extensions. The original message is kept in the technical details
- Added button "Help" next to the title of our pages, in the help of WordPress and in the import dialog: search there for what you want to do. If your WordPress is connected with AI (WordPress 7.0 or newer), you could ask in your own words and get an answer with fitting links and help texts
- Added questions about this plugin in the command palette, via WP CLI (`wp eml ask`) and the ability `get-help` for AI assistants
- Added abilities to test an external source, to preview and configure its synchronization, to convert an external file to a real file and to read who can access files and external sources
- Added goal in the quickstart to add single files by their URL: it opens the dialog for the URLs directly, without any configuration
- Added the quickstart to the message after the installation, "Add your first file by its URL" now opens the dialog for the URLs directly
- Added new hooks and PHP Unit tests

### Changed

- The navigation of the settings for services only shows the services you use. All others are listed in the overview of the services and are found via the search
- The settings for all file types are on one page in "Delivery" → "File types" with one section for each file type. Changed file types are marked and open, former URLs are forwarded. Developers: the sub-tabs of the single file types (e.g. `images`) do not exist anymore, use `eml_file_type_settings`
- The permissions for each service are collapsed in the settings as "Permissions for services", as long as they have not been changed
- The settings remember for each user, which sections have been collapsed or opened
- The settings for changed files and subdirectories are only shown, if the synchronization is enabled
- Removed the texts of the settings from the help of WordPress, they are shown at the settings itself
- "Need help?" in the import dialog opens the help within the dialog instead of our forum
- Moved the setting for the email address after synchronizations to the new tab "Notifications". The email address of a single external source now also gets the other notifications about it
- Moved the support for the block editor, Brizy and Elementor to the namespace `ExternalFilesInMediaLibrary\ThirdParty\PageBuilder`: the former class names still work, only who removes one of them via the hook `efml_third_party_support` must use the new name
- Local files of uploads, which are exported right away, are deleted at the end of the request, so other plugins could still work with them (e.g. to send them via email)
- Exported files in the own directories of other plugins (e.g. uploads of forms) keep their local files, as these plugins could have saved their URLs
- "Import as real file" is available for all external files, e.g. also from Dropbox, FTP, ZIP files and Google Drive
- Exported files are restored at their original path by "Import as real file", the dialog shows that their copy on the external source is deleted
- The bulk action "Import as real file" shows how many files have been imported, skipped or could not be imported
- Messages at the fields for missing URLs and missing confirmation of the copyrights in the import dialog
- Renamed the section "Availability" in the general settings to "Options for handling files"
- Wording of some texts

### Fixed

- Fixed links in the message after the installation, which did not work if the plugin was activated via WP CLI or by another user, or if the activation was more than a day ago
- Fixed unused email address in the settings for the notification after synchronizations: emails were only sent, if the address was set at the external source
- Fixed email about a successful synchronization, if the external source could not be read
- Fixed loss of credentials of external sources and files during the update from version 4.0.0 or older: they are converted now, also on websites, which have already been updated from these versions
- Fixed synchronization of lists of URLs (CSV and XML), which replaced alternative text, caption and description changed in the media library
- Fixed removal of backslashes in caption and description of files by synchronizations
- Fixed missing update of locally saved files (e.g. from Dropbox, SFTP and local directories) during the synchronization, if they have been changed on their external source
- Fixed timeout of manual synchronizations with many or large files, if "Synchronize without background processing" is enabled: the dialog continues them with several requests
- Fixed upload of files larger than 8 MB to Dropbox, which failed after the first part
- Fixed export to directories in Dropbox, whose name contains "DropBox"
- Fixed remaining encrypted copies of the access token for users after removing the Dropbox connection of the website
- Fixed faulty answers of Dropbox during an upload, which have been used as successful upload
- Fixed installation of plugins from external ZIP files in the media library, which was not possible
- Fixed unused credentials for the gallery images of products during the CSV import of WooCommerce
- Fixed preselected options in the form to add external files without JavaScript, which have been shown as not selected
- Fixed missing error message after a failed download or installation of an extension
- Fixed missing connection test for WebDAV
- Fixed width of dialogs on small screens
- Fixed start of an import without any URL in the import dialog
- Fixed label of the login field and missing name of the help link in the import dialog
- Fixed description of the form for YouTube, which asked for WebDAV credentials
- Fixed visibility of external sources: users without permission for a service do not see its external sources in lists and abilities anymore
- Fixed opening of external sources for users without administrator rights
- Fixed missing check of the owner during the deletion of external sources via the functions of WordPress
- Fixed possible use of the access data of external sources of other users for other servers, if all external sources are shown to all users
- Fixed missing assignment of files to external sources of other users in the backend, e.g. for exported uploads
- Fixed 404 for files with the same name delivered via the proxy: the additional files get their ID as directory in the URL (e.g. "/emlproxy/4711/image.jpg"), the file name stays unchanged
- Fixed skipped files during the import of ZIP archives via the import dialog, if a file with the same name exists already
- Fixed missing hint for administrators about external sources, which could not be used for the export as their extension is not active
- Fixed uploads of other plugins, which allow only specific file types (e.g. only images for avatars): CSV, XML and .gz files are not accepted there anymore
- Fixed rejection of XML files, which are uploaded for the importers of other plugins
- Fixed upload of files with the extension .gz, which are no gzip files, if the upload of .tar.gz is allowed
- Fixed public export of files from directories, which deny direct access (e.g. protected downloads of shops): they are only exported to external sources, on which they are protected, too
- Fixed changed names of files, which other plugins save in their own directories, and unnecessary requests of external sources for temporary files
- Fixed possible fatal error, if another plugin saves invalid metadata for a file while the export is enabled
- Fixed missing export of files, if an import removes the actions of WordPress for new files (e.g. WP All Import)
- Fixed missing export of files, whose metadata are created later or never by another plugin
- Fixed remaining data of external sources at files, which have been imported as real files (e.g. synchronized files could not be deleted in the media library)
- Fixed possible deletion of the local file of another media file, which uses the former path of an exported file, if the exported file is switched to local hosting
- Fixed deletion of an exported file on its external source, if its local file got another name by switching it to local hosting
- Fixed message about a successful synchronization in the dialog, if the external source could not be read, does not contain any files anymore or could not be synchronized
- Fixed missing URLs in the queue and wrong links in the results of imports for local files and SFTP
- Fixed empty list of files in your contents in WordPress with SQLite (e.g. WordPress Playground)
- Fixed note about the synchronization at the service for local directories and its option in the quickstart, although it is not supported for them

## [6.2.0] - 21.12.2026

### Added

- Added option to allow files from private networks (enabled for existing installations, in multisites with the setting of the main website)
- Added option to synchronize external sources without processing in the background (disabled by default)
- Added support for MediaCommander: import and synchronization into a chosen folder, folder structure of subdirectories
- Added support for WPML: translations of external files as copies of the external file, updated and deleted with it
- Added import of alternative text, caption and description from other WordPress websites via REST API and from other websites of the network
- Added update of these values by synchronizations, except values changed in the media library
- Added link to the setting of the allowed mime types in log entries and hints about not allowed mime types
- Added documentation for the PHP Unit tests
- Added new hooks and PHP Unit tests

### Changed

- Permission for their service required for local files, FTP and SFTP, also via URL and queue
- Listing of local directories limited to the allowed base directory
- Rejection of uploaded XML files with executable content
- Site Health checks with the setting of WordPress for the SSL verification of local requests
- Archives loaded only once per import or synchronization
- Faster search of existing files during imports of directories
- Uninstallation in multisites for every website
- Uninstallation aborted with a hint, if not all exported files could be restored or switched to local hosting in the available time
- Scripts and styles only loaded on the pages which use them, also for the intro
- Statistics calculated from the files in batches, only in their tab
- Faster media library without loading all external files
- Search of a file by its title (e.g. in the proxy) limited to two files
- Colors of the admin color scheme for marks, icons, help tab, switches and focus outlines
- One event in WP-Cron for all delayed exports and further attempts of sizes instead of one per file
- Files exported to an external source loaded only once per request in the list of external sources
- New errors in the log only counted after new errors instead of on each page of the backend
- Cleaning of the log at most once per hour
- Renamed "Delete all data on uninstallation" to "Delete external files on uninstallation", as settings, logs and external sources are always deleted
- Uninstallation and the list of users in the settings without loading all users
- Attachments of local URLs in contents kept in the object cache
- Own helper for the values of requests with the same filters as filter_input()
- Updated the settings library easy-settings-for-wordpress

### Fixed

- Fixed import as real files by users without the permission for it
- Fixed missing button to add external files in the browser uploader for users without the permission for real imports
- Fixed external URL of images in their metadata and in the REST API, although the proxy is used for them
- Fixed downloads of WooCommerce products from the external URL, although the proxy is used for their file type
- Fixed fatal error during a repeated update to version 5.2.3 or newer after an interrupted update
- Fixed reset of the intervals of the check of files and of the queue during a repeated update to version 4.0.0 or newer
- Fixed deletion of synchronized files, which could not be loaded for a moment
- Fixed deletion of all files of an unreadable external source after the synchronization of another external source in the same request
- Fixed parallel synchronizations of the same external source, which could delete existing files and import them again
- Fixed synchronizations of large external sources, which were never completed, as each new start cancelled the running one
- Fixed endless import runs for files, whose processing has been aborted again and again
- Fixed protection of synchronized files against their deletion, which could be bypassed via the parameter "tag_ID"
- Fixed dialog after "Now" in the list of external sources for synchronizations in the background or already running
- Fixed endless attempts to delete exported files, which do not exist anymore on the external source
- Fixed possible loss of the local file during the switch to local hosting
- Fixed temporary files, which were not deleted (prevented imports, archives, imports from FTP and SFTP, images with proxy)
- Fixed post meta of files from lists of URLs and from Instant Images after the restore or the switch to local hosting
- Fixed file type of a file with a MIME type changed in the same request
- Fixed switch to local hosting via REST API, abilities, WP-CLI and cron
- Fixed installation of plugins from the WordPress repository
- Fixed missing end of requests after some redirects
- Fixed logins with special characters during imports
- Fixed REST API endpoint "file": error with invalid URL, unused parameters "login" and "password", credentials in the URL of its response
- Fixed credentials in URLs in the log, also in existing entries
- Fixed escaping in some dialogs
- Fixed request filters, which could stay active after errors
- Fixed wrong placeholder for a link in Site Health
- Fixed name of the constant in the hint about the file system
- Fixed errors of DropBox: missing log entries, errors if DropBox is not reachable, endless waiting during exports, missing files for the proxy
- Fixed request of the DropBox account infos during each request
- Fixed wrong number of external files in the statistics after deletions and parallel imports
- Fixed permission for requests of a service, which stayed active after a failed export
- Fixed export to several external sources, which reached only the first one
- Fixed loss of the original image of a scaled image after a failed export
- Fixed deletion of external sources with exported files via bulk action, AJAX, REST API, WP-CLI and ability
- Fixed search of the files exported to an external source, which found also files of other external sources
- Fixed sizes of exported images, whose files could not be loaded from the external source
- Fixed path in the log entry for files missing in the cache of the proxy
- Fixed amount of new errors in the log, which stayed hidden after emptying the log
- Fixed local URLs of exported and migrated files in template parts of block themes
- Fixed uploads of websites after the move of the central media library of a network
- Fixed separation of a website from the central media library, if its own uploads could not be saved as local files
- Fixed address of uploads of websites with the same content as an existing file of the central media library in a network with subdirectories, also for existing uploads
- Fixed missing capabilities of the default roles for external sources until the settings have been saved
- Fixed assignment of files imported via the dialog to external sources of other users
- Fixed HTML of the button "Configure" in the list of external sources
- Fixed missing dimensions of external images without proxy, also of their sizes
- Fixed sizes of external images via the proxy: cropping, sizes of themes and other plugins, missing height, other output formats, parallel requests, cache of the websites removed by sizes in the central media library, choice of the sizes in the media library like for local images
- Fixed warning during the import of images without caption in their metadata
- Fixed missing caption from the IPTC data of images without proxy and replacement of a caption changed in the media library
- Fixed caption, description, date and parent post of external files, which were emptied by synchronizations
- Fixed search of external files by their URL with plugins, which filter queries by language

## [6.1.0] - 05.12.2026

### Added

- Added preview of images in the listing of files of other websites in the network
- Added own page for the settings of the network
- Added rights of the websites to delete files of the central media library
- Added availability of files of the central media library per website, also via bulk action
- Added confirmation with the usage before deleting files in the whole network
- Added usage of files of the central media library in the network
- Added immediate passing of new, changed and deleted files of the central media library to the websites
- Added passing of caption, description and alternative text to the websites, with own changes per website
- Added automatic connection of new websites with the central media library
- Added groups with own central media library each
- Added leaving of groups: own and used files become local files
- Added settings for uploads of deleted websites
- Added use of existing files for uploads with the same content
- Added linking of local files with files of the same content during the synchronization
- Added link to the platform of the service in the list of external sources
- Added choice of the availability during the upload
- Added roles per website, which could choose the availability of files
- Added filter for own uploads and files of the central media library
- Added optional passing of changes of the website the file comes from
- Added upload space of the websites for their uploads in the central media library
- Added overview of the network and check in Site Health
- Added WP-CLI commands, REST API endpoints and abilities for the network
- Added transfer of local files of websites to their central media library
- Added filter for files unused in the network
- Added merging of duplicates in the central media library
- Added move of a central media library to another website
- Added check and fix of addresses after a change of the domain
- Added optional weekly summary of problems via e-mail
- Added documentation for the central media library
- Added option to synchronize the files of subdirectories, globally and for each external source
- Added default for subdirectories per service: DropBox and ZIP files keep their subdirectories
- Added protection of files in subdirectories, which could not be read during a synchronization
- Added option to take over the folder structure of subdirectories in FileBird, CatFolders, Folders, Folderly, Media Library Organizer, Media Library Assistant, Enhanced Media Library and Real Media Library (with subfolders)
- Added goal "Central media library for your network" to the quickstart in multisites
- Added hint for the support forum in each step of the quickstart
- Added shared components for the logos of the services and cards of external sources, extensions add their logos via the action efml_enqueue_service_logos
- Added the functions of this plugin to the media dialog: filter for external files, mark with the logo of the service on external files, tab to insert files from URLs and tab with the external sources as cards (permission per role)
- Added new hooks and PHP Unit tests
- Added debug mode with categories (processes and services) in the new tab "Advanced" → "Debug", replacing the log mode
- Added automatic disabling of the debug mode after a chosen time (not in the development mode of WordPress)
- Added category and service to each log entry, with filters in the log
- Added counter for new errors in the log to the menu entry of the settings and to the tabs "Status" and "Logs"
- Added entry in the admin bar while the debug mode is active
- Added download of the shown log entries as CSV file
- Added export of the central media library to external sources (e.g. Dropbox or Cloudflare R2): uploads of the websites of its group are exported from there in the background, the websites load exported files via the central media library
- Added loading of external files of other websites of the network (e.g. synchronized files of the central media library) with their own access data instead of via HTTP

### Changed

- External sources of DropBox and ZIP files get the setting to synchronize subdirectories with this update
- Exported files are recognized by their URL and their path during the synchronization, also their sizes in folders
- The directories ".git" and ".svn" are hidden in the listing of local directories
- Renamed "Export again" to "Export now"
- Changed order of the goals in the quickstart: embedding and synchronizing, local files and FTP come first
- Faster synchronization with the central media library: daily, without HTTP downloads, unchanged files are skipped
- Renamed the option "Save files privately" to "Prevent direct access at the source", with a clearer description of what it protects
- Without the debug mode only errors and the results of imports, synchronizations, exports and migrations are logged
- Links to the log for a file, after an import and in the connection test are only shown, if the log contains entries for them
- Moved the setting for the view of the settings to "Advanced" → "Plugin" → "Plugin handling"
- Moved the max. age of log entries to "Advanced" → "Debug"
- The export setting of a central media library is used now, it is disabled once with this update, as it has not been used before
- Uploads of websites, which arrive in their central media library, are exported with the settings of the central media library in its background
- Files of websites of the network are read on the server for the export of uploads to the central media library and for the synchronization of the websites, without HTTP requests to the own server (e.g. if the server blocks them)
- Compatible with PHP 8.6
- Updated dependencies

### Fixed

- Fixed results of former imports and synchronizations in the result of an import via the dialog
- Fixed result of the former import, which the dialog showed, if its import had not been started on the server yet
- Fixed results of imports in several requests (e.g. large directories): the dialog shows the results of the whole import
- Fixed the uninstallation, which kept the capabilities of the tools (export, synchronization) on the roles
- Fixed missing capabilities of tools, whose permission setting has been saved with its default value without update routine (e.g. in development mode)
- Fixed saving of the chosen folder of the plugin Folders in the configuration of the synchronization
- Fixed assignment of synchronized files to the chosen categories of Folderly, iFolders, Media Library Organizer, Media Library Assistant and Enhanced Media Library (only one or a wrong category had been used)
- Fixed saving of the categories of Enhanced Media Library in the configuration of the synchronization
- Fixed synchronization deleting unchanged files (Dropbox, ZIP) or not deleting removed files
- Fixed exports being skipped after a synchronization in the same request
- Fixed deletion of files of the central media library in the other websites
- Fixed proxy URLs of files from other websites of a multisite
- Fixed further bugs in multisites
- Fixed handling of numbered nonces for Directory Listings

## [6.0.0] - 22.11.2026

### Added

- Added quickstart for the most common tasks (offloading, protected downloads, embedding, synchronization, import), incl. installation of needed extensions
- Added migration from other offload plugins (WP Offload Media, Advanced Media Offloader, Stowaway, Offload Media – Cloud Storage)
- Added setup help "Where do I find these details?" for all services
- Added credentials of all services via constants, also several connections per service
- Added protection of external sources on copies of the website (e.g. staging)
- Added private files (Dropbox and the extensions for S3, Google Cloud Storage, Google Drive and WebDAV)
- Added support for external files as WooCommerce downloads
- Added export in the background via the queue with retries
- Added export of image sizes, original images and image formats like WebP and AVIF
- Added optional folder structure for exported files
- Added buttons and WP CLI commands to export all files, export sizes, restore exported files as local files and delete local copies
- Added restore of exported files on deactivation, uninstallation and reset
- Added editing, regenerating and renaming of exported images
- Added working copies to optimize exported images later
- Added support for image optimizers (Imagify, ShortPixel, Smush, EWWW Image Optimizer, TinyPNG, Converter for Media, Modern Image Formats)
- Added support for Instant Images, Media Cleaner, Media Bulk Download, Image Watermark, Media File Renamer, Perfect Images (WP Retina 2x), Regenerate Thumbnails, Force Regenerate Thumbnails and Prevent Files / Folders Access
- Added replacement of local URLs of exported files during output and redirection of missing local files
- Added import of large directories in the background with progress in the admin bar
- Added connection test for all services with export
- Added check for existing files with the same name before the export
- Added overview of services with their features and help tab "What is possible?"
- Added search in the settings and in the command palette of WordPress
- Added caching headers for files delivered by the proxy
- Added states, filter and actions for pending and failed exports in the media library
- Added index for faster lookup of external files by their URL
- Added new WP CLI commands, hooks and methods
- Added documentation in docs/
- Added live tests and instructions for AI agents to the repository

### Changed

- Restructured the settings into topics (Delivery, Status, Integrations, Advanced)
- Reduced database queries in each request significantly
- Optimized the database table of the queue for many entries
- Encrypted values are bound to their purpose
- Stricter capability checks for bulk actions, the queue, the quickstart and the connection test
- No export while the primary external source for exports is unavailable
- Synchronizations continue in the background if necessary
- Connections to FTP, FTPS and SFTP are reused during a request
- Compatible with Windows-based hostings
- Optimized support for "Prevent Direct Access"

### Fixed

- Fixed missing permission checks for several actions and external sources of other users
- Fixed several issues with Dropbox (expiring URLs, shared links, private files, connections per user)
- Fixed high memory usage with large files (FTP, SFTP, Dropbox, proxy)
- Fixed deletion and overwriting of exported files on external sources
- Fixed exported files being deleted during uninstallation or reset
- Fixed export of images with sizes created by the browser or other plugins
- Fixed image editor for exported images
- Fixed several issues of the proxy (HTTP status, HEAD requests, former proxy URLs)
- Fixed several issues of the queue and of imports
- Fixed further bugs (multisite, SQLite, WooCommerce, block editor, command palette)

## [5.6.2] - 06.11.2026

### Changed

- Updated dependencies

### Fixed

- Fixed detection of URLs if proxy on every file type is disabled
- Fixed URL encoding if URL uses german umlauts

## [5.6.1] - 24.10.2026

### Changed

- Updated settings library to be compatible with WordPress 7.2
- Optimized the styling of the file table
- Mark as compatible with WordPress 7.2

## [5.6.0] - 22.10.2026

### Added

- Added optional limits for the minimum and maximum file size of external files: global, per service and per file type (a limit of the service or file type replaces the global one, if both apply the stricter one is used)
- Added hint about these limits in the import dialog and error message for each file, which does not match them
- Added marking of files in the directory listing of services, which do not match these limits
- Added hooks "efml_file_import_error", "efml_file_size_limits", "efml_file_size_limits_services_without_size", "efml_service_main_settings", "efml_service_dropbox_hide_file" and "efml_service_multisite_hide_file"
- Added more PHP Unit tests and Playwright tests
- Added the file "bin/build-release.sh", which is used by the GitHub Action, Ant and Task to create the same release zip
- Added error message if the list of files in an FTP directory could not be loaded
- Added a hook "efml_ftp_use_pasv_address" to use the address an FTP server returns for passive mode
- Added a hint for FTPS servers, which do not allow the reuse of the TLS session for the data connection
- Added PHP Unit tests with real FTP, FTPS, SFTP and HTTP servers and a simulated WordPress REST API (see bin/test-servers.sh)
- Added PHP Unit tests for the export, the settings of synchronizations, the proxy, the security checks of all AJAX requests, archives and the hosting of external files
- Added "composer test-coverage" to show the code coverage of the PHP Unit tests
- Added setting for the maximum size of a single file extracted from ZIP, .tar.gz or .gz archives (default: maximum upload size of WordPress) and hook "efml_zip_max_file_size"
- Added log entry if an exported file is not saved on the FTP server, as a file with this name already exists there
- Added PHP Unit tests for the synchronization of ZIP files, YouTube channels and websites in a multisite, the directory listing of archives, the export and the checks of schedules and proxy
- Added "composer test-multisite" to run the PHP Unit tests for multisites
- Added a hook "efml_dropbox_client" to use another DropBox client (e.g. for tests)
- Added services to import URLs from CSV and XML files: upload a file or enter its URL (optionally with Auth Basic credentials), choose the URLs and import them
- Added automatic detection of the fields with URLs and of alternative text, caption, description and date in CSV and XML files (incl. sitemaps, RSS and Atom feeds, product feeds and WordPress exports), changeable in the import dialog
- Added option "Import URLs" for CSV and XML files in the media library (can be disabled in the settings of each service)
- Added automatic deletion of CSV and XML files used via the directory listing after configurable days without usage (can be disabled in the settings of each service)
- Added hint about the automatic deletion of these CSV and XML files in the media modal and as meta box on their edit page
- Added WP CLI command "wp eml cleanup_lists" to delete used CSV and XML files manually
- Added synchronization for CSV and XML files from URLs, which are downloaded again only if they have been changed
- Added hooks "efml_url_list_check_interval", "efml_url_list_max_size", "efml_url_list_max_records" and "efml_url_list_role_names" for the import of URLs from lists

### Changed

- Credentials of REST API external sources are only sent to the host of the external source
- Special handling for Imgur and Dropbox is only used for URLs on their domains
- Synchronization, export and their configuration dialogs check whether the user is allowed to use the external source
- Files in archives are read in parts and only up to the maximum size, instead of loading them completely into memory
- Archives only list and extract files with a type allowed in the settings, like all other external sources
- Optimized sync and export settings regarding their dependence
- Changed the second param on hook 'get_attachet_file' from int to mixed for better compatibility with some non-complying third-party-plugins
- Updated dependencies

### Fixed

- Fixed files with a not supported file type being visible in the directory listing of DropBox and Multisite, although hiding them is enabled in the settings
- Fixed error in the directory listing and import of Multisite for files without metadata
- Fixed credentials and hooks of a synchronization being used for following imports in the same request (e.g. further synchronizations via cron), which disabled their duplicate check and saved HTTP files locally
- Fixed error during the synchronization of SFTP directories (wrong callback for the file counter)
- Fixed deprecation of finfo_close() and curl_close() with PHP 8.5
- Fixed missing hint for FTPS servers without reuse of the TLS session with PHP 8.4 and newer
- Fixed database errors during the installation of the queue table with MySQL 8 (no default value for TEXT columns)
- Fixed settings of a synchronized external source (file types, dates) being used for other external sources synchronized in the same request, which could delete their files
- Fixed minimum and maximum file size in the configuration of a synchronization not being saved
- Fixed export action in media library being hidden if only a minimum or maximum file size for exports is set
- Fixed revert of the last import continuing after the redirect
- Fixed FTP import reading local files if the connection to the FTP server could not be established
- Fixed check for unsafe URLs staying disabled after errors during loading from an external REST API
- Fixed detection of the own website in REST API service for URLs without protocol or in other case
- Fixed import of single files from .tar.gz archives and import of not allowed file types from them
- Fixed handling of damaged ZIP and .tar.gz files
- Fixed one file too many being loaded from ZIP files in the import dialog
- Fixed .gz files not being removed from the allowed file types if they are disabled
- Fixed closing of foreign output buffers while reading .gz files
- Fixed missing credentials during import of WooCommerce product images
- Fixed warning in WP CLI import with login but without password
- Fixed wrong name of the deprecated hook "eml_schedule_interval"
- Fixed query for files in Exmage migration
- Fixed not existing intervals being saved for availability check and synchronization
- Fixed hiding of generic directories (e.g. "vendor") in local directory listing
- Fixed credentials with the value "0" not being saved
- Fixed invalid dates resulting in 1970-01-01 as file date
- Fixed JSON import being used if it is explicitly disabled
- Fixed preview of the import in the dialog preventing following imports in the same request
- Fixed files in trash being delivered by the proxy
- Fixed title of files with content-disposition header without file name or with path in it
- Fixed protection against deletion of synchronized files being disabled after deleting synchronized files
- Fixed release zip of the local build containing dev packages and an outdated Driver.js
- Fixed empty directory listing of FTP servers which return an unreachable address for passive mode (e.g. behind NAT)
- Fixed port in FTP and SFTP URLs and in URLs of files from HTTP directory listings being ignored
- Fixed links with absolute paths in HTTP directory listings
- Fixed synchronization of HTTP directories deleting unchanged files, if the deletion of unused files is enabled
- Fixed synchronization of WordPress REST API sources not importing any files, also via cron and WP CLI
- Fixed import reporting success although no file could be saved, which could result in the deletion of synchronized files
- Fixed import via SFTP not working
- Fixed import of not existing files via FTP resulting in entries without file
- Fixed empty file being left on the FTP server after a failed export
- Fixed synchronization of ZIP files, YouTube channels and websites in a multisite via cron and WP CLI
- Fixed synchronization of ZIP files not importing the files in them
- Fixed synchronization of YouTube channels not importing any video
- Fixed deletion of unused files and update marker after synchronization of external sources, whose name is not their URL (e.g. YouTube channels)
- Fixed YouTube videos not being shown to visitors without login
- Fixed availability check of YouTube videos via cron
- Fixed only the first directory of ZIP and .tar.gz archives being reachable in their directory listing
- Fixed missing subdirectories of .tar.gz archives in their directory listing
- Fixed import of the file in a .gz archive from its directory listing
- Fixed size of files in .gz archives being shown and saved compressed
- Fixed check for files in .tar.gz archives
- Fixed first external source with enabled export not being saved as main export source
- Fixed import of files from local archives in the allowed directory for local files
- Fixed synchronization and import of DropBox folders other than the root not importing any file
- Fixed import of single files from the listing of a saved external source with URLs without protocol (e.g. DropBox) using a wrong URL
- Fixed FTP connections failing if no timeout is set in the settings
- Fixed proxy not caching any file if the directory wp-content/cache does not exist, although it logged success
- Fixed change of the proxy path to a directory with not existing parent directories
- Fixed sized images of external files remaining in the proxy cache after deleting the file
- Fixed deleting of external files from FTP resulting in anonymous login attempts on the FTP server
- Fixed files in subdirectories of .tar.gz archives not being imported

## [5.5.1] - 17.10.2026

### Changed

- Hide the button to save setting on log tab
- Extended the logging of errors from Dropbox
- Optimized the visibility of dependent export settings
- Update dependencies

### Fixed

- Import via the dialog or form failed for URLs containing special characters like umlauts (affected all sources).

## [5.5.0] - 10.10.2026

### Added

- Added mp3 as additional allowed external file
- Added search field in directory listing for search for file names in the complete directory tree
  of the external source
- Added list of file sizes per service in statistics
- Added abilities for AI/MCP to list and check external files, to import multiple URLs, to manage external sources,
  the synchronization, the queue and the export, see [documentation](docs/abilities.md)
- Added settings for the abilities: enable or disable them and choose between "read only" (default) and "all"
- Added status of the abilities and hint for the needed MCP plugin in the settings
- Added some new hooks & PHP Unit tests

### Changed

- Advanced settings are divided into the sub-tabs "Plugin", "Files", "Abilities" and "Miscellaneous"
- The intro has its own section in the advanced settings in the sub-tab "Plugin"
- The intro now uses Driver.js instead of Intro.js
- Links to the settings in the import dialog are now leading to the general settings
- Proxies does use the already present mime-type instead of getting it again and again
- Logging what we get via HTTP
- Proxy settings for each file type is only visible if the files are saved external
- Optimized the abilities for interactions with AI/MCP
- Abilities return an error with the reason instead of 0 or false if they fail
- The ability to delete a URL also accepts the attachment ID and checks if the user is allowed to delete the file
- Optimized some texts
- Format bytes in statistics
- Hide generic directories (e.g., "vendor" and "node_modules") in local service
- Log entries and import results are reduced to a small set of allowed HTML elements
- Requests to the proxy for unknown files are only logged in debug mode
- External sources saved by other users can only be used by administrators (or if the setting to show all sources is enabled)
- Export settings, and the bulk export require the capability to use the export tool
- Changing the global DropBox connection requires the capability to manage the settings
- DropBox OAuth requests are now protected by a state parameter
- Multisite service checks whether the user is allowed to access the requested website
- Our post meta fields on attachments are now protected against manual changes
- Local files used as export target or temp file must be located in the allowed base directory
- Credentials are no longer written to the debug log and only exported by administrators
- Updated dependencies

### Fixed

- Fixed the events after loading the import dialog and after the import: the intro stopped after opening the import dialog and the sound after the import was not played
- Fixed fatal error if the ability to add a URL is used without attachment ID or with a login only
- Fixed wrong name of the ability category
- Fixed real import and usage of external file dates during import, which only worked if they were enabled for the
  synchronization (the real import created broken files in the media library otherwise)
- Fixed detection of URLs of files in ZIP-files by the ZIP protocol
- Fixed sum of file sizes per service in statistics, which only showed the size of a single file
- Fixed possible XSS via HTTP header of external files in the import result dialog
- Fixed missing output escaping of URLs in the log table and media modal
- Fixed fatal error in the frontend with WordPress older than 6.8 using the page builder Brizy
- Fixed fatal error for shortcodes without attributes with WordPress older than 6.5
- Fixed only first YouTube or Vimeo video per page being rendered
- Fixed plugin installation from a ZIP not stopping on failed checks
- Fixed deletion of synchronized files if the external source could not be read
- Fixed queue being blocked by URLs without credentials
- Fixed deletion of files on export targets for files, which were never exported
- Fixed export not being paused during switch to local hosting
- Fixed already exported files being exported again via bulk action
- Fixed type errors on core image filters if other plugins return unexpected values
- Fixed type errors with Brizy and Folders
- Fixed proxy not finding files with a hyphen and an "x" in their name
- Fixed thumbnails of squared sizes being re-generated on every request
- Fixed statistics being calculated on every request if no external hosted files exist
- Fixed the interval "every 20 minutes" running every 15 minutes
- Fixed wrong version parameter on enqueued files
- Fixed missing sync settings if Download List Block is active without any list
- Fixed search in the log for URLs with special characters
- Fixed to show the debug information in site health

## [5.4.0] - 30.08.2026

### Added

- Added our own list of intervals for schedules as expendable objects
- Added a hook to add custom result handler
- Added setting for max age of log entries
- Added new site health check for accessibility of the proxy folder

### Changed

- Log any server-side error during loading of a directory
- Use screen reader text for open new window hint
- Remove filter to use unsafe URLs after they have been used
- Videos are not proxied by default anymore to save this space
- Updated settings and dialog library
- Optimized some hooks with more parameters
- Optimized the switch to external hosting incl. more log entries
- Send optimized HTTP header via proxy
- Optimized deletion of old log entries
- Our custom log table is now compatible with strict database systems
- Secure proxy folder also in versions before 5.2.0
- Optimized check for max execution time
- Show the availability of services to export files
- Do not export not allowed mime types
- Typos

### Fixed

- Fixed a wrong placeholder to use an external link to Dropbox
- Fixed wrong capabilities for some term handlings
- Fixed check for development mode in WordPress < 6.3
- Fixed missing set of fields during protocol detection for files
- Fixed JavaScript to show any error during hosting switch
- Fixed error in calculation for Audio files in proxy
- Do not load support for PreventDirectAccess on every page in the backend
- Fixed export of files to Dropbox
- Fixed missing thumbnails after image has been uploaded and exported to external service

## [5.3.0] - 16.08.2026

### Added

- Added support for image handling through the page builder Brizy
- Added smoke test to check if fresh released plugin can be activated
- Added logging of crypt errors
- Added a hint during loading of the listing

### Changed

- Now PHP 8.2 or newer is required
- Compatible with WordPress 7.1
- Set refresh of permalinks via notice action on installation
- Optimized support for plain permalinks with Dropbox
- Updated dialog lib to 2.0.0
- Updated directory listing lib to 4.1.3
- Updated settings lib to 3.1.2
- Updated crypt lib to 3.0.0
- Updated all other dependencies

### Fixed

- Fixed missing psr library in releases
- Fixed wrong check for capabilities on saving terms as external sources

## [5.2.3] - 29.07.2026

### Changed

- Use encryption for the globale Dropbox token
- Updated dependencies

### Fixed

- Fixed missing permission check of the abilities (thanks to [Philipp Beick](https://www.linkedin.com/in/philipp-beick/))

## [5.2.2] - 27.06.2026

### Changed

- Ignore protocol handler without support for availability check for file check schedule
- Use user object instead of get_user() for better compatibility with older WordPress
- Optimized usage of capability checks
- Updated dependencies

### Fixed

- Fixed handling of FTP-URLs

## [5.2.1] - 19.05.2026

### Changed

- Updated dependencies

### Fixed

- Fixed missing crypt library in release

## [5.2.0] - 06.05.2026

### Added

- Added files to secure the direct access to the cache directory of the proxy
- Added compatibility with the new WordPress desktop mode

### Changed

- Optimized documentation if check for duplicates is disabled during synchronisation (they are not imported twice, however)
- Optimized option to hide the welcome notice
- Optimized security for handling of local files in hosting
- Prevent usage of credentials for URLs in the import dialog if the website does not use SSL
- Extended the dialog after saving an external source with more options
- Optimized output of YouTube URLs
- Updated support for Abilities API
- Updated dependencies

## [5.1.0] - 25.04.2026

## Added

- Added support to import and synchronize external images in galleries
  from the plugins "NextGen Gallery" and "Robo Gallery"
- Added 2 command palette commands to quick jump to external services or sources
- Added support for Abilities API for add and remove URls from the media library
- Added PHPUnitTests for uninstallation of the plugin

## Changes

- Small optimizations for the multisite support
- Changed initialization of the plugin during activation and deactivation for better compatibility with other plugins
- Optimized the uninstallation of services
- Optimized the uninstallation of settings
- Optimized permalink refresh after plugin activation
- User-token for Dropbox as now also deleted on uninstallation
- Updated the blueprint.json for an optimal preview in the playground

### Fixed

- Fixed missing hint for not existing synchronisation support for local external sources
- Fixed wrong spelled plugin slugs in some hooks
- Fixed check for file type and size on sync even if these extensions are not enabled

## [5.0.3] - 18.04.2026

### Fixed

- Fixed some issues regarding composer packages used by this plugin

## [5.0.2] - 13.04.2026

### Changed

- Show warning if SSL is not available in hosting for using Dropbox (necessary for OAuth)
- Updated dependencies

### Fixed

- Fixed a potential error for missing function wp_get_current_user() if other plugins running "WP_Query" without being embed in any hook
- Fixed missing setting where Dropbox could be connected

## [5.0.1] - 29.03.2026

### Changed

- Some typos
- Using updated settings library
- Updated compatibility with PHPStan
- Update dependencies
- Set compatibility with WordPress 7.0

### Fixed

- Fixed the missing translation for some service titles

## [5.0.0] - 07.03.2026

### Added

- Added an intro for first time users of this plugin
- Added REST API support for handling of external URLs from other WordPress-projects in your media library
- Added support for a service plugin to use AWS S3 as external source of files
- Added support for DropBox as external source of files
- Added support for a service plugin to use Google Cloud Storage as external source of files
- Added support for a service plugin to use Google Drive as external source of files
- Added support to use files from other websites in your multisite
- Added support for a service plugin to use WebDav as external source of files, e.g., usable with your Nextcloud
- Added a hook to import external URLs through third party plugins (for custom development)
- Added new URL-import dialog in backend
- Added option to delete synchronized files of single directory archive with one click
- Added option to export each newly uploaded file in media library to external sources, which are reachable via web
  -> optionally, you can delete the local files, thereby outsourcing (offloading) all your files and saving storage space
- Added option to export each file in media library to external source as described above
- Added option to export only files with specific file types or sizes, configurable as global setting for per external source
- Introduced file handling extensions and added 3 of them (date, queue, real import)
- Added option to use the date of external files in add-dialog (2nd file handling extension)
- Added option to actually import files in media library (this disables all external files functions for these files)
- Added option to choose a specific date for each file to import
- Added options to choose extensions for export, import and synchronization and there global or custom settings
- Added paginated AJAX-import to prevent timeouts for some supported external sources
- Added these 3 new options also as parameter on WP CLI command to import URLs
- Added new options for WP CLI to manage external sources
- Added option to choose, which of these extensions should be available for the handling of files
- Added file type specific icons in directory listings
- Added unique identifier for each import to prevent to avoid confusion when multiple users and imports
  are occurring simultaneously
- Added import date for each external URL
- Added new table column in media library, which shows basic URL information
- Added Taskfile as third way to build plugin release
- Added check for PHP strict usage on every release with PHPStan
- Added check for compatibility with WordPress Plugin Checker on every release
- Added support for download lists of the plugin "Download Lists with icons" incl. sync of them
- Added support for the plugin "Folders" to import external files in its folders incl. sync of them
- Added support for the plugin "Media Library Organizer" to import external files in its categories incl. sync of them
- Added support for the plugin "iFolders" to import external files in its folders incl. sync of them
- Added support for the plugin "Real Media Library Lite" to import external files in its folders incl. sync of them
- Added support for the plugin "Advanced Media Offloader" to prevent the offloading of already external files
- Added support for the plugin "Media Library Assistant" to import external files in its folders incl. sync of them
- Added compatibility with the plugin "Media Cloud Sync"
  -> do not sync external files with external clouds
  -> do sync real imported external files
- Added new file types "PDF" and "ZIP" for better supporting the handling of these files
- Added info about external files in attachment modal
- Added option to use the files dates during synchronization
- Added option to import real files during synchronization (they are just imported if they are no duplicate)
- Added option to run synchronisation for selected external sources via WP CLI
- Added privacy hint as checkbox in every import dialog, configurable in user settings
- Added WordPress Importer entry
- Added info in admin footer for pages provided by the plugin or for which it makes extensions on the called pages
- Added support for plugin "WP Extra File Types" to enabled additional possible file types to use as external files
- Added option to load upload directory via local service
- Added option to use our plugin name in each HTTP-header User Agent (default enabled)
- Added success sound after import has been run (can be disabled)
- Added option to reset the plugin in backend settings (in preparation for Cyber Resilience Act)
- Added option to unzip from an external password protected ZIP-files
- Added options to open and extract zip-files, which are already saved in media library
- Added support to open and extract multiple zip formats: .zip, .gz, .tar.gz
- Added support for .avif files
- Added option to show what will be done in import dialog
- Added support for filenames in other writing systems (like Farsi)
- Added option to hide the review begging
- Added new extension to allow import and export of external files in JSON-format (default disabled)
- Added export and import of settings for external sources
- Added options for manage export settings via WP CLI
- Added support to generate attachment entries for each external file with Polylang
- A unique job ID has been added to each imported file to enable filtering of imported external files in a single task
- Added PHP unit tests for essential functions of this plugin
- Added SBOM generation on GitHub for each release
- Added support to import service plugins, which provide support for more platforms not bundled in the main plugin
- Added support to install WordPress plugins from external sources
- Added support for multisite-installations: manage service plugins in your network
- Added capability sets to fast configuration of capabilities for each tool and service
- Added option to revert the last import
- Added configurations to quickly configure the plugin for a specific task
- Added output of all (not private) settings in site health report
- Added site health checks for cronjobs, and the availability of external sources
- Added option to export the installation hash key, which is used for any encryption

### Changed

- Changed ALL hooks to prefix with 4 characters to match WordPress Coding Standards
- Compatibility with WordPress 6.9
- Renamed "Directory Archive" to "Your external sources"
- Show processed file URLs during manual started synchronization
- Hide import button for unsupported files in directory archive
- Small optimizations on multiple codes
- Using fallback to default interval for each our events if setting of not available
- Show hide and rating on directory archive listing
- Show hint of user has configured Google Drive in a version before 5.0.0 to install the new separate plugin
- Directory reload no shows the progress
- Optimized ZIP service: no also allows to extract complete ZIP files in media library
- Updated some unfavorable text descriptions
- Updated crypt-methods for any privacy data
- Updated dependencies
- Active folder in directory listing is now marked
- Optimized styling of directory listings
- Standardize the usage of timestamp as last-modified date for each service and protocol
- Optimized check if a mime type is allowed in directory listing and during import
- Optimized detection of multiple URLs from textarea-field with different line breaks
- Optimized WooCommerce CSV-import with URLs for external files
- Re-arranged the settings for a better overview
- Multiple new hooks and updated hook documentation
- Updated settings object for better performance and more possibilities
- Extended the documentation in GitHub for all services we provide
- Extended logging is automatically enabled if WordPress is running in development mode
- Moved availability check in extension
- Renamed filter "eml_import_url_before" to "eml_import_url"
- Renamed filter "eml_blacklist" to "eml_prevent_import"
- Hosting of files can now only be changed by users with the capability to upload external files
- Synced files will be linked with its linked source in media library
- Prevent deletion of sources, which has active synced or exported files
- Import of files during WooCommerce CSV supports now also usage of credentials (you could import files e.g. from FTP)
- Using new transient object in backend for hints and errors
- Cleanup the return value for external files via get_attached_file()
- File protocol uses now "WP_Filesystem" for each file interaction
- Enabled search field for URLs in logs
- Dropbox file URLs can now be imported without any API key if they are public available
- External sources are now saved user-specific
  -> only administrators see all entries
  -> advanced option allows to show all entries for alle users
- Settings for most services are now saved on user and not global, but can be set to global
- External sources can now get an individual name
- ZIP files cannot also be opened via any supported TCP protocol
- Save used service on each external file
- Any local path will be sanitized
- Optimized URL shortener
- Now also usable as "must use"-plugin (requires a additional file to enable it)

### Fixed

- Wrong usage of import URLs from directory archives if they are using a path after the domain
- Fixed wrong link to queue list in settings and in dialog
- Fixed missing file on FTP listing if the previous files thumbnail could not be created
- Fixed missing file preview if PHP-imagick-library is not used
- Fixed usage of ZIP service on single uploaded file
- Fixed wrong capability to access the directory archive for non-administrator users
- Fixed disabling of check files event
- Fixed detection of correct file type during import process
- Fixed potential error with attached files if they do not exist
- Fixed missing visible progress-bar during synchronization
- Fixed missing saving of actual availability of each file (all were available any time)
- Fixed REST API endpoints to not using WP_Error for responses
- Fixed WP CLI command to delete error entries from queue

### Removed

- Removed the hook "eml_import_fields" as we do not use fields in this form anymore
- Removed the hook "eml_import_url_after" as it could be better used via the hook "eml_after_file_save"
- Removed support for Google Drive in the main plugin, a second service plugin is now necessary to use it

## [4.0.0] - 2025-05-14

### Added

- Added option to synchronize directories with files on every supported protocol
- Added support for the plugins CatFolders, Filebird and Folderly to import files in specific folders of this plugins
- Added support for the plugin Enhanced Media Library to add imported files to their categories
- Added a wrapper for all settings of this plugin for easier management in the future
- Added custom intervals for any cron event this plugin delivers
- Added option for import local files from the chosen directory via the queue (for very large directories)
- Added support to add external SVG files

### Changed

- PHP 8.1 is now minimum requirement
- Optimized styling of list of directory services
- Optimized handling of import through directory services
- Moved import tasks from general Files in own object Import, which is now also a directory listing object
- Multiple code optimizations
- Extended support for YouTube channel imports
- Extended help for using Imgur images
- Renamed Directory Credentials to Directory Archive
- Optimized hint if PHP-module zip is missing for the ZIP service
- More hooks

### Fixed

- Fixed error on import on any files from local hosting
- Fixed to early loading of translations
- Fixed error on GoogleDrive import, which would break if a duplicate is detected
- Fixed potential error of sodium encryption is used and failed
- Fixed faulty check for existing schedules
- Fixed missing check for duplicate YouTube videos during import of them
- Fixed the preview of files in FTP service (which also prevents the usage of FTP-files as service)
- Fixed wrong "Go to logs" URL if import failed
- Fixed typos

## [3.1.1] - 2025-04-05

### Added

- Added support for trashed media files

### Changed

- Optimized check if a mime type is allowed
- Extended hook documentation
- Updated compatibility with WordPress 6.8
- Small style optimizations in directory listings
- Some text updates

### Removed

- Removed not necessary check if GoogleDrive is usable in hosting

## [3.1.0] - 2025-03-02

### Added

- Added support for image meta-data (like caption) for external hosted images
- Added more hooks
- Added Third Party support for Block Editor and Elementor
- Added link to support forum on our plugin in plugin list
- Added link to support forum in add URLs dialog

### Changed

- Optimized the settings objects for future independence from this plugin
- Usage of external embedded YouTube URLs in Block Editor is now possible
- Choose your YouTube videos from local media library in Elementors Video widget
- Remove some unused codes

### Fixed

- Fixed refreshing of permalinks (which as been run on every request until now)
- Fixed potential error on WP CLI function to add Google Drive connection
- Fixed missing support for plugin PreventDirectAccess
- Fixed some typos

## [3.0.0] - 2025-02-15

### Added

- Added Services to platforms which host files, usable for local host, FTP, YouTube and ZIP-files atm
- Added management for credentials of these external platforms
- Added possibility to import files from Google Drive as external files
- Added possibility to add YouTube- and Vimeo-videos as external files
- Added possibility to import Youtube-Channel-Videos as external files via YouTube API
- Added marker for proxied files
- Added possibility to customize the handling of adding new URLs to media library with custom PHP
- Added more hooks
- Added GitHub action to build plugin releases
- Added log for deleting temp file during import

### Changed

- Do not download files via http protocol which should not be hosted locally
  => speed up the import & reduce space usage
- Optimized check if HTTP-file should be saved locally by file type
- Optimized updating or installing log- and queue-tables during plugin update
- Optimized upload dialog regarding the credential usage if browser used autofill-functions
- Optimized FTP- and SFTP-handling for external files regarding its import
- Embed our own CSS- and JS-files in backend only if necessary (speeds up loading time there)
- Extended logging in debug mode
- Updated dependencies
- Moved changelog from readme.txt in GitHub-repository
- Reduced number of calls for external file thumbs
- Small optimizations on WooCommerce support during import for products via CSV
- Optimization of many texts

### Fixed

- Fixed potential error with import of YouTube videos
- Fixed output of hint it file is not available
- Fixed potential error if URL is already on media library
- Fixed partially wrong saving of meta-data on external media files
- Fixed wrong check for already existing thumbs of external files
- Fixed styling of single URL upload field
- Fixed logging of deleted URL with its proxied path
- Fixed wrong quick start documentation URL

## [2.0.4] - 2025-01-26

### Fixed

- Fixed missing WooCommerce settings on activation

## [2.0.3] - 2024-12-15

### Changed

- Internal Test-release (not published on wp.org)

## [2.0.2] - 2024-11-23

### Added

- Added option to use the external file date instead of the import date

### Fixed

- Fixed hook documentations

## [2.0.1] - 2024-11-11

### Changed

- Small optimizations on texts for better translations
- GPRD-hint is now also shown for old installations if it is not disabled

### Fixed

- Fixed update handler for WordPress 6.7
- Fixed setting of capabilities for Playground
- Fixed setting of capabilities on update

## [2.0.0] - 2024-11-10

### Added

- Revamped plugin
- Added queue for importing large amount of URLs
- Added support for import of directories with multiple files
- Added support for different tcp-protocols
- Added support for FTP-URLs
- Added support for SSH/SFTP-URLs
- Added support for file-URL (to import from local server)
- Added support for credentials for each tcp-protocol
- Added wrapper to support third party plugins or platforms, e.g. Imgur or Google Drive
- Added support for Rank Math
- Added warning about old PHP-versions
- Added option to switch external files to local hosting during uninstallation of the plugin
- Added WP CLI option to switch hosting of all files to local or external
- Added documentation for each possible option in GitHub
- Added link to settings in plugin list
- Added migration tool to switch the external files from Exmage to this one
- Added thumbnail support for proxied images
- Added settings for videos which now can also be proxied
- Added import and export for plugin settings
- Added a handful help texts for WordPress-own help system
- Added multiple new hooks
- Added statistic about used files.
- Added warning regarding the GPRD of the EU (could be disabled)

### Changed

- Compatible with WordPress 6.7
- External files which are not provided via SSL will be saved local if actual website is using SSL
- Extended WP CLI support with documentation, progressbar, states and arguments
- Replaced settings management with optimized objects
- Optimized proxy url handling
- Optimized build process for releases
- Optimized transients of this plugin
- Optimized log table with much more options
- Replaced dialog library with new one
- Renamed internal transient prefix for better compatibility with other plugins
- Move support for already supported plugins in new wrapper

### Fixed

- Fixed some typos
- Fixed error with import of multiple files via WP CLI

## [1.3.0] - 2024-08-25

### Added

- Added possibility to switch the hosting of images during local and extern on media edit page
- Added new column for marker of external files in media table

### Changed

- Compatibility with plugin Prevent Direct Access: hide options for external fields

### Fixed

- Fixed some typos
- Fixed wrong proxied URL after successful import of images

## [1.2.3] - 2024-08-17

### Changed

- Updated dependencies

## [1.2.2] - 2024-06-05

### Changed

- Updated compatibility-flag for WordPress 6.6
- Updated dependencies

### Fixed

- Fixed potential error on attachment pages

## [1.2.1] - 2024-05-05

### Added

- Added support for hook of plugin "Download List Block with Icons" for mark external files with rel-external

### Changed

- Updated compatibility-flag for WordPress 6.5.3
- Updated dependencies

## [1.2.0] - 2024-04-14

### Added

- New import dialog with progress and extended info about the import

### Changed

- Show proxy hint on file only if proxy is enabled
- Optimized style for box with infos about external files
- Updated compatibility-flag for WordPress 6.5.2
- Updated dependencies

## [1.1.2] - 2024-03-06

### Fixed

- Fixed possible error during check for current screen
- Fixed usage of URLs with ampersand on AJAX-request

## [1.1.1] - 2024-03-04

### Changed

- Proxy-slug will now also be changed with simple permalinks
- Updated compatibility-flag for WordPress 6.5
- Updated hook documentation

### Fixed

- Fixed support for spaces in URLs
- Fixed typo in examples in hook-documentation
- Fixed possible notice in transient-handler
- Fixed usage of proxy with simple permalinks

## [1.1.0] - 2024-02-04

### Added

- Added multiple hooks

### Changed

- Prevent usage of plugin with older PHP than required minimum
- Optimized content type detection
- Optimized attachment title handling with special chars
- Updated compatibility-flag for WordPress 6.4.3
- Updated dependencies

## [1.0.2] - 2024-01-14

### Added

- Added hook documentation
- Added hint for hook documentation in settings

### Changed

- Optimized handling of upload-form if nothing has been added there

### Removed

- Removed language files from release

# [1.0.1] - 2023-10-21

### Changed

- Updated compatibility-flag for WordPress 6.4
- Compatible with WordPress Coding Standards 3.0

### Fixed

- Fixed error in settings-save-process
- Fixed typo in translations

## [1.0.0] - 2023-09-04

### Added

- Initial release
