"""Offline distribution checks. No SVN or network access required."""
import importlib.util
import io
import json
from pathlib import Path
import stat
import unittest
from unittest.mock import patch
from urllib.parse import parse_qs
import zipfile

spec = importlib.util.spec_from_file_location(
    "distribution", Path(__file__).resolve().parents[1] / "tools" / "verify_distribution.py"
)
dist = importlib.util.module_from_spec(spec)
spec.loader.exec_module(dist)
URL = f"https://downloads.wordpress.org/plugin/{dist.SLUG}.0.7.0.zip"


def package(payload=b"runtime", folders=False, extra=None):
    stream = io.BytesIO()
    with zipfile.ZipFile(stream, "w", zipfile.ZIP_DEFLATED if folders else zipfile.ZIP_STORED) as archive:
        if folders:
            archive.writestr(dist.SLUG + "/", b"")
        archive.writestr(dist.MAIN, b" * Version: 0.7.0\n" + payload)
        archive.writestr(dist.README, "Stable tag: 0.7.0\n== Changelog ==\n= 0.7.0 =\n= 0.6.5 =\n")
        if extra:
            archive.writestr(extra, b"unexpected")
    return stream.getvalue()


class VerifyDistribution(unittest.TestCase):
    def setUp(self):
        self.info = {"slug": dist.SLUG, "version": "0.7.0", "download_link": URL}
        self.offer = {"plugin": dist.MAIN, "slug": dist.SLUG, "new_version": "0.7.0", "package": URL}
        self.updates = {"plugins": {dist.MAIN: self.offer}}
        self.official = package(folders=True)

    def verify(self):
        def fake(url, data=None):
            if url == dist.INFO:
                return json.dumps(self.info).encode()
            if url == dist.UPDATES:
                query = json.loads(parse_qs(data.decode())["plugins"][0])
                self.assertEqual(list(query["plugins"]), [dist.MAIN])
                self.assertEqual(query["plugins"][dist.MAIN]["Version"], "0.6.5")
                return json.dumps(self.updates).encode()
            self.assertEqual(url, URL)
            return self.official
        with patch.object(dist, "fetch", fake), patch("builtins.print"):
            dist.verify("v0.7.0", package())

    def test_exact_files_despite_repackaging(self):
        self.verify()

    def test_pending_catalog_and_cooldown(self):
        self.info["version"] = "0.6.5"
        self.assertRaises(dist.Pending, self.verify)
        self.info["version"] = "0.7.0"
        self.offer["new_version"] = "0.6.5"
        self.assertRaises(dist.Pending, self.verify)
        self.updates = {"plugins": [], "no_update": {dist.MAIN: self.offer}}
        self.assertRaises(dist.Pending, self.verify)

    def test_unavailable_network_and_non_json(self):
        with patch.object(dist.urllib.request, "urlopen", side_effect=TimeoutError):
            self.assertRaises(dist.Pending, dist.fetch, dist.INFO)
        with patch.object(dist, "fetch", return_value=b"<html>check</html>"):
            self.assertRaises(dist.Pending, dist.api, dist.INFO)

    def test_wrong_offer(self):
        for key in ("slug", "plugin", "package", "new_version"):
            with self.subTest(key=key), patch.dict(self.offer, {key: "9.0.0"}):
                self.assertRaises(ValueError, self.verify)

    def test_wrong_catalog(self):
        for key in ("slug", "download_link", "version"):
            with self.subTest(key=key), patch.dict(self.info, {key: "9.0.0"}):
                self.assertRaises(ValueError, self.verify)

    def test_wrong_content_or_extra_file(self):
        self.official = package(b"modified")
        self.assertRaises(ValueError, self.verify)
        self.official = package(extra=dist.SLUG + "/debug.log")
        self.assertRaises(ValueError, self.verify)

    def test_unsafe_members(self):
        link = zipfile.ZipInfo(dist.SLUG + "/link")
        link.external_attr = (stat.S_IFLNK | 0o777) << 16
        for member in (link, dist.SLUG + "/../escape", "/absolute"):
            self.assertRaises(ValueError, dist.contents, package(extra=member))

    def test_candidate_metadata(self):
        self.assertRaises(ValueError, dist.verify, "v0.7.1", package())
        self.assertRaises(ValueError, dist.verify, "v0.7.0-beta", package())


if __name__ == "__main__":
    unittest.main()
