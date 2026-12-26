# Who can load external files

By default, everyone who knows the URL of an external file on your website could load it. You could restrict this to logged-in users or to chosen roles and users.

Requires _External Files in Media Library_ 6.3.0 or newer.

## Three levels

| Level | Where |
|---|---|
| All external files | Settings → "Delivery" → "Proxy" → "Access to files" |
| One external source | Media → "Your External Sources" → action "Access to files" |
| Single files | Edit the file → box "External file" → "Change access", for several files the bulk action "Set access to external files" in the list view of the media library |

The action for external sources is only shown, if you enable it in the settings → "General Settings" → "Options for handling files" → "Additional actions for external sources". Existing restrictions stay active, if you disable it.

The most specific setting is used: the one of the file, otherwise the one of its external source, otherwise the one for all external files. So a single file could be public, although its external source is restricted. If a file belongs to several external sources with own settings, a user must match all of them.

You could choose:

* **Public:** everyone, as before.
* **Logged-in users:** every user who is logged in on your website, in a multisite only users of this website.
* **Selected roles and users**

Administrators and users who are allowed to edit a file could always load it. All others get the error 404 ("not found"), so they do not learn that the file exists.

The setting for all external files also applies to files which you have exported from your media library, e.g. to your logo. Sharing an external source is something else: it decides who could use the source in the backend.

If you delete an external source with an own setting, its files keep this setting.

## Who could change it

By default only administrators. Choose further roles in the settings → "Advanced" → "Permissions" → "Set access to files". These users could only change files they are allowed to edit and their own external sources. They could also make protected files public.

## How the files are protected

Restricted files are always delivered by your website, even if the proxy is disabled for their file type. Shared caches (e.g. CDNs) are told not to store them, and browsers have to ask your website on each use.

For files without direct access at the source, your website could redirect to a signed link (see [prevent direct access at the source](private-files.md)). For restricted files such a link is valid for 5 minutes at most. Until then, it works for everyone who gets it.

### Locally saved files

Your web server delivers files in the uploads directory by itself, without asking WordPress. Therefore restricted files which are saved locally are moved with all their image sizes to a protected directory `uploads/.efml-protected-…` and get a URL of the proxy. Links to their former URLs in your contents are replaced during the output, if the replacement of local URLs is enabled. Direct calls of the former URLs from other websites do not work anymore.

If the file becomes public again, it is moved back and gets its former URL. If there is another file with this name in the meantime, it is not overwritten and the file gets a new URL. After changes for many files the move is continued in the background via WP-Cron. Until then the remaining files are still public.

The directory is protected by a random name, by files for Apache and IIS, and many configurations of nginx block names with a leading dot. Tools → Site Health shows whether your web server delivers files from there. For nginx you could deny it explicitly:

```nginx
location ^~ /wp-content/uploads/.efml-protected- {
    deny all;
}
```

If you uninstall this plugin, all files are moved back to the uploads directory and are public again. If you only deactivate it, protected files could not be loaded until you activate it again.

## Limits

* **Address at the external source:** if a file is public there, everyone who knows this address could load it. The box of the file shows a hint. For exported files use [prevent direct access at the source](private-files.md).
* **Embedded videos**, e.g. from YouTube or Vimeo, are not delivered by your website and could not be protected.
* **Already loaded files:** copies in browsers or CDNs from the time when the file was public remain until they expire there. Clear the cache of your CDN.
* **Names:** titles and descriptions of the files are not hidden, only the files themselves.
* **WooCommerce:** buyers could download restricted files of their products, as WooCommerce checks the order.
* **Multisite:** the settings apply to each website separately.

## Hooks

* `efml_file_access_rules` – the rules which apply to a file.
* `efml_file_access_allowed` – whether a user could load a restricted file, e.g. for an active membership.
* `efml_protected_file_names` – the names of the files of an attachment which are moved to the protected directory.

```php
add_filter( 'efml_file_access_allowed', function ( bool $allowed, int $attachment_id, int $user_id ): bool {
	return $allowed || ( $user_id > 0 && 'active' === get_user_meta( $user_id, 'my_membership', true ) );
}, 10, 3 );
```
