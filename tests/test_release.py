"""Exercise real commits only against a disposable local SVN repository."""
import importlib.util
from pathlib import Path
import shutil
import subprocess
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location("publisher", ROOT / "tools/wordpress_org.py")
p = importlib.util.module_from_spec(spec)
spec.loader.exec_module(p)


class ReleaseTest(unittest.TestCase):
    def test_ref(self):
        for tag in ("v01.0.0", "latest", "v1.0.0-rc", "v1.0.0/../x", "1.0.0"):
            with self.assertRaises(ValueError):
                p.version(tag)

    def test_publish(self):
        with tempfile.TemporaryDirectory() as d:
            base = Path(d)
            repo = base / "svn"
            subprocess.run(["svnadmin", "create", repo], check=True)
            url = repo.as_uri()
            seed = base / "seed"
            trunk = seed / "trunk"
            trunk.mkdir(parents=True)
            (trunk / "readme.txt").write_bytes(b"Stable tag: 0.0.1\n")
            (trunk / "obsolete").write_bytes(b"old")
            shutil.copytree(trunk, seed / "tags/0.0.1")
            (seed / "assets").mkdir()
            (seed / "assets/icon.png").write_bytes(b"unchanged")
            p.svn("import", seed, url, "-m", "Seed")
            assets = base / "assets"
            assets.mkdir()
            zipfile, = (ROOT / "dist").glob("*.zip")
            tag = "v" + zipfile.name[len(p.SLUG) + 1:-4]
            for ext in ("", ".sha256", ".files.txt"):
                shutil.copyfile(str(zipfile) + ext, assets / (zipfile.name + ext))
            src = base / "verified"
            p.verify(tag, assets, src)
            for path in assets.iterdir():
                original = path.read_bytes()
                path.write_bytes(original + b"bad")
                with self.assertRaises(ValueError):
                    p.verify(tag, assets, base / "invalid")
                path.write_bytes(original)
            revision = lambda: int(p.svn("info", "--show-item", "revision", url))
            p.transaction(tag, src, url, dry=True)
            self.assertEqual(revision(), 1)
            p.transaction(tag, src, url)
            self.assertEqual(revision(), 2)
            p.transaction(tag, src, url)
            self.assertEqual(revision(), 2)
            self.assertEqual(p.svn("cat", url + "/assets/icon.png"), b"unchanged")
            self.assertEqual(p.svn("cat", url + "/tags/0.0.1/obsolete"), b"old")
            with self.assertRaises(ValueError):
                p.transaction("v0.0.1", src, url)
            (src / "readme.txt").write_bytes(b"changed")
            with self.assertRaises(ValueError):
                p.transaction(tag, src, url)
            self.assertEqual(revision(), 2)


if __name__ == "__main__":
    unittest.main()
