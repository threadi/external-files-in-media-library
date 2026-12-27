# What is possible?

External Files in Media Library does more than adding single URLs to your media library. This page shows the features by goal and leads you to the settings and the detailed documentation.

**Not sure where to start?** The quickstart guides you step by step through the most common tasks and configures everything for you: Media → "Add External Files" → "Quickstart". See [quickstart](setup.md).

## I want to …

### … use files from other locations in my media library

Add files via their URLs or choose a service, e.g. FTP, Dropbox, YouTube, another WordPress website or, with extensions, AWS S3, Google Drive or WebDAV. The files are used like local files, but stay on their external source.

Images, which browsers load directly from their external source (without the proxy of your website), get their dimensions during the import: only the start of the file is loaded for it (or the file, which the import loads anyway, e.g. from an FTP server). Their sizes (thumbnail, medium, the sizes of your theme …) use the original image with the dimensions, which WordPress would calculate for the size, so `<img>` tags, SEO plugins and the REST API get the right width and height. Images, which have been imported without proxy before version 6.2.0, have no dimensions saved: their sizes use the dimensions of the sizes in the settings like before. Via the proxy, the sizes are created in its cache from the original image like WordPress creates them (cropped or proportional), always in the format of the original image, when they are requested the first time.

Alternative text, caption and description are taken from the source, if it has them: from another WordPress website via its REST API, from another website of the network and the caption from the IPTC data of images (also without proxy). The title of a file is always its file name, as the proxy uses it in the URL of the file (e.g. `/emlproxy/image.jpg`). Synchronizations update these values, unless you have changed them in your media library: your changes are kept. Copies of a file (e.g. its translations with Polylang) keep their own values.

* In the backend: Media → "Add external files" or "Add New Media File"
* Documentation: [Quick start](quickstart.md), [protocols](protocols.md), [import of single files and directories](import/directories.md)
* In the media dialog of the editors: the tabs "Insert from URL" and "From external source", see [media dialog](media-dialog.md)

### … find external files in my contents and deliver them via my website

Images and other files, which are embedded in your contents by their URL, are loaded directly from the other server by the browsers of your visitors. The plugin finds them in posts, pages, templates, widgets and the data of more than 20 page builders. You decide for each file, whether it should be delivered via your media library. Your contents are never changed, only the URLs in their output.

* In the backend: Media → "Add External Files" → "Find files in contents" (since WordPress 7.0) or via the quickstart
* Documentation: [Files in your contents](content-files.md)

### … synchronize directories automatically

Save a directory as external source and let new, changed and deleted files be synchronized at an interval you choose. Large directories with thousands of files are imported in the background. Optionally, the files of subdirectories are synchronized too. As long as the synchronization of an external source runs, it is not started again (e.g. by its interval or by "Now"): the running synchronization is completed.

* In the backend: Media → "Your external sources", settings → "Synchronization"

**Preview:** If you synchronize an external source manually, you see before what would happen: how many files would be added, updated and removed, which files cannot be processed (e.g. as their file type is not allowed) and how many remain unchanged. Choose which of these changes are made. Unchanged files are not loaded again.

* The preview only reads the list of files, it loads and changes nothing. Problems during the download of a file are therefore only visible afterwards.
* A file is changed, if its size or its modification time differs from the last synchronization. For files, which have been synchronized before version 7.0.0, the first preview is an estimate.
* Files are only removed, if "Delete unused files" is enabled in the settings, and only those you have seen in the preview.
* The preview is available for services, which provide a list of their files: FTP, SFTP, DropBox and the extensions for S3, Google Cloud Storage, Google Drive and WebDAV. For all others you only confirm the synchronization.
* The scheduled synchronization, WP CLI and the abilities make all changes without preview, also those you have deselected before.
* Disable the preview for all in the settings → "Synchronization" → "Show preview", for single roles in the "Permissions for tools" or only for yourself with "Disable preview" in the dialog. "Enable preview" in the same dialog shows it again.
* Documentation: [Directories](import/directories.md)

### … check why a connection does not work

The connection test checks an external source step by step and shows in plain words whether you can import and export files, what does not work and what you can do.

