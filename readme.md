# Simple Image Sizes

**Contributors:** mediapapa, rahe, jaz_on
**Tags:** images, custom sizes, thumbnails, regenerate thumbnails, cropping
**Requires at least:** 6.4
**Tested up to:** 7.1
**Stable tag:** 3.2.6
**Requires PHP:** 8.0
**License:** GPLv2 or later
**License URI:** [http://www.gnu.org/licenses/gpl-2.0.html](http://www.gnu.org/licenses/gpl-2.0.html)

Create custom image sizes, adjust cropping, and regenerate thumbnails directly from your WordPress Media settings.

## Description

This plugin lets you create custom image sizes for your site. Override your theme sizes directly on the Media settings page, regenerate thumbnails, and copy `add_image_size` PHP for your theme.

### ℹ️ Simple Image Sizes, a Mediapapa product

**Simple Image Sizes will always remain free.** It is actively maintained by me (Nicolas Juen). I'm also building [Mediapapa](https://wordpress.org/plugins/mediapapa/), a complementary plugin focused on understanding and organizing your media library. [> More on these changes](https://www.wp-mediapapa.com/blog/simple-image-sizes-update/)

### Features

- Insert images in posts at the right size using your custom sizes.
- Control whether each size appears in the "Insert media" size dropdown.
- Regenerate thumbnails in bulk from **Settings → Media**, and pick which sizes to rebuild.
- Copy generated `add_image_size` PHP for your theme when you want to keep sizes and deactivate the plugin.
- Regenerate from the **Media** library: one file at a time or with list bulk actions.
- Regenerate from a single attachment’s edit screen.
- Approximate end time and clearer feedback while bulk regeneration runs.

[Contribute on GitHub directly.](https://github.com/Rahe/Simple-image-sizes)

## Installation

**WordPress 6.4+ and PHP 8.0+ required.**

1. Download, unzip and upload to your WordPress plugins directory
2. Activate the plugin within your WordPress Administration Backend
3. Go to Settings → Media
4. Configure your new image sizes and regenerate the thumbnails!

## Frequently Asked Questions

### Where can I add image sizes?

Go to Settings → Media, then you can add an image size. You have to add a unique custom name without any spaces or special chars.
The best is to use something like my-custom-size.
Then you have several fields for configuring the image size, the width, the height, cropping.
And then you can choose if the image is displayed on the media insertion or not ( this will be displayed on the dropdown list ).

### Who maintains this plugin?

Nicolas Juen, the original author, continues to lead maintenance together with the Mediapapa Team.

### How does Simple Image Sizes relate to Mediapapa?

Simple Image Sizes focuses on creating and regenerating image sizes. Mediapapa focuses on understanding and organizing your media library (usage, cleanup, duplicates, and related workflows).

## Settings API

The plugin requires WordPress 6.4+ and PHP 8.0+. Its `custom_image_sizes` option is registered in the `media` group with an object schema and an empty array as its PHP default. It is available through `/wp-json/wp/v2/settings`; WordPress requires `manage_options` for both reading and writing this endpoint, as well as saving the media settings form.

The option maps size names to objects containing `w` and `h` (nonnegative integers), plus optional `c` (crop boolean, legacy 0/1 flag or crop position), `n` (public label), `s` (editor insertion flag), `custom` and `theme` (ownership flags). REST requests require dimensions and reject unknown fields or invalid values. The sanitizer removes undeclared fields, drops rows containing no declared fields, normalizes form values and strips markup from labels. Invalid top-level PHP input preserves the previous option.

Settings and abilities share one image-size definition for field schemas and crop normalization. The option keeps its existing storage keys and legacy flags; abilities expose descriptive field names and boolean flags. Unknown fields already stored by an older version are removed on the next successful save, without an automatic database migration.

The admin crop choices, size registration and PHP export use the same crop definition. Size discovery and regeneration use WordPress's registered sub-size API. Disabled sizes (both dimensions zero) stay editable in the settings but are omitted from export and regeneration. The bootstrap injects the same definition into the settings, abilities, main plugin and admin controllers; the media controller generates the PHP export directly and passes the definition to its template.

A REST settings update replaces the entire size map. Send all definitions to preserve them, or use the individual abilities for targeted changes. An empty map clears the configured definitions. Updating the option does not regenerate images or delete image files.

## Abilities API

When the WordPress Abilities API is available (WordPress 6.9+), the plugin registers these abilities. Every ability requires `manage_options` and is exposed through the authenticated WordPress Abilities REST API.

| Ability | Purpose | REST method |
| --- | --- | --- |
| `simple-image-sizes/list-sizes` | List native, registered and configured sizes | GET |
| `simple-image-sizes/create-size` | Create a custom size | POST |
| `simple-image-sizes/update-size` | Partially update a custom size or override a theme/plugin size | POST |
| `simple-image-sizes/delete-size` | Delete a custom size definition | DELETE |

Creation requires `name`, `width` and `height`. Names must start with a lowercase letter and contain only lowercase letters, digits, underscores or hyphens (64 characters maximum). Dimensions are nonnegative integers; at least one must be positive. Optional fields are `crop` (boolean or a position such as `left_top`), `label` and `show_in_editor`. Defaults are no crop, the size name as label and no editor insertion visibility. Updates require `name` and preserve omitted fields.

Each size response contains `name`, `width`, `height`, `crop`, `label`, `show_in_editor` and `source` (`core`, `registered`, `custom` or `override`). Listing returns an array of these objects. Deletion returns `name` and `deleted`. `show_in_editor` reflects the plugin's setting for adding the size to the media insertion dropdown.

```php
$result = wp_get_ability( 'simple-image-sizes/create-size' )->execute( [
    'name'           => 'card',
    'width'          => 640,
    'height'         => 480,
    'crop'           => 'center_center',
    'label'          => 'Card',
    'show_in_editor' => true,
] );
// Check is_wp_error( $result ) before using the returned size.
```

REST execution uses `/wp-json/wp-abilities/v1/abilities/{ability-name}/run`. POST requests send a JSON body containing `input`. DELETE requests pass `input[name]` as a query parameter. Listing needs no input. Use WordPress-supported authentication, such as an application password over HTTPS.

Native sizes are protected. Deletion is limited to custom definitions stored by the plugin; it cannot remove a theme/plugin override. Changes apply immediately and persist in Settings > Media. No ability regenerates images or deletes existing files; regenerate existing thumbnails separately. Older WordPress versions continue to work without registering abilities.

## Development tests

Run `npm run test:php` for the PHP suite and `npm run test:e2e` for the Playwright browser suite. See [the e2e guide](tests/playwright/README.md) for installation, the shared WordPress test environment, coverage and debugging commands.

## Screenshots

### 1. Settings page

![](.wordpress-org/screenshot-1.png)

### 2. Get PHP for the theme

![](.wordpress-org/screenshot-2.png)

### 3. Choose the sizes to regenerate and regenerate them

![](.wordpress-org/screenshot-3.png)

## Changelog

- 3.2.6
  - Limit Mediapapa promotion to a dismissible notice shown once per plugin version on the Plugins screen, plus a link below Settings > Media
  - Register notice dismissal as private user metadata, excluded from the REST API
  - Preserve attachment-level metadata, including WordPress 7.1 companion files, during thumbnail regeneration
  - Require manage_options when loading the media list for bulk regeneration
- 3.2.5
  - Add optional dismissible admin notice on Media library and Settings > Media about Mediapapa (not shown when Mediapapa is already active)
  - Remember notice dismissal per user until the next release or a new plugin activation
  - Add short maintenance line with link below thumbnail regeneration on Settings > Media
  - Add filters and constants for Mediapapa CTA and blog URLs
  - Tighten capability checks on media AJAX actions that were missing them
  - Sanitize post types in regeneration queries and fix empty check after filtering post types
  - Align single-image and featured-image regeneration with attachment and post edit permissions; show regenerate controls only when allowed
  - Media settings: limit SIS list-table styling to the regeneration block so the core settings table layout stays intact
  - Media settings: drop the WordPress "fixed" list-table class on regeneration tables so all columns stay visible on smaller widths
  - Admin: reduce flash of "Update" / "Get PHP" controls before JavaScript hides them (CSS aligned with script behavior)
- 3.2.4
  - Security fix on image size name displayed into media page. Props Ibuki Sato of Nippon Engineering College of Hachioji.
- 3.2.3
  - Update minimum php version to 8.0
  - Fix vendor error with composer, case sensitive problems
- 3.2.2
  - Update minimum version
  - Add CI/CD for releases
  - Add wp-scripts for the compilation
- 3.2.1
  - Remove the .git file
  - Add phpcs file
- 3.2.0
  - Compatibility to 4.9.X
  - Reformat code and improve maintenability
- 3.1.1
  - Make translatable the link on admin featured image metabox
  - Add filter to allow to remove the button : filter SIS/Admin/Post/Display_Thumbnail_Regenerate
- 3.1.0
  - Regenerate images from the featured image
  - Use wp_send_json since the minimum WordPress version is 3.5
- 3.0.10
  - Remove text-domain on the header for language pack
- 3.0.9
  - Reuse the after_setup_theme for image size registering
  - Code formatting and cleaning
  - Check compatibility wth 4.3
- 3.0.8
  - Fix potential bug on error ajax
  - Stop using init hook and use after_setup_theme for image size registering
  - Update underscore cdn version for WP install without it
  - Remove useless timer_start
- 3.0.6
  - Fix bug for the image adding
- 3.0.5
  - Fix bug on condition
- 3.0.4
  - Fix global add_image_size
- 3.0.3
  - Add Hebrew translations thanks to Atar4U
- 3.0.2
  - Fix version check for the image crop positions
  - Add Hebrew translations thanks to Atar4U
- 3.0.1
  - Change the template render method for non apache webservers : [https://wordpress.org/support/topic/fatal-error-1190?replies=6](https://wordpress.org/support/topic/fatal-error-1190?replies=6)
  - Remove ambigious ids for the css bugging WooCommerce : [https://wordpress.org/support/topic/bad-css-style-administration](https://wordpress.org/support/topic/bad-css-style-administration) and
  - Right code for counting the elements on backoffice  : [https://github.com/Rahe/Simple-image-sizes/issues/20](https://github.com/Rahe/Simple-image-sizes/issues/20)
  - Fix bug on regenation and _e instead of __ : [https://plugins.trac.wordpress.org/ticket/2259](https://plugins.trac.wordpress.org/ticket/2259)
- 3.0
  - Revamping all the code, change classes and structure
  - Use grunt for compiling files
  - Handle the 3.9 new cropping position
  - Remove aristo css
  - Use UI from WordPress
- 2.4.3
  - Remove some php notices
  - Remove notice when wrong image size
- 2.4.2
  - Selective regeneration fix by g100g on [http://wordpress.org/support/topic/regenerating-fix](http://wordpress.org/support/topic/regenerating-fix)
- 2.4.1
  - Remove function not working on admin file
- 2.4
  - Made for 3.5 and up
  - Refactoring PHP/Javascript code
  - Javascript improvements
  - Remove useless UI
  - UI improvements
  - Global PHP performance improvements
- 2.3.1
  - Add Ajax bulk actions on medias list
    - Add ajax thumbnail rebuild on single media
- 2.3
  - Add the custom size name in the attachment insertion
  - Exclude post_type wich do not support the post-thumbnail feature
- 2.2.5
  - Debug the regeneration buggy!
  - Complete the french translation
  - Security update for single regeneration, include the nonce this time :)
- 2.2.4
  - Add security nonces for every actions
  - Put the messages at the begining of the log
  - Add a select all checkbox Thank to cocola
  - Add the german translation thanks to glueckpress
  - Remove notice tnahks to christianwach
  - Remove useless and buggy for my scripting pointers
- 2.2.3
  - Do not force network usage
- 2.2.2
  - Debug js for the buttons
  - Remove console.log calls
- 2.2.1
  - Use buttonset for the checkboxes
  - Add Pointer for WordPress 3.3
  - Fix translation in French
  - Some medias queries for small windows ( change size of buttons and alignment )
- 2.2
  - Add new version of css aristo
  - Add some icons
  - Display button for saving changes only when changes detected
  - Display message when a size is modified but not saved and wanted to regenerate
  - Debug functionnality when regenerating only some sizes, metas not crushed
  - Add solo regenerating
  - Remove displaying for theme/not theme sizes
  - Use WordPress class for small inputs
- 2.1
  - Add javascript timer
  - Improve javascript and more IE friendly
  - You can now choose if you want to display the image sizes in image insertion or not
  - Handle errors and messages
  - Remove some css useless rules
  - Fix bad translation for french
  - Remove accents in image sizes
  - Do not update size properties if there is an ajax query for an another size name
- 2.0.3
  - Resolve issue with theme sizes witch by default are displayed as not cropped. Thanks to momo360modena for the bug signalment.
- 2.0.2
  - Remove debug on php for javascript
  - Resolve issue with the different versions on jquery ( like in WP3.2 ) with attr return for checked components
- 2.0.1
  - Resolve javascript issue when clicking on delete button
  - Resolve issue of never unchecking crop button
- 2.0
  - Code refactoring
  - Update translations
  - Ajaxification of the process
    - Deleting by Ajax
    - Updating by Ajax
    - Adding by Ajax
  - Change UI
  - Change theme
  - Handle ajax errors
  - Handle not modified sizes, cropped
  - Handle same names
  - Sanitize the names
  - Customize jQuery ui
  - Customize jQuery ui theme
  - HTML5 Elements
  - CSS3 Animations
- 1.0.6
  - Minify javascript names
  - Change progressbar style
  - Add animations on progressbar
- 1.0.5
  - Only add css and js script in the media page to avoid any javascript error in other pages
  - Rectify css
  - Add function to get the code for the function.php file of the theme
  - Don't redefine the Wordpress basic size names
- 1.0.4
  - Fix the add_image_size issue ( height and width reversed )
- 1.0.3
  - Fix the plugin language
  - Add some translations
  - Externalise some css
  - Add sizes in the image adding to an article
  - Add setting link in the plugins list
  - Use admin_url instead of home_url
  - Add legend for colors
  - Some code refactoring
- 1.0.2
  - Fix the plugin license
- 1.0.1
  - Add POT file
  - Add french translation
- 1.0
  - First release
  - Thumbnail regenerate
  - Image size generation
