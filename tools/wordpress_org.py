"""Verify the GitHub release, then mirror only this plugin in one SVN transaction."""
import hashlib
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile
import zipfile

SLUG = "miraqlum-image-optimizer"
URL = "https://plugins.svn.wordpress.org/" + SLUG
VERSION = r"(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)"
ROOT = Path(__file__).resolve().parents[1]


def require(ok, message):
    if not ok:
        raise ValueError(message)


def version(tag):
    require(re.fullmatch("v" + VERSION, tag), "Expected vMAJOR.MINOR.PATCH")
    return tag[1:]


def hashes(folder):
    result = {}
    for path in folder.rglob("*"):
        if ".svn" in path.relative_to(folder).parts:
            continue
        require(not path.is_symlink(), "Unexpected symlink")
        if path.is_file():
            result[path.relative_to(folder).as_posix()] = hashlib.sha256(path.read_bytes()).hexdigest()
    return result


def verify(tag, release, output):
    v = version(tag)
    name = f"{SLUG}.{v}.zip"
    with tempfile.TemporaryDirectory() as d:
        # Rebuild from the checked-out, reviewed tag, without trusting release metadata.
        subprocess.run([sys.executable, "-I", ROOT / "tools/build.py", "--version", v],
                       check=True, cwd=ROOT)
        for suffix in ("", ".sha256", ".files.txt"):
            asset = release / (name + suffix)
            reference = ROOT / "dist" / asset.name
            require(asset.is_file() and not asset.is_symlink() and asset.read_bytes() == reference.read_bytes(),
                    "Release differs from deterministic build: " + asset.name)
        with zipfile.ZipFile(ROOT / "dist" / name) as archive:
            for entry in archive.namelist():
                parts = entry.split("/")
                require(parts[0] == SLUG and len(parts) > 1 and
                        all(re.fullmatch(r"[a-zA-Z0-9_-][a-zA-Z0-9_.-]*", p) for p in parts),
                        "Unsafe ZIP path")
                path = Path(d).joinpath(*parts[1:])
                path.parent.mkdir(parents=True, exist_ok=True)
                data = archive.read(entry)
                blob = subprocess.check_output(["git", "show", "HEAD:" + "/".join(parts[1:])], cwd=ROOT)
                require(blob == data, "Source mismatch: " + entry)
                path.write_bytes(data)
        shutil.copytree(d, output)


def svn(*args, password=None):
    cmd = ["svn", *map(str, args), "--non-interactive", "--no-auth-cache"]
    if password is not None:
        cmd.extend(["--username", "miraqlum", "--password-from-stdin"])
    return subprocess.check_output(cmd, input=(password + "\n").encode() if password else None,
                                   env={**os.environ, "LC_ALL": "C"})


def export(url, revision, dest):
    svn("export", "--ignore-externals", "-q", f"{url}@{revision}", dest)
    return hashes(dest)


def transaction(tag, source, url, *, dry=False, password=None):
    v = version(tag)
    require(url == URL or url.startswith("file:///"), "Unknown repository")
    require(dry or password or url.startswith("file:///"), "Missing SVN_PASSWORD")
    expected = hashes(source)
    require({"readme.txt", SLUG + ".php"} <= expected.keys(), "Incomplete package")
    with tempfile.TemporaryDirectory() as d:
        work = Path(d)
        wc = work / "wc"
        rev = svn("info", "--show-item", "revision", url).decode().strip()
        svn("checkout", "--ignore-externals", "--depth", "immediates", "-q", f"{url}@{rev}", wc)
        trunk, tags = wc / "trunk", wc / "tags"
        for path, depth in [(trunk, "infinity"), (tags, "immediates")]:
            svn("update", "--ignore-externals", "--set-depth", depth, "-r", rev, path)
        target = tags / v
        current = hashes(trunk)
        header = re.search(r"(?mi)^Stable tag:[ \t]*([0-9.]+)[ \t]*$",
                           (trunk / "readme.txt").read_text(encoding="utf-8"))
        require(header and re.fullmatch(VERSION, header[1]), "Unknown stable tag")
        previous = header[1]
        numeric = lambda x: tuple(map(int, x.split(".")))
        require(all(numeric(p.name) <= numeric(v) for p in tags.iterdir()
                    if re.fullmatch(r"[0-9]+(?:\.[0-9]+)*", p.name)), "Newer tag exists")
        if target.exists():
            require(current == expected and previous == v, "Existing tag or trunk drift")
            print("Already published, checking exact exports")
        else:
            require(numeric(previous) < numeric(v), "Refuse downgrade or repair of missing tag")
            require(current == export(f"{url}/tags/{previous}", rev, work / "previous"),
                    "Unreleased changes in trunk; inspect before replacing")
            for name in sorted(current.keys() - expected.keys()):
                svn("delete", trunk / name)
            for name in expected:
                dest = trunk / name
                dest.parent.mkdir(parents=True, exist_ok=True)
                shutil.copyfile(source / name, dest)
            svn("add", "--force", "--no-ignore", "--no-auto-props", trunk)
            svn("copy", trunk, target)
            require(hashes(trunk) == hashes(target) == expected, "Staging differs from build")
            print(svn("status", "-q", wc).decode(errors="replace"))
            if dry:
                print(f"Dry run from r{rev}: {previous} -> {v}. No commit.")
                return
            result = svn("commit", trunk, target, "-m",
                         f"Publish MiraQlum Image Optimizer {v} from verified GitHub release {tag}.",
                         password=password)
            match = re.search(rb"Committed revision (\d+)\.", result)
            require(match, "Unknown commit result; inspect SVN before retry")
            rev = match[1].decode()
        for branch in ("trunk", "tags/" + v):
            require(export(f"{url}/{branch}", rev, work / branch.replace("/", "-")) == expected,
                    f"Export mismatch at {branch} r{rev}")
        print(f"Verified r{rev} trunk and tags/{v} ({len(expected)} files)")


if __name__ == "__main__":
    secret = os.environ.pop("SVN_PASSWORD", None)
    action, ref, assets = sys.argv[1:]
    require(action in ("check", "publish"), "Unknown action")
    if action == "publish":
        require(os.environ.get("GITHUB_REPOSITORY") == "miraqlum/" + SLUG and
                os.environ.get("GITHUB_EVENT_NAME") == "release" and
                os.environ.get("GITHUB_REF") == "refs/tags/" + ref and secret,
                "Only a published release from this repository may deploy")
    with tempfile.TemporaryDirectory() as tmp:
        plugin = Path(tmp) / "plugin"
        verify(ref, Path(assets), plugin)
        transaction(ref, plugin, URL, dry=action == "check", password=secret)