* In the backend: Media → "Your external sources", action "Check connection". It is also offered, if an external source could not be loaded, in the preview of synchronizations and in the dashboard widget. In an opened external source, "Run connection test" checks the opened directory.
* It checks whether the server is reachable, the access data are valid, the directory is readable, a file could be uploaded, downloaded and deleted, exported files are public available and enough storage space is left.
* A small text file is uploaded and deleted again. If this is not possible, a small existing file is downloaded instead, so the import is checked nevertheless.
* A connection, which is only allowed to read, is fine for imports: the test shows this as restriction, not as error.
* Available for local directories, FTP, SFTP (only import), Dropbox and the extensions for S3, Google Cloud Storage, Google Drive and WebDAV. The storage space is only checked, if the service tells it: Dropbox, Google Drive, local directories and some WebDAV servers (e.g. Nextcloud).
* "Technical details" contains a text without access data for the support.

### … share external sources with other users

Administrators can share single external sources with roles and users, e.g. the Dropbox folder with the press images with all editors. These users can open the external source and import files from it, also in the media dialog of the editors. Synchronization, export, renaming, deleting and saving an own copy are reserved for its owner and administrators.

* In the backend: Media → "Your external sources", action "Share" in the menu of the external source
* If you do not see the action: enable it in the settings → "General Settings" → "Options for handling files" → "Additional actions for external sources".
* Requirement: the users are allowed to use external files and the service of the external source (settings → "Permissions"). The dialog shows, who does not have the permission for the service yet.
* The access data are not shown to these users and only used for files of this external source.
* For FTP, SFTP, WebDAV, Dropbox and local directories the sharing is limited to the saved directory. For services without fixed paths, e.g. AWS S3, Google Cloud Storage and Google Drive, the external source also shows only its directory. But who knows the exact address of another file in the same bucket or account, can import it. Use own access data with limited rights there.
* If each user has an own connection to Dropbox, the connection of its owner is used for a shared external source.
* If the website uses one common Dropbox connection, each user with the permission for Dropbox can open the whole account, also without sharing. To share only single folders, switch Dropbox to a connection for each user.
* After the end of the sharing, the external source can not be used anymore. Already imported files stay in the media library.

### … offload my media and save storage space

Export new uploads and existing files to an external source, e.g. AWS S3 and S3-compatible storages (Hetzner, IONOS, Wasabi …), Google Cloud Storage, FTP, Dropbox or WebDAV. Afterward, they are used as external files and take up no space on your hosting. Optionally, the files could be sorted into folders by year and month. With the placeholder for the timestamp in the structure of the folders you use the object versioning: each export gets its own URL, so outdated caches of CDNs and browsers are bypassed.

Browsers and CDNs could cache the files: AWS S3, S3-compatible storages and Google Cloud Storage save the header "Cache-Control" with each exported file (one day, with object versioning one week, change it via the hook `efml_export_cache_control`; files without direct access at the source get none). Files delivered via the proxy of your website could be cached for one day as well, but not longer than the proxy caches them, if their URL contains their version: WordPress adds it to the URLs it creates for the output (e.g. in `srcset` and for featured images), and it changes with every change of the file (e.g. by an image optimizer), so browsers load changed files at once (hook `efml_proxy_file_version`). URLs without version (e.g. saved in your contents) are checked on every use: browsers ask whether the file has changed and get only a short answer without the file, if it has not (change the caching via the hook `efml_proxy_cache_control`). Files without direct access at the source and protected downloads of WooCommerce are only cached by the browser of the visitor, never by CDNs.

With the option "Export in background" in the export settings, new uploads are not exported during the upload, but right away in the background, the oldest first; until then, they are used as local files. Files from 50 MB (e.g. videos or downloads) are always exported this way, so the upload is not interrupted by time limits of the web server (change the size via the hook `efml_export_large_file_size`, 0 disables it). Large files are read as stream and uploaded in parts, where the service supports it (e.g. AWS S3 and S3-compatible storages from 16 MB, Dropbox, Google Drive, Google Cloud Storage). With the extension "Export by file size" in the export settings, you could limit the export to files of a minimum or maximum size, globally and per external source: the log names the size and the limit of each file, which is not exported, the media library marks these files. Files, which are already in your media library, are exported with one click: settings → "Export" → "Export existing files". They are not exported, if other plugins only create their sizes again (e.g. to regenerate thumbnails or to remove a watermark), so these plugins could still work with their local files (hook `efml_export_is_upload`). They are exported one by one in the background, the admin bar shows the progress. A click on it opens the queue, where you could see each file and export files again, which could not be exported. The quickstart offers this as option, too. In the media library, the filter for external files (list and grid view) shows the files, which wait for their export ("Will be exported") or whose export has failed ("Export failed"). In the list view such files have the actions "Export now", which exports them right away, and "Show errors", which opens the log with the errors of this file.

