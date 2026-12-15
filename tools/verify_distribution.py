"""Verify one public WordPress.org rollout. Exit 75 means retry later."""
import argparse
import hashlib
from http.client import HTTPException
import io
import json
from pathlib import Path
import re
import stat
import sys
import urllib.parse
import urllib.request
import zipfile

SLUG = "miraqlum-image-optimizer"
MAIN = f"{SLUG}/{SLUG}.php"
README = f"{SLUG}/readme.txt"
INFO = f"https://api.wordpress.org/plugins/info/1.2/?action=plugin_information&request%5Bslug%5D={SLUG}"
UPDATES = "https://api.wordpress.org/plugins/update-check/1.1/"
LIMIT = 8 * 1024 * 1024


class Pending(Exception):
    """WordPress.org has not yet provided conclusive evidence."""


def require(condition, message):
    if not condition:
        raise ValueError(message)


def fetch(url, data=None):
    request = urllib.request.Request(url, data, {"User-Agent": "WordPress/7.2; https://example.invalid/"})
    try:
        with urllib.request.urlopen(request, timeout=25) as response:
            if response.status != 200 or response.headers.get_content_type() == "text/html":
                raise Pending("No usable response from " + url)
            require(response.geturl() == url, "Unexpected redirect for " + url)
            payload = response.read(LIMIT + 1)
    except (OSError, HTTPException) as exc:
        raise Pending(f"{url} unavailable ({type(exc).__name__})") from exc
    require(len(payload) <= LIMIT, "Response exceeds verification limit")
    if not payload or payload.lstrip().startswith(b"<"):
        raise Pending("Empty or HTML response from " + url)
    return payload


def api(url, data=None):
    try:
        result = json.loads(fetch(url, data))
    except (UnicodeError, json.JSONDecodeError) as exc:
        raise Pending("Invalid API response from " + url) from exc
    if not isinstance(result, dict) or result.get("error"):
        raise Pending("No usable API result from " + url)
    return result


def contents(payload):
    files = {}
    total = 0
    with zipfile.ZipFile(io.BytesIO(payload)) as archive:
        for entry in archive.infolist():
            name = entry.filename
            kind = stat.S_IFMT(entry.external_attr >> 16)
            require(name == entry.orig_filename and name.startswith(SLUG + "/")
                    and "\\" not in name and not set(name.rstrip("/").split("/")) & {"", ".", ".."},
                    "Unexpected ZIP path")
            if entry.is_dir():
                require(kind in (0, stat.S_IFDIR) and entry.file_size == 0, "Invalid ZIP directory")
                continue
            total += entry.file_size
            require(total <= LIMIT and name not in files and kind in (0, stat.S_IFREG),
                    "Oversized, repeated or non-regular ZIP entry")
            files[name] = archive.read(entry)
    require(MAIN in files and README in files, "Missing runtime files")
    return files


def version_key(version):
    require(isinstance(version, str) and re.fullmatch(r"[0-9]+\.[0-9]+\.[0-9]+", version),
            "Expected x.y.z version")
    return tuple(map(int, version.split(".")))


def previous_version(files, version):
    readme = files[README].decode()
    changelog = readme.partition("== Changelog ==")[2]
    versions = re.findall(r"^= ([0-9]+\.[0-9]+\.[0-9]+) =\r?$", changelog, re.M)
    require(len(versions) >= 2 and versions[0] == version
            and version_key(versions[1]) < version_key(version), "Check the two newest changelog entries")
    require(re.findall(r"^Stable tag: (\S+)\r?$", readme, re.M) == [version]
            and re.findall(r"^ \* Version: (\S+)\r?$", files[MAIN].decode(), re.M) == [version],
            "Candidate version mismatch")
    return versions[1]


def check_version(actual, expected, endpoint):
    if not actual or version_key(actual) < version_key(expected):
        raise Pending(f"{endpoint} has not offered {expected} yet")
    require(actual == expected, f"{endpoint} already reports another release")


def verify(tag, candidate):
    require(tag.startswith("v"), "Expected vX.Y.Z tag")
    version = tag[1:]
    version_key(version)
    expected = contents(candidate)
    previous = previous_version(expected, version)
    url = f"https://downloads.wordpress.org/plugin/{SLUG}.{version}.zip"
    info = api(INFO)
    check_version(info.get("version"), version, "Plugin directory")
    require(info.get("slug") == SLUG and info.get("download_link") == url,
            "Directory slug or package URL mismatch")
    print(f"Directory lists {SLUG} {version}")

    # Ask the same endpoint as wp_update_plugins(), using only a synthetic installation.
    plugin = {"Name": "MiraQlum Image Optimizer", "TextDomain": SLUG, "Version": previous}
    data = urllib.parse.urlencode({
        "plugins": json.dumps({"plugins": {MAIN: plugin}, "active": [MAIN]}),
        "locale": '["en_US"]', "translations": "[]", "all": "true",
    }).encode()
    offers = api(UPDATES, data).get("plugins")
    if not isinstance(offers, dict) or not isinstance(offers.get(MAIN), dict):
        raise Pending("No native update offer yet. Check release confirmation and cooldown.")
    offer = offers[MAIN]
    check_version(offer.get("new_version"), version, "Update API")
    require(offer.get("slug") == SLUG and offer.get("plugin") == MAIN and offer.get("package") == url,
            "Native update identity or package URL mismatch")
    print(f"Native update offered from {previous} to {version}")

    actual = contents(fetch(url))
    require(expected.keys() == actual.keys(), "Official package file list differs")
    for path in sorted(expected):
        require(hashlib.sha256(expected[path]).digest() == hashlib.sha256(actual[path]).digest(),
                f"Official package content differs at {path}")
    print(f"VERIFIED {url} matches all {len(expected)} release files")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("tag")
    parser.add_argument("zip", type=Path)
    args = parser.parse_args()
    try:
        verify(args.tag, args.zip.read_bytes())
    except Pending as exc:
        print(f"PENDING: {exc}", file=sys.stderr)
        return 75
    except (OSError, ValueError, zipfile.BadZipFile, RuntimeError) as exc:
        print(f"FAILED: {exc}", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
