# Import from local directory

This section describes how you can import files from a local directory on the project hosting.

## Requirements

You only need the absolute path of the directory. You can see this under Tools > Website status > Info.

## Note

The absolute path must be specified with a leading `file://`.

Example: `file:///var/www/website/httpdocs/picture.png`

## Permissions

Only users with the permission for the service "Local server directory" (settings → "Advanced" → "Permissions") could import local files, also if they enter the path directly as URL or add it to the queue. Requests without logged-in user (e.g. scheduled synchronizations and WP-CLI) and the hook `efml_add_url` are not affected. Only files below the allowed base directory (the document root of your hosting, see the hook `efml_file_base`) could be imported and are shown in the listing of local directories.
