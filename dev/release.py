#!/usr/bin/env python3
"""
Builds the release zips in dist/:

  formline-pro-<version>.zip           The full plugin (free + Pro). Upload it to Freemius
                                        ("Deploy a paid version"); Freemius generates the free
                                        wordpress.org version from it.
  formline-free-preview-<version>.zip  A local stand-in for that free version: every path that
                                        contains "__premium_only" removed and the SDK flagged as
                                        not premium. Use it for Plugin Check; don't ship it.

Only the paths in package.json "files" are packed (no README.md, package.json, docs, tests, dev).

  npm run release            # builds the JS/CSS first
  npm run release -- --skip-build
"""

import json
import re
import shutil
import subprocess
import sys
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
DIST = ROOT / "dist"
SLUG = "formline"


def version():
    header = (ROOT / "formline.php").read_text(encoding="utf-8")
    match = re.search(r"^\s*\*\s*Version:\s*(\S+)", header, re.M)
    if not match:
        sys.exit("No Version: header in formline.php")
    return match.group(1)


def copy_files(target):
    files = json.loads((ROOT / "package.json").read_text(encoding="utf-8"))["files"]
    for entry in files:
        source = ROOT / entry
        if not source.exists():
            sys.exit(f"Missing {entry} (listed in package.json files)")
        destination = target / entry
        destination.parent.mkdir(parents=True, exist_ok=True)
        if source.is_dir():
            shutil.copytree(source, destination, ignore=shutil.ignore_patterns(".DS_Store"))
        else:
            shutil.copy2(source, destination)


def strip_premium(target):
    for path in sorted(target.rglob("*"), key=lambda p: len(p.parts), reverse=True):
        if "__premium_only" in path.name and path.exists():
            shutil.rmtree(path) if path.is_dir() else path.unlink()
    bootstrap = target / "includes" / "freemius.php"
    code = bootstrap.read_text(encoding="utf-8")
    code, count = re.subn(r"('is_premium'\s*=>\s*)true", r"\1false", code)
    if count != 1:
        sys.exit("Couldn't flag the free build as not premium in includes/freemius.php")
    bootstrap.write_text(code, encoding="utf-8")
    leftovers = [str(p.relative_to(target)) for p in target.rglob("*") if "__premium_only" in str(p)]
    if leftovers:
        sys.exit(f"Premium paths left in the free build: {leftovers[:5]}")


def make_zip(folder, zip_path):
    with zipfile.ZipFile(zip_path, "w", zipfile.ZIP_DEFLATED) as archive:
        for path in sorted(folder.rglob("*")):
            if path.is_file():
                archive.write(path, Path(SLUG) / path.relative_to(folder))
    return zip_path.stat().st_size


def main():
    if "--skip-build" not in sys.argv:
        subprocess.run(["npm", "run", "build"], cwd=ROOT, check=True)

    ver = version()
    shutil.rmtree(DIST, ignore_errors=True)
    pro = DIST / "pro" / SLUG
    free = DIST / "free" / SLUG
    copy_files(pro)
    shutil.copytree(pro, free)
    strip_premium(free)

    for name, folder in (("pro", pro), ("free-preview", free)):
        zip_path = DIST / f"{SLUG}-{name}-{ver}.zip"
        size = make_zip(folder, zip_path)
        print(f"{zip_path.relative_to(ROOT)}  {size / 1024:.0f} KB")


if __name__ == "__main__":
    main()