Images are exported together with their sizes and their original image, if the service of the external source supports it (local directory, FTP, Dropbox, AWS S3 and S3-compatible storages, Google Cloud Storage, WebDAV, Google Drive). The sizes are delivered exactly like the images themselves: via the proxy of your website, if it is enabled for images, otherwise from the external source. Your images get a `srcset` with their sizes. Files without direct access at the source deliver their sizes always via the proxy. Images, which have been exported before, get their sizes via settings → "Export" → "Export sizes of exported images". If you create the sizes of exported images again, e.g. with `wp media regenerate` or the plugins "Regenerate Thumbnails", "Force Regenerate Thumbnails", "Regenerate Thumbnails Advanced" or "Perfect Images" (see [other plugins](plugins.md)), the plugin downloads the original image for this moment, exports the new sizes and removes the local files again. Sizes which have been replaced stay on the external source, as your contents could still use them, and are deleted together with the image. The same applies to the image editor of WordPress (crop, rotate, scale and "Restore image"): the edited image is exported under its new name, the former files stay as backup on the external source. The block editor could crop and rotate exported images, too. Plugins, which rename files, are supported, too: "Media File Renamer" with every external source, other plugins if they could reach the files (e.g. with the local directory as external source or with local copies kept after the export). The renamed files are exported, the former files are deleted on the external source. If you delete an exported file, it is deleted everywhere: on each external source it has been exported to (also if its export has been switched off in the meantime), with its sizes and former files, and its local copies. Files, which could not be deleted at the moment (e.g. the extension of the service is not active), are deleted later via the queue (settings → "Status" → "Queue"), with growing wait times between the attempts (5 minutes, 15 minutes, 1 hour, then every 4 hours). Files, which do not exist anymore on the external source (e.g. as you deleted them there), are treated as deleted. If the export of a new upload fails (e.g. because the external source is not reachable for a moment or many files are uploaded at once), the file stays local and is exported again via the queue, two more times after 5 and 15 minutes; sizes, which could not be exported, are exported again three times every 10 minutes. If a plugin is active, which optimizes or renames the local files after the upload (Imagify, ShortPixel, Smush, EWWW Image Optimizer, TinyPNG, Converter for Media, Media File Renamer), new uploads are exported 5 minutes later, so the optimized or renamed files are exported. Image optimizers, which create variants of your images in modern formats (WebP, AVIF) beside them (Imagify, EWWW Image Optimizer, ShortPixel, TinyPNG, Converter for Media, Modern Image Formats), are supported, too: the variants are exported together with the image and its sizes, deleted with it and restored with it. The proxy delivers them to browsers, which support their format, under the same URL as the image; without proxy, the images are delivered in their own format. For Imagify and ShortPixel, which optimize via their API, the export waits until they report the end of their optimization. Uploads, whose export still waits, are marked with "Will be exported" in the media library. Since WordPress 7.1 the block editor creates the sizes of uploaded images in your browser: such uploads are exported as soon as the browser has saved their sizes (if the browser is closed before, after one hour with sizes created on the server).

Files, which you inserted into your contents before their export, keep working: their local URLs (also of their sizes) are replaced with their actual URLs during the output. Your contents in the database are not changed. This also applies to the header and background image of your theme, the template parts of block themes (e.g. header and footer), the additional CSS and URLs in other notations, which page builders use (e.g. `https:\/\/…` in their settings or `/wp-content/uploads/…` without domain). Where the plugin could not replace the old URL (e.g. in the block editor, directly in templates of block themes or in CSS files of page builders), WordPress redirects the request for the deleted local file to its actual URL. This only works, if your web server forwards requests for missing files to WordPress, which is the default with Apache and the usual configuration of nginx; tools → "Site Health" shows whether it works on your website and how to fix it. The block editor and the classic editor show these images in any case: if they could not be loaded via their old URL, they are shown with their actual URL, without changing your contents.

