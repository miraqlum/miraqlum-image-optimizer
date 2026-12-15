# Release procedure

The WordPress.org directory is the update channel. GitHub only builds a candidate.
The workflow reads repository contents and has no SVN or GitHub release step.
There is no need to supply credentials for a dry run.

## Build and inspect

1. Check out the reviewed commit of `miraqlum/miraqlum-image-optimizer` in a clean tree with LF line endings. Record its full SHA. Verify the PHP plugin header, runtime constant, WordPress readme stable tag and changelog use the intended version.
2. Run `php -l miraqlum-image-optimizer.php` and `php tests/regression.php` with GD and EXIF enabled. Test a clean WordPress install with Plugin Check, then upload a mixed batch via the Media Library and REST. Confirm MIME, extension, attachment readback, privacy warning on fallback and a rejected invalid image. Confirm new uploads work without prompts. Keep private test evidence outside Git.
3. Run `python3 tools/build.py --version 0.7.0` with Python 3.9+ (substitute the approved version for later releases). The script uses a runtime allowlist, fixed ZIP timestamps, file modes and ordering. The package excludes development files, checksums and test data. Review `dist/*.zip.files.txt` against the commit. In `dist`, use `sha256sum -c *.zip.sha256` or compare PowerShell `Get-FileHash *.zip` with the sidecar. Unpack a fresh copy, install it in a test site, and repeat the upload smoke test.
4. Review the matching Actions run. Pull requests and pushes to main or codex branches run the same dry run. Once the workflow is on the default branch, it can also be started manually on the selected ref with the expected version. Verify the run SHA, both PHP jobs and the inner plugin ZIP digest against the local build. The outer GitHub artifact is a transport archive.

## Separate publication decision

Stop here until the owner approves the exact version, commit and build digest. Never reuse another project's credentials. For a future deployment, verify the release account has commit access specifically to `https://plugins.svn.wordpress.org/miraqlum-image-optimizer/`. If automation is enabled in a separate reviewed change, restrict credentials to a protected environment in this repository (`MQIO_SVN_USERNAME` and `MQIO_SVN_PASSWORD`). Do not print their values.

After approval, check the current stable tag and confirm the intended SVN tag is unused. In a fresh checkout of that slug only, compare the verified ZIP contents with trunk. Stage only the runtime tree under trunk and an identical new tags/<version> copy. Keep the plugin's runtime assets inside those trees. Leave top-level directory artwork unchanged unless separately approved. Inspect the complete SVN diff, including deletions, and commit both paths together. Complete WordPress.org release confirmation if required. Verify the new directory version, downloaded files and a native upgrade on a test site. Record SVN revision and hashes. The directory may regenerate ZIP metadata, so compare extracted file hashes as well.

## Recovery

Before a test update, retain the previous plugin ZIP, activation state and plugin settings. On regression, replace only this plugin with that ZIP and restore its settings and prior activation state. Verify upload and attachment readback. Remove only identified test uploads. A rollback does not undo media changes or remove metadata from earlier uploads. For a published regression, prepare a reviewed higher patch version from the last known good source and seek separate approval. Never rewrite a published tag.
