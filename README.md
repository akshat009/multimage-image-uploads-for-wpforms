# Multimage – Multiple Image & Photo Upload for WPForms

![Banner](.github/readme/banner.png)

**Add multiple image and photo uploads to WPForms Lite with instant AJAX uploads, custom limits, and email attachments. No Pro required.**

[![WordPress Plugin Version](https://img.shields.io/wordpress/plugin/v/multimage-image-uploads-for-wpforms)](https://wordpress.org/plugins/multimage-image-uploads-for-wpforms/)
[![WordPress Tested](https://img.shields.io/wordpress/plugin/tested/multimage-image-uploads-for-wpforms)](https://wordpress.org/plugins/multimage-image-uploads-for-wpforms/)
[![License: GPL v2+](https://img.shields.io/badge/license-GPL--2.0--or--later-blue)](https://www.gnu.org/licenses/gpl-2.0.html)

WPForms Lite does not include an image or photo upload field. Multimage solves this completely free — adding a dedicated **Multi Image Upload** field that lets visitors attach multiple photos, screenshots, and images to any WPForms form with instant AJAX pre-upload and email attachments without purchasing WPForms Pro.

[![Watch Multimage Walkthrough](https://img.youtube.com/vi/XG80kG8uRe0/maxresdefault.jpg)](https://www.youtube.com/watch?v=XG80kG8uRe0)

**[Try it live in your browser](https://playground.wordpress.net/?plugin=wpforms-lite&plugin=multimage-image-uploads-for-wpforms&php=8.2&url=/wp-admin/admin.php%3Fpage%3Dwpforms-overview)** — no install required, via WordPress Playground.

**[Live on the WordPress Plugin Directory →](https://wordpress.org/plugins/multimage-image-uploads-for-wpforms/)**

## Features

- **Multi Image Upload Field** — easily drag and drop into any WPForms form from the Standard Fields panel
- **Built for WPForms Lite** — accept multiple image uploads on your forms without paying for a WPForms Pro license
- **Works with AJAX on or off** — images pre-upload instantly via AJAX on selection, ensuring zero data loss during form submission
- **Individual Remove Buttons** — visitors can preview selected photos and remove unwanted images before submitting
- **Custom Field Settings** — configure Button Text, Max File Uploads, Allowed File Extensions, and Max File Size (MB) directly in the builder
- **Email Attachments** — uploaded images are attached directly to WPForms notification emails
- **Email Template Integration** — image links are automatically included in the `{all_fields}` email tag
- **Strict Security & Validation** — server-side content-based MIME validation (images only), file extension whitelist, and size limit checks
- **Automatic Cleanup** — temporary uploads from abandoned form submissions are automatically deleted after 24 hours
- **Clean Media Library** — uploaded images are saved in your WordPress uploads folder without cluttering your WordPress Media Library

## Screenshots

| Front-end field | Field settings (builder) |
|---|---|
| ![Front-end field](.github/readme/screenshot-1.png) | ![Field settings](.github/readme/screenshot-3.png) |

## How it works

When a visitor selects images, each file uploads immediately to a temporary folder through a secured AJAX endpoint. Lightweight tokens travel with the form submission, and on successful submission the files move into the standard WordPress uploads directory.

## Developer hooks

Since 2.0.0 the plugin can be extended without editing it. All hooks are prefixed `miuwpf_`.

| Hook | Type | Arguments | Use it to |
|---|---|---|---|
| `miuwpf_field_options` | action | `$field, $field_obj` | Add option rows or a section to the field in the form builder |
| `miuwpf_field_display_attrs` | filter | `$attrs, $field, $form_data` | Add `data-*` settings to the field wrapper for your script (other attributes are dropped) |
| `miuwpf_hard_max_size` | filter | `$bytes` (default `10485760`) | Raise or lower the hard per-file size cap |
| `miuwpf_after_temp_store` | action | `$path, $token` | Process an upload in place right after it is stored (e.g. strip EXIF) |
| `miuwpf_validate_image` | filter | `$error, $path, $config` | Reject a stored image on submit by returning an error message |
| `miuwpf_promote_target` | filter | `$target, $token, $config, $form_data` | Change the folder (`dir`, inside uploads) and `filename` an image is saved to |
| `miuwpf_promoted` | action | `$result, $token, $config, $form_data` | React to an image saved to its final place (`url`, `file`) |
| `miuwpf_email_attachments` | filter | `$paths, $email, $form_data` | Change the files attached to the notification email |
| `miuwpf_submission_complete` | action | `$field_results, $fields, $entry, $form_data` | Get every saved image of a submission at once |
| `miuwpf_cleanup_ttl` | filter | `$seconds` (default `86400`) | Change how long unsubmitted uploads are kept |

The frontend is an Interactivity API store (`miuwpf`). Your own classic script (depend on `wp-hooks`) can extend it through `wp.hooks`:

| Hook | Type | Value / arguments | Use it to |
|---|---|---|---|
| `miuwpf.buttons` | filter | `[]`, `ctx` | Add picker buttons, e.g. `{ label: 'Take Photo', capture: 'environment' }` |
| `miuwpf.prepareFile` | filter | `Promise<File>`, `file`, `ctx` | Change a file before upload (resize, compress); reject with an `Error` to refuse it |
| `miuwpf.uploader` | filter | `defaultUploader`, `ctx` | Replace the upload; return a function `( file, ctx ) => Promise<{ token }>` |
| `miuwpf.progress` | action | `item`, `percent` | Show progress; call `ctx.progress( percent )` from a custom uploader |

`ctx` holds `element` (the field wrapper), `item`, `settings` (`name`, `max`, `maxSize`, `exts`), `ajaxUrl`, `nonce` and `i18n`.

For files built on the server (for example from chunked uploads), `MIUWPF_Plugin::instance()->ingest_file( $path, $name )` runs the same checks as a normal upload and returns a token (or `null` if the file is rejected).

Example: save images into a folder per form.

```php
add_filter( 'miuwpf_promote_target', function ( $target, $token, $config, $form_data ) {
	$target['dir'] = 'form-uploads/form-' . absint( $form_data['id'] );
	return $target;
}, 10, 4 );
```

## Development

The plugin needs PHP 8.2 or newer (since 2.1.0) and WordPress 6.9 or newer.

This repo includes the full development setup — PHPUnit tests with [Brain Monkey](https://github.com/Brain-WP/BrainMonkey) for mocking WordPress core functions:

```bash
composer install
vendor/bin/phpunit
```

Production releases are mirrored to the [WordPress.org SVN repository](https://plugins.svn.wordpress.org/multimage-image-uploads-for-wpforms/) — `trunk/` there is the canonical shipped source.

## Other Plugins by Me

Check out my other free plugins on the WordPress Plugin Directory:

* **[Flash Sale Stock Guard for WooCommerce](https://wordpress.org/plugins/flash-sale-stock-guard-for-woocommerce/)** — Stop overselling during limited drops and flash sales by reserving stock at add-to-cart.
* **[Quovex Blocks](https://wordpress.org/plugins/quovex-blocks/)** — Modern Gutenberg blocks: Filterable Query Grid, Post Carousel, Content Showcase & Notification Banner.
* **[Story Video Block](https://wordpress.org/plugins/story-video-block/)** — Fast video player, YouTube/Vimeo embed & video testimonials block for Gutenberg with click-to-play lazy loading.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).

---

*This is an independent, third-party add-on. It is not affiliated with, endorsed by, or sponsored by WPForms or Awesome Motive, Inc. "WPForms" is a trademark of its respective owner and is used here only to describe compatibility.*