Do you want to stop the offloading or deactivate the plugin? Restore the exported files with one click: settings → "Export" → "Restore exported files". They are downloaded and saved as local files at their original path, their sizes are created again. Afterward they are normal local files and your contents work also without the plugin. Only images and links, which you inserted after the export with their proxy URL (e.g. `/emlproxy/image.jpg`), need the plugin: as long as it is active, the proxy redirects them to the local file (also for their sizes); insert such files again in your contents to be independent of the plugin. The same applies to external files, which you saved as real local files (real import). The export is disabled for this, the copies on the external sources are kept or deleted, as you choose. If you deactivate the plugin while exported files exist, a dialog offers the restore first. During the uninstallation and the reset of the plugin the exported files are restored, too, and they are never deleted. During the uninstallation external files (e.g. files added via their URL) are deleted from the media library by default: settings → "Advanced" → "Plugin" → "Delete external files on uninstallation". If you disable this option and enable "Switch external files to local hosting during uninstallation", they are saved as local files instead; if both options are enabled, the files are deleted. The settings, the logs and the external sources of the plugin are always deleted during the uninstallation.

Do you want to use only single files locally for good? Use the action "Import as real file" in the media library for a file or as bulk action. This works with external files of all services, which could download their files. A file, which is already saved locally (e.g. from Dropbox), only loses its external connection. An exported file is restored at its original path and **its copy on the external source is deleted**. If the original path is in use in the meantime, it gets a new file name. Restrictions of the access do not apply afterward. Files of a central media library and files taken over from another offload plugin are excluded.

Did you export files with the setting "Do not delete local files" and want to free the storage space now? Delete their local copies with one click: settings → "Export" → "Delete local copies". Each file is loaded from its external source before, its local copy is only deleted, if this works. Sizes, original images and variants (e.g. WebP) are only deleted, if they exist on the external source; images without exported sizes get their sizes exported before. Files taken over from other offload plugins keep their local files. The files are processed one by one in the background.

Do you want to optimize images later, which are exported already? Image optimizers need the local files of the images, so the plugin saves local working copies for them. With EWWW Image Optimizer this happens on its own, if you click "Optimize now!" or "Re-optimize" for an image in the media library. For the bulk optimization of all image optimizers, for single images of the other image optimizers and for "Restore original" of EWWW Image Optimizer (it needs its local backup) save the working copies before: settings → "Export" → "Prepare exported images for image optimizers". The images are saved locally at their original path with their sizes and their original image, also backups of the image optimizers saved before; the images are still delivered from their external sources. As soon as the image optimizer reports the end of its work for an image (EWWW Image Optimizer, Imagify, ShortPixel, TinyPNG, Smush), its changed and new files are exported: optimized files replace the files with the same name on the external source, new files (e.g. WebP or AVIF) and the backups of the image optimizer (as `image.ewww-backup.jpg`, `image.imagify-backup.jpg` etc.) are added, and the local files are removed. Backups, which the image optimizer removes after a restore, are deleted on the external source, too. Unchanged files are not uploaded again. Image optimizers without such a report (e.g. Converter for Media) need one more click afterward: settings → "Export" → "Export optimized images". Images with working copy are marked in the media library. The working copies are saved and finished one by one in the background, via WP CLI with `wp eml working_copies`. On copies of your website, no working copies are saved; working copies saved before are only finished on the main website.

If the primary external source for exports could not be used (e.g. because the extension of its service has been deactivated), no files are exported, also not to the other external sources. They stay local files, a hint in the backend names the reason. If you do not need the external source anymore, switch off its export in the list of your external sources. Your settings are kept: as soon as the reason is gone, the export works again and "Export existing files" exports the files uploaded in the meantime.

Do you use a plugin, which finds and deletes unused media? Be careful: deleting an exported file deletes it on its external sources, too. External files have no local file and their usage via external URLs could often not be detected, so such plugins could show them as unused or broken. "Media Cleaner" is supported: it checks exported files via their former local URLs in your contents, files imported from external sources are always considered as used (hook `efml_media_cleaner_check_external_files`), local copies and working copies of exported files are not shown in its filesystem scan, and FTP sources are not contacted during its scans. While a file is in the trash of Media Cleaner, it is not delivered; restore it there, if it is still needed. With other plugins of this kind, check each file before you delete it. How other plugins work with external files: [other plugins](plugins.md).

* In the backend: settings → "Export", then enable the export for an external source
* Documentation: [Directories](import/directories.md) for the external sources, the documentations of the extensions for their services

### … switch from another offload plugin

Files, which WP Offload Media, Advanced Media Offloader, Stowaway or Offload Media – Cloud Storage have offloaded, could be used as external files without uploading them again. Local copies and the data of the other plugin are kept.

* In the backend: quickstart → "Switch from another offload plugin"
* Documentation: [migration](migration.md)

### … prevent direct access at the source

Export files to storages, which are not public. Nobody could load them directly from there, your website delivers them via its proxy or via temporary links. Who may load them via your website is decided by your website, e.g. WooCommerce for downloads of products.

