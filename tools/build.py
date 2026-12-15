"""Build the WordPress runtime and an external audit trail, without deploying."""
import argparse
import hashlib
import io
from pathlib import Path
import re
import zipfile

ROOT = Path(__file__).resolve().parents[1]
SLUG = "miraqlum-image-optimizer"
MAIN = SLUG + ".php"
FILES = (MAIN, "readme.txt", "assets/admin.css", "assets/miraqlum-logo.png", "assets/srgb.icc")


def check(condition, message):
    if not condition:
        raise SystemExit(message)


def build(expected):
    source = (ROOT / MAIN).read_text(encoding="utf-8")
    readme = (ROOT / "readme.txt").read_text(encoding="utf-8")
    versions = re.findall(r"^ \* Version:\s*(\S+)", source, re.M)
    check(len(versions) == 1, "Missing or duplicate version header")
    version = versions[0]
    check(re.fullmatch(r"\d+\.\d+\.\d+", version), "Expected numeric x.y.z")
    check(expected is None or expected == version, "Requested release differs from plugin version")
    check(re.findall(r"^\s*const VERSION\s*=\s*'([^']+)';", source, re.M) == versions,
          "Runtime version mismatch")
    check(re.findall(r"^Stable tag:\s*(\S+)", readme, re.M) == versions, "Stable tag mismatch")
    check(f"= {version} =" in readme.split("== Changelog ==")[-1], "Missing changelog entry")
    check(f" * Text Domain: {SLUG}\n" in source, "Wrong slug")

    files = list(FILES)
    if "assets/admin.js" in source:
        files.append("assets/admin.js")
    contents = {}
    for entry in sorted(files):
        path = ROOT / entry
        check(path.resolve(strict=True) == path and path.is_file(), f"Unsafe path {entry}")
        contents[f"{SLUG}/{entry}"] = path.read_bytes()

    # Fixed timestamps, permissions, order and stored bytes also work across zlib versions.
    buf = io.BytesIO()
    with zipfile.ZipFile(buf, "w", compression=zipfile.ZIP_STORED) as archive:
        for name, data in contents.items():
            info = zipfile.ZipInfo(name, (1980, 1, 1, 0, 0, 0))
            info.create_system = 3
            info.external_attr = 0o100644 << 16
            archive.writestr(info, data)
    with zipfile.ZipFile(buf) as archive:
        check(archive.namelist() == list(contents), "Unexpected ZIP entries")
        for name, data in contents.items():
            check(archive.read(name) == data, f"ZIP verification failed for {name}")

    out = ROOT / "dist"
    out.mkdir(exist_ok=True)
    check(out.resolve() == out, "Unsafe dist directory")
    filename = f"{SLUG}.{version}.zip"
    payload = buf.getvalue()
    digest = hashlib.sha256(payload).hexdigest()
    outputs = {
        filename: payload,
        filename + ".sha256": f"{digest}  {filename}\n".encode(),
        filename + ".files.txt": "".join(
            f"{hashlib.sha256(data).hexdigest()}  {name}\n" for name, data in contents.items()
        ).encode(),
    }
    for name, data in outputs.items():
        path = out / name
        check(not path.is_symlink(), f"Unsafe output {name}")
        path.write_bytes(data)
        check(path.read_bytes() == data, f"Write failed for {name}")
    print(f"{digest}  {filename}")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--version", help="Require a specific x.y.z release")
    build(parser.parse_args().version)
