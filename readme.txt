=== MiraQlum Image Optimizer ===
Contributors: miraqlum
Tags: webp, image optimization, heic, metadata, privacy
Requires at least: 6.7
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.7.0
License: GPLv2 or later

Prepare new images locally during upload. Resize, convert to WebP and check metadata, with a processing report in the Media Library.

== Description ==

MiraQlum Image Optimizer prepares new uploads on your WordPress server. It leaves existing Media Library items alone and requires no external image processing service.

Choose how to handle PNG files once in Settings. You can keep PNG or request WebP conversion. If you previously used "Ask during upload", the plugin now keeps PNG without interrupting the upload. Existing explicit choices are preserved.

**Privacy warning:** A permitted original can be uploaded when optimization fails or would save no space. It may retain EXIF, GPS coordinates, IPTC, XMP or other metadata. Media URLs can be public even when a post is unpublished. Remove sensitive information before uploading if disclosure would be unacceptable.

= What happens to each image? =

* The plugin checks the actual image type and can correct a misleading image extension, such as a WebP file named with a .jpg extension. WordPress permissions, allowed types and safety limits still apply.
* The plugin can resize images, adjust orientation, convert formats, clean metadata and normalize color. It verifies generated output before using it. Across all formats, a replacement must be smaller than the source.
* When conversion or verification fails, only a validated and permitted source can continue through the normal WordPress upload process. Unsafe or invalid input can still be rejected. WordPress may apply its own image scaling and create additional sizes.
* Open the attachment in the Media Library to see the processing report. It distinguishes an optimized image from a skipped or unnecessary conversion and indicates a corrected extension. For a retained source, do not assume that metadata was removed or that colors were normalized to sRGB.

= Formats and settings =

* JPEG, JFIF, PNG, WebP and static GIF processing depends on server image editor support. Animated GIFs are left alone to preserve animation.
* HEIC, HEIF, Canon HIF and TIFF support depends on the upload path, WordPress and available server codecs. Canon CR2 and CR3 RAW files are unsupported.
* Adjust WebP quality, maximum dimension and filename suffix. New installations derive the default suffix from the site domain.
* Optional ALT prefill uses the final filename when the ALT field is empty. It skips generic camera and screenshot names.
* Profile-based color conversion uses Imagick with LCMS and the bundled sRGB profile. A server with GD alone may be unable to process an image with an unfamiliar color profile.

Created and maintained by Péter Márkus / MiraQlum.

== Installation ==

1. Install and activate MiraQlum Image Optimizer from the Plugins screen.
2. Open Settings from the plugin row and choose your image and PNG preferences.
3. Upload images to the Media Library. Open an attachment to review its processing report.

== Languages ==

The source strings are English and use the `miraqlum-image-optimizer` text domain. WordPress.org translations are managed through translate.wordpress.org and delivered through the standard WordPress language-pack system. The release package contains no bundled translations.

== Legal Notice ==

The plugin is provided under GPLv2-or-later on an "as is" basis. Regular WordPress, database and file backups are recommended. The user/site operator is responsible for copyright, licensing, trademark, privacy, personality/publicity and other usage rights relating to uploaded or published images.

== Changelog ==

= 0.7.0 =
* Correct eligible image extensions using the actual file type.
* Replace per-upload PNG questions with a saved preference. The former "ask" mode keeps PNG.
* Keep a validated, allowed source when processing fails or no smaller verified output is available. The retained image may contain private metadata.
* Show optimization status and filename corrections separately from the native upload result.

= 0.6.5 =
* WordPress.org manual-review packaging fix: removed the internal `CHECKSUMS.sha256` manifest from the production plugin archive because it is not a permitted/necessary runtime plugin file.
* No image-processing, MIME, privacy, sRGB, ALT, PNG, parser, admin, security, or translation behavior changed.

= 0.6.4 =
* Aligned translation loading with the WordPress.org language-pack system: removed the explicit `load_plugin_textdomain()` loader, custom locale-family fallback and bundled PO/MO/POT files from the directory release package.
* Clarified the plugin's purpose: saving time by turning repetitive pre-upload image preparation into a local, verification-first upload-time workflow.
* Clarified the distinct scope: new uploads only, no bulk Media Library rewrite, no external optimization service requirement, and fail-closed output verification.
* Removed the separate `DISCLAIMER.md` production file; the essential legal/liability notice remains in the plugin admin and readme, eliminating the previous Plugin Check unexpected-markdown warning.
* Image-processing, MIME, privacy, sRGB, ALT, PNG decision, parser and safety-limit logic are unchanged.

