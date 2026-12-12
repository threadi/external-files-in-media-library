# Import from SFTP/SSH

This section describes how you can import files from an SFTP/SSH directory.

## Prerequisites

The SFTP/SSH directory must be accessible for import with one of the following protocols:

* `sftp://`

Access data is always required. The import of anonymous FTP directories is not supported.

The hosting must provide the PHP library _ssh2_connect_. If you have question about this contact your hosting support.

## Note

The specification of a URL with visible access data is _not_ supported.

Example: `sftp://login:password@example.com/example.png`

The import of a directory uses only the files directly in it. The synchronization could also use the files of its
subdirectories, see [subdirectories during the synchronization](directories.md#subdirectories-during-the-synchronization).

## Examples

### Single file

To import a single file from an SFTP/SSH account, enter the SFTP/SSH URL of this file together with the SFTP/SSH access data.

Example of a URL: `sftp://example.com/example.png`

### Import directory

To import all files of an SFTP/SSH directory, enter the SFTP/SSH URL of this directory together with the SFTP/SSH access data.

Example of a URL: `sftp://example.com/directory-name/`

### Permissions

Only users with the permission for the service "FTP" (settings → "Advanced" → "Permissions") could import files via FTP, FTPS and SFTP, also if they enter the URL directly or add it to the queue. Requests without logged-in user (e.g. scheduled synchronizations and WP-CLI), the hook `efml_add_url` and the product import of WooCommerce are not affected.