* In the backend: "Prevent direct access at the source" in the export settings of an external source, settings → "Delivery" → "Proxy"
* Documentation: [Prevent direct access at the source](private-files.md)

### … define who can load the files

Restrict external files to logged-in users or to chosen roles and users: for all files, for each external source or for single files. All others get the message that the file was not found.

* In the backend: settings → "Delivery" → "Proxy", action "Access to files" at an external source (enable it in the settings → "General Settings" → "Options for handling files"), "Change access" at a file
* Documentation: [Who can load external files](file-access.md)

### … keep access data out of the database

Define the access data of the services as constants in your `wp-config.php`, also for several connections per service (e.g. two FTP servers).

* In the backend: settings → "Services" shows which constants are used
* Documentation: [Credentials via constants](constants.md)

### … work safely with copies of my website

On copies of your website (e.g. a staging website), files are not exported to or deleted on external sources and scheduled synchronizations are paused. This works automatically. Reading and delivering files is not affected.

* In the backend: a hint appears on a copy, with the choice to use it as main website
* Documentation: [WP CLI](cli.md) (`wp eml site`)

### … use one media library for all websites of a multisite

Choose a website of the network as central media library, also several ones in groups: uploads of the websites are saved there, the websites use its files. Deletions, new files and changes of caption and alternative text arrive in all websites. You decide which websites could use a file and which websites could delete files. The central media library could export its files to an external source (e.g. Dropbox or Cloudflare R2), which is then the only storage of the files of all websites of its group.

* In the backend: network administration → Settings → "External files"
* Documentation: [Multisite](multisite.md)

### … be notified if something is wrong

The plugin sends a message via email or to Slack, if something happens. In a table you choose for each event, where the message is sent to. Nothing is enabled by default.

| Event | When |
|---|---|
| Synchronization completed | after each successful synchronization |
| Synchronization failed | the files could not be read or not completely, no files were found anymore or the last synchronization has been aborted, e.g. by a time limit |
| Connection to an external source lost | daily check of all external sources, which are synchronized or used for the export |
| External files are not available anymore | result of the regular check of the availability (interval in the general settings) |
| Storage space is running out | daily check of the same external sources, if the service tells the free space: Dropbox, Google Drive, local directories and some WebDAV servers. The limit could be changed (default 1,024 MB) |
| Import failed or aborted | imports in the background or via the queue. Errors in the import dialog are shown there, and what you cancel yourself is not reported |

* A problem is reported once, not with each check. As soon as it is solved, you get a short message. What is found at the same time is sent in one message.
* **Email:** Without an own address, the message is sent to the email address of the administration of the website. If you enable emails after synchronizations, the option "Email notification" in the settings of the synchronization is enabled, too. With it, you can set an own address for each external source. It gets all messages about this source and always the result of its synchronizations. If you disable the option, the emails after synchronizations are disabled, too.
* A link at the end of each email leads to the place, where you can disable it.
* **Own design:** Copy `templates/notification-email.php` from the plugin to `external-files-in-media-library/notification-email.php` in your child theme and change it there. The available values are listed at the top of the file, the test message shows you the result. If your file has an error, the template of the plugin is used and the error is logged.
* **Slack:** Create an app with an "incoming webhook" for your channel in Slack and enter its URL. It is saved encrypted and not exported with the settings.
* "Send test message" checks both ways. If a message does not arrive, the reason is in the log.
* Access data and parameters of URLs are never part of a message. On copies of your website the external sources are not checked.
* For developers: add own channels with `efml_notification_channels`, own events with `efml_notification_events` and change the recipients with `efml_notification_email_recipient`.

In the backend: Settings → "External files in Media Library" → "Notifications"

### … automate tasks

* [WP CLI](cli.md) for imports, synchronizations and maintenance
* [REST API](rest.md) to manage external files from other systems
* [Abilities](abilities.md) for AI agents and the MCP adapter

## Find things quickly

