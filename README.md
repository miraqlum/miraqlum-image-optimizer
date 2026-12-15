# MiraQlum Image Optimizer 0.7.0

A WordPress plugin for preparing new images during upload. Processing runs on the WordPress server. Existing Media Library items stay untouched. WordPress.org provides updates and language packs.

## Using the plugin

Install the plugin ZIP through **Plugins → Add New → Upload Plugin**, activate it, and open **Settings** from the plugin row. Choose the maximum dimension, WebP quality, conversion preferences, filename suffix and optional ALT prefill. Upload a mixed batch in the Media Library and inspect the report on each attachment.

Choose **Keep PNG** to retain the format or request WebP conversion. A saved `ask` preference now behaves as `keep` without a prompt. Explicit keep and WebP preferences remain in effect. Conversion is a preference. Across all formats a generated file must pass verification and be smaller than its source to replace it.

**Before uploading sensitive images**, remove any private information that must never reach the server. An original file can become available at a public URL even if its parent post is a draft. If optimization is skipped, the original may retain EXIF, GPS, XMP, IPTC and other metadata. The plugin cannot guarantee metadata removal or sRGB normalization in that case.

## What happens during upload

- The upload and sideload prefilters check supported image inputs. An allowed image with the wrong image extension can be renamed to match its actual format. WordPress still enforces upload permissions and file type restrictions. Invalid images and inputs beyond safety limits can be rejected.
- The optimizer prepares a separate output and checks the result before replacement. Image editor support varies by server. Profile conversion depends on Imagick with LCMS. A failed conversion or verification can leave a validated, permitted source in place for WordPress to process.
- WordPress can apply its own scaling, filename disambiguation, format changes and thumbnail generation. Inspect the resulting attachment to find the final filename, URL and MIME type. An upload can succeed with no optimization.
- Existing ALT text is preserved. Optional prefill uses the final filename and skips generic camera and screenshot names. Review suggested text for accessibility.

See [the WordPress readme](readme.txt) for supported formats, limitations and the changelog.

## Reading a result

Use the native attachment ID and read back its URL and MIME type to confirm the upload. A missing attachment or a WordPress error requires investigation. An optimization warning alone does not require another upload.

When available, WordPress stores the plugin report as protected attachment metadata under `_mqio_process_report`. The attachment editor displays a summary. WordPress media scripts can read `mqioReport` on attachment data prepared by `wp_prepare_attachment_for_js`. These details may be absent from REST responses and third-party clients. No custom REST field is required.

| Optimization status | Interpretation |
| --- | --- |
| `optimized` | The plugin accepted a verified output. |
| `skipped` | Processing was skipped or could not be completed. Review the reason and privacy warning. |
| `not_needed` | No replacement was needed, for example when it would not save space. |

Check `filename_corrected` independently of optimization. Read `privacy_status` before making any claim about metadata removal. Treat missing report fields, including those on older uploads, as unknown.

## Development

Requires WordPress 6.7+ and PHP 7.4+. The plugin slug and text domain are `miraqlum-image-optimizer`. For a local check, use PHP with GD and EXIF, plus Python 3.9+.

```sh
php -l miraqlum-image-optimizer.php
php tests/regression.php
python3 tools/build.py --version 0.7.0
```

See [the release procedure](RELEASE.md) for dry runs, package verification, publication controls and recovery. Install the plugin ZIP from `dist/`. Keep its checksum and manifest outside the plugin directory.

Created and maintained by Péter Márkus / MiraQlum. [GPL-2.0-or-later](LICENSE).