= 0.6.3 =
* WordPress.org submission metadata fix: removed the duplicate Plugin URI header because it was identical to the Author URI.
* Author URI remains https://miraqlum.com. No image-processing, security, privacy, sRGB, ALT, PNG, or admin behavior changed.

= 0.6.2 =
* Fixed WebP privacy verification so valid RIFF/WebP files end cleanly at the declared RIFF boundary instead of being misclassified as parser failures.
* Added strict RIFF declared-size validation while preserving fail-closed handling of truncated, oversized, or trailing-data WebP containers.
* This restores JPG/JPEG, JFIF and PNG-to-WebP uploads that share the WebP verification path.
* Clarified the interactive PNG choice text: convert to WebP vs keep PNG.
* No changes to MIME allowlists, privacy policy, sRGB normalization, ALT behavior, admin appearance, or PNG non-interactive fallback.

= 0.6.1 =
* Fix the interactive PNG decision in WordPress Plupload-based media uploaders, including the Media Library grid and Media > Add New, by using Plupload pre-initialization hooks instead of patching a non-existent prototype method.
* Preserve the existing safe fallback: upload paths without an interactive decision keep PNG as PNG.
* No changes to MIME validation, privacy cleanup, sRGB normalization, ALT prefill, image conversion, size guard, or admin appearance.

= 0.6.0 =
* WordPress.org preparation release with no intended image-processing or security-model behavior changes.
* English source strings for WordPress.org/GlotPress compatibility; bundled Hungarian, German and Slovak translations preserved.
* English WordPress.org readme and tag list reduced to five entries.
* Added translator comments for placeholder strings and output-point escaping for reusable status labels.
* Documented intentional bounded streaming parser filesystem exceptions for Plugin Check/PHPCS.
* Internal project documentation is distributed separately from the WordPress.org plugin ZIP.

= 0.5.0 =
* MiraQlum admin branding: logo, current version, author Márkus Péter and clickable miraqlum.com link.
* Complete bundled Hungarian, English, German and Slovak PO/MO translations with locale-family fallback.
* Domain-derived default filename suffix on new installations.
* Admin legal/liability notice without a mandatory checkbox plus multilingual DISCLAIMER.md.
* Settings and MiraQlum.com links in the plugin row.
* The 0.4.1 image-processing and security logic remained unchanged.

= 0.4.1 =
* WordPress gettext/i18n preparation and translatable admin/error messages.
* `/languages` domain path and translation template.
* JavaScript PNG prompts receive translated strings from PHP.
* Improved ALT heuristics for camera filenames such as DSC00001 and IMG1234.
* Screenshot-style filenames are skipped for automatic ALT prefill.
* Binary WebP/PNG/JPEG parser hardening with bounded payload reads, remaining-file checks and fail-closed behavior for malformed/truncated chunks.
* Versioned external release ZIP while keeping the internal plugin slug/folder unchanged.

= 0.4.0 =
* Optional ALT prefill from the final filename, enabled by default.
* Existing ALT text is never overwritten.
* File extension, configured suffix and WordPress uniqueness number after the suffix are excluded from ALT text.
* Generic camera and screenshot filenames are skipped.
* Media Library optimization report includes ALT-prefill status.

= 0.3.0 =
* Mandatory sRGB-normalization layer.
* Bundled known sRGB ICC profile.
* Profile-based sRGB conversion with Imagick + LCMS and safe ICC re-embedding.
* Fail-closed behavior for non-sRGB/unknown ICC input on GD-only environments.
* LCMS environment status in admin.
* Output report includes sRGB-normalization and standard sRGB ICC status.
* Binary ICC verification for WebP, PNG and JPEG output.
* Explicit Canon `.HIF` support as a HEIF still-image extension.

= 0.2.0 =
* Author URI and Plugin URI added.
* Processing restricted to new uploads; global Core image filters removed.
* Output metadata verification for EXIF/XMP/IPTC/text blocks.
* Verified privacy report in Media Library.
* ICC/sRGB color-profile status reporting.
* TIFF/TIF -> WebP support.
* PNG -> WebP size-increase guard.
* HEIC source companion cleanup restricted to attachments processed by this plugin.
* Same-format re-encoding filename handling fixed.
* WebP quality explanation clarified.

= 0.1.0 =
* Initial development release.
