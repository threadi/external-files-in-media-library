# WordPress REST API

With the WordPress REST API, you can manage external files in the media library
remotely as well. The plugin provides an endpoint for this purpose
that can be addressed using various methods.

Access is only possible with valid authorization. This can be done, for example, with the
application password provided by WordPress.

## The endpoint

`/wp-json/efml/v1/file/`

## Methods

### POST

* Creates a new entry for an external URL in the media library
* The user needs the capability for external files (otherwise status 403) and for the service of the URL (otherwise the file is not added)
* Parameters:
  * "url" with the external URL
  * "login" with a login (optional)
  * "password" with the corresponding password (optional, only used with "login")
  * "fields" with the fields of the connection, like the import dialog uses them, e.g. `{"login":{"value":"user"},"password":{"value":"secret"}}` (optional, used instead of "login" and "password")
* Response:
  * Status 200 without content, if the file has been added
  * Status 400 with a message, if no URL is given or the file could not be added

### GET

* Returns the data of an external file in the media library
* The user needs the capability "manage_options" (otherwise status 403)
* Parameters:
  * "url" with the external URL
* Response:
  * Status 200 with the data of the file: "url" (the URL this website uses for the file, without credentials), "post_id", "title", "date", "filesize", "protocol", "file_type", "local_saved" and "proxied"
  * Status 400, if no URL is given
  * Status 404, if the URL is not an external file in the media library

### DELETE

* Deletes a specified external URL
* The user needs the capability for external files and must be allowed to delete the file (otherwise status 403)
* Parameters:
  * "url" with the external URL
* Response:
  * Status 200 without content, if the file has been deleted
  * Status 400, if no URL is given
  * Status 404, if the URL is not an external file in the media library

## Notes

* All protocols supported by the plugin are supported in this way.
* It is not possible to delete automatically synchronized files in this way.