* **Quickstart:** Media → "Add External Files" → "Quickstart" guides you through the most common tasks, see [quickstart](setup.md). It is only shown to administrators.
* **Choose a service:** Media → "Add external files" shows all services as tiles. Icons show which features each service offers (synchronization, export, no direct access at the source, access data via constants). Use the filter "Features" above them to show only services with specific features. Services from extensions, which are not active, are listed below "More services with free extensions" and could be installed and activated there. Services, which need a connection first, show the button "Connect". Why some services need an extension is explained in [extensions](extensions.md).
* **View of the services:** Since WordPress 7.0 you can search and sort the services and choose between grid and table. The gear offers further settings, e.g. the size of the tiles. Your settings are saved for your user, "Reset view" restores the defaults. Older versions of WordPress show simple tiles with the filter "Feature".
* **View of your external sources:** Since WordPress 7.0 you can search, sort and filter your external sources, e.g. by their service or by the state of synchronization and export, and choose between table and grid. The columns show the state of synchronization and export, a click on it opens the settings to turn them on and off. "Synchronize" starts the synchronization right away. All other actions, e.g. to rename an external source or to delete its files, are in the menu at the end of each row, also the settings. The actions "Share", "Access to files" and "Export as JSON" are only shown, if you choose them in the settings → "General Settings" → "Options for handling files". If something is not available, the column shows it and a click explains why. Your settings are saved for your user. Users only see the options they have the permission for and only their own external sources, administrators see all of them. Older versions of WordPress show a table with the same options.
* **Dashboard:** The widget "External files" shows what has to be done (e.g. files that could not be exported or are not available anymore), what is running at the moment, your next synchronizations and the amount of external files. Without external files it leads administrators to the quickstart. It is only shown if you use the export or the synchronization or if there is something to do, and each user only sees what they are allowed to use. You can hide it via "Screen Options".
* **Command palette:** Press `Ctrl + K` (`Cmd + K` on macOS) on any page of the backend and enter e.g. "FTP", "S3", "Export" or the name of one of your external sources. Services are also found by other names, e.g. "Nextcloud" for WebDAV or "Hetzner" for the S3 extension. The command palette is available on all pages of the backend since WordPress 6.9. It also finds single settings, e.g. "offload" or "timeout", and opens them highlighted.
* **Search in the settings:** The field at the top right of the settings filters the settings of the actual tab while typing. The tabs show the number of their matches, a list below the settings shows the matches in other tabs and pages of this plugin. Settings, which are only shown if another setting is enabled, are listed with a link to this setting.
* **Media dialog:** The filter for external files and a mark on external and exported files are also in the dialog to choose media files, see [media dialog](media-dialog.md).
* **Help:** The tab "Help" at the top right of the pages of this plugin starts with "What is possible?".

## Get help

Click on **Help** next to the title of the pages of this plugin and enter what you want to do, a keyword or an error
message. You find the same search in the help of WordPress (at the top right), in the import dialog and in the command
palette (Ctrl + K): enter your question there and choose "Ask the help for external files".

* **Without AI:** the help texts, settings and pages are searched by your words.
* **With AI:** if your WordPress is connected with a provider in *Settings → Connectors* (WordPress 7.0 or newer), you get
  an answer in your language with fitting links and help texts. Your question and the texts of the help are sent to this
  provider, but no files, access data or addresses of your website. Each user could ask 30 questions per hour, the costs
  depend on your provider.

Known error messages are explained in the dialogs, in the log and in the connection test. The original message is kept in
the technical details.

For developers:

* Add own help texts and explanations: extend `ExternalFilesInMediaLibrary\Plugin\Knowledge_Base_Entry` and add your class
  with `efml_knowledge_base_entries`. `get_patterns()` returns the messages, which the entry explains. Own groups are added
  with `efml_knowledge_base_groups`.
* `efml_assistant_use_ai` disables the AI, `efml_assistant_models` changes the preferred models and `efml_assistant_limit`
  the amount of questions per hour.

## Structure of the settings

| Tab | Contains |
|---|---|
| General Settings | Basic settings for the import, the dialog and the handling of files, additional actions for external sources |
| Services | Overview of all services and their settings, the navigation shows only the services you use |
| Delivery | "File types" with one section for each file type (images, videos, PDF …) and "Proxy" |
| Export | Export of files to external sources |
| Synchronization | Synchronization of external sources |
| Notifications | Messages via email and Slack |
| Advanced | Files, plugin, abilities, miscellaneous, permissions |
| Status | Logs, queue, statistics |
| Integrations | Settings for other plugins like WooCommerce, Polylang or Instant Images (only if one of them is active) |

A service counts as used, if an external source or an external file uses it, if its access data are defined as constants or
if one of its settings has been changed. All other services are found in the overview under "Further services" and via the
search. With the hook `efml_service_is_used` you decide it yourself.

Sections of file types without changed settings are collapsed. File types with changed settings are open and marked with
"(customized)". If you collapse or open a section, this is remembered for your user.
