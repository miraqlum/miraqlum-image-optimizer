# Releasing MiraQlum Image Optimizer

## One publication action

1. In a reviewed PR, bump the plugin header, VERSION, WordPress readme stable tag and newest changelog entry. Retain the previous version as the second entry. Update the README and test mixed uploads, fallback privacy messages and Plugin Check on the candidate. Keep private evidence outside Git.
2. Merge to main after both PHP jobs pass. The main workflow builds the ZIP, SHA-256 sidecar and file manifest, stages a read-only SVN rehearsal, and creates a **draft** targeting that commit. It never replaces existing assets. To retry draft creation, run **Test, package and draft** on main with the expected version.
3. Review the draft target, release notes, three attachments and checksum against CI. After owner approval, publish that stable GitHub Release as the latest release. Do not select prerelease. This is the only publication action. A tag push alone does not deploy.

## What runs

The published event checks the repository, latest release ID, stable vX.Y.Z tag, main ancestry and tagged files. It rebuilds and compares all three assets byte for byte. Only the SVN step receives SVN_PASSWORD from this repository's wordpress-org environment (tag pattern v*.*.*). The WordPress.org committer is miraqlum. Never rotate a shared account credential as part of a routine deployment.

The publisher checks the previous tag and trunk, then commits only trunk and tags/X.Y.Z under https://plugins.svn.wordpress.org/miraqlum-image-optimizer/ together. The root Directory artwork and historical tags stay untouched. It verifies both exports at the committed revision. The WordPress.org service handles updates. No custom updater runs in the plugin.

The verifier checks Directory metadata, the native update offer for the previous version and every extracted package file. If distribution is pending, the secret-free wordpress-org-propagation environment waits 375 minutes before another check, then retries every five minutes for up to an hour. This accommodates the [WordPress.org security review](https://make.wordpress.org/plugins/2026/09/09/automated-security-review-for-plugin-releases/). The wait timer is a GitHub environment setting. A missing timer starts retries early.

## Recovery

- Draft already exists or release assets differ? Inspect the target and files. Never publish a stale draft. An authorized maintainer can discard an unpublished draft and rerun preparation on the intended main commit. Never move a published tag.
- SVN error? Inspect the release run and both SVN paths before retrying. Re-run the failed job on the original release event. Identical existing tags and trunk are verified without another commit. Divergence, a newer version or unrecognized trunk changes stop the job.
- Distribution pending? Review committer email and [Advanced View](https://wordpress.org/plugins/miraqlum-image-optimizer/advanced/). If [Release Confirmation](https://developer.wordpress.org/plugins/wordpress-org/release-confirmation-emails/) is enabled, a committer must confirm using the emailed link. Resolve any review hold with WordPress.org. Re-run only the failed distribution job. Do not republish to bypass a hold.
- For a regression after publication issue a higher, reviewed patch version. On a test site reinstall the previous ZIP and verify that settings and uploads still work. Existing media is not reverted.

## Local checks

With PHP GD/EXIF, Python 3.9+, Git and Subversion installed, start from a clean checkout and empty dist directory.

```sh
php tests/regression.php
python3 -I tools/build.py
python3 -I tests/test_release.py
python3 -I tests/test_distribution.py
```

The SVN test creates a disposable file repository. For a live read-only rehearsal copy the three release assets into a separate directory and run `python3 -I tools/wordpress_org.py check vX.Y.Z /path/to/assets`. To inspect propagation run `python3 -I tools/verify_distribution.py vX.Y.Z dist/*.zip`. Exit 75 means pending, 1 means verification failed.
