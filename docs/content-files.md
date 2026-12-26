# Files in your contents

Contents often contain files, which nobody has added to the media library: an image embedded by its URL from another website, a background image in a page builder, a video in a widget. The browsers of your visitors load them directly from the other server and transfer e.g. their IP address to it. If such a file is removed there, it is missing in your content.

This plugin finds these files and delivers them via your media library. **Your contents are never changed:** only the URLs in the output of your website are replaced. If you remove this plugin, your contents are the same as before.

## Find the files

Media → "Add External Files" → "Find files in contents" → "Search in contents" (requires WordPress 7.0 or newer, with older versions use [WP CLI](cli.md)). The quickstart offers this as goal "Find external files in your contents", too.

* The search reads your posts, pages and all other public contents, templates, widgets, the settings of your theme and the data of page builders. It runs in the background and changes nothing.
* It never starts on its own the first time. After that, changed contents are checked automatically.
* Revisions and contents in the trash are not searched.
* Files, which are only added by JavaScript or by the code of a plugin during the output, are not found.

## Decide for each file

| Location | Possible actions |
|---|---|
| On another server | "Add to media library": the file is imported and delivered via your media library from now on |
| On another server, also in your media library | "Deliver via media library": the existing file is used |
| File of your media library | "Offload": the file is exported to your external source, if the [export](features.md) is enabled |
| Local file, not in your media library | "Add to media library": the file gets an entry in the media library, its URL stays the same |
| Already an external file | none, just for your information |

* "Ignore" hides a file from the open ones, e.g. if you embed it intentionally.
* "Do not deliver via media library anymore" ends the replacement, your content uses the original URL again. The file stays in your media library.
* All actions could be used for several files at once.
* Files on other servers are only shown as preview after a click, as your browser would load them from there.
* "Unconfirmed" files have a URL without file extension. They are only requested, if you add them.
* If you delete such a file from the media library, your contents load it from the other server again. You are warned before.

Make sure that you are allowed to use these files: your website delivers copies of them.

## What you should know

* **File types without proxy:** if the proxy is not enabled for a file type (settings → "Delivery"), the browser still loads such files from the other server. By default, this applies to PDF files, for example. The list shows a hint at these files.
* **Editors:** they still show and load the original URL, as it is saved in your content.
* **Styles of page builders:** many of them save background images in CSS files. If such a file contains one of these URLs, a changed copy is used (in `uploads/efml-css`). The original file is not changed. This does not apply to the CSS files of plugins and themes.
* **Responsive images:** WordPress does not know that the URL belongs to a file of your media library, so it does not add further sizes to these images. Existing ones (`srcset`) are replaced, too, if they are delivered via the media library.
* **WordPress 6.2 to 6.8:** URLs are replaced in contents, excerpts, widgets and template parts. The complete page and CSS files are only covered since WordPress 6.9.
* **Page caches:** the pages with a changed file are cleared in Comet Cache, LiteSpeed Cache, SiteGround Speed Optimizer, W3 Total Cache, WP Fastest Cache, WP-Optimize, WP Rocket and WP Super Cache. Clear other caches and a CDN on your own.

## Hints in the backend

After the search, the number of open files on other servers is shown in Tools → "Site Health" and in the dashboard widget. The details of a file in the media library show the contents, which use it.

## Supported editors and page builders

Block editor (also with additional blocks like Kadence Blocks and Greenshift), classic editor, Akash Visual Layout Builder, Avada, Beaver Builder, Bold Page Builder, Breakdance, Bricks, Brizy, Divi 4 and 5, Elementor, Enfold, Kubio, Live Composer, Nimble Page Builder, Oxygen, Post and Page Builder, SeedProd, SiteOrigin Page Builder, Themify Builder, Visual Composer, WPBakery Page Builder (also in Salient), WP Page Builder and Zion Builder.

Their data are also searched, if the page builder is not active at the moment.

## For developers

* WP CLI: `wp eml content_scan` and `wp eml content_files`, see [WP CLI commands](cli.md)
* Abilities: `scan-content`, `list-content-files` and `handle-content-file`, see [abilities](abilities.md)
* Add your own page builder: extend `ExternalFilesInMediaLibrary\ThirdParty\PageBuilder\Page_Builder_Base` and add the name of your class via the hook `efml_third_party_support`. All methods have default values.

| Hook | Purpose |
|---|---|
| `efml_content_scan_post_types` | Change the searched post types |
| `efml_content_files` | Change the files found in a text |
| `efml_content_url` | Change the URL, which is used in the output |
| `efml_replace_content_urls` | Prevent the replacement, e.g. on specific pages |
| `efml_content_url_changed` | Runs after a URL has been activated or deactivated, e.g. to clear a cache |
| `efml_content_scan_finished` | Runs after the search |
