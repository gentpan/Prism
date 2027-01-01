"""Create the installable GitHub Release asset from the built theme."""
from pathlib import Path
from zipfile import ZipFile, ZIP_DEFLATED
import hashlib
import json
import re

root = Path(__file__).resolve().parent.parent
style = (root / "style.css").read_text()
version = re.search(r"^Version: (\d+\.\d+\.\d+)$", style, re.M)[1]
for name in ("package.json", "package-lock.json"):
    if json.loads((root / name).read_text())["version"] != version:
        raise SystemExit(f"version mismatch in {name}")
target = root / "dist/prism.zip"
target.parent.mkdir(exist_ok=True)
files = [root / name for name in ("style.css", "README.md", "LICENSE", "screenshot.jpg")]
files.extend(root.glob("*.php"))
for folder in ("assets", "docs", "inc", "page-templates", "template-parts"):
    files.extend(p for p in (root / folder).rglob("*") if p.is_file() and
                 not any(part.startswith(".") for part in p.relative_to(root).parts))
with ZipFile(target, "w", ZIP_DEFLATED) as archive:
    for file in sorted(files):
        if file.is_symlink() or not file.resolve().is_relative_to(root):
            raise SystemExit(f"invalid path {file}")
        archive.write(file, "prism/" + file.relative_to(root).as_posix())
with ZipFile(target) as archive:
    if archive.testzip() or archive.read("prism/style.css").decode() != style:
        raise SystemExit("invalid archive")
    for name in ("index.php", "functions.php", "inc/inc-updates.php", "assets/js/prism.js", "assets/css/glass.css"):
        archive.getinfo("prism/" + name)
print(f"Prism v{version}  {target}  SHA-256 {hashlib.sha256(target.read_bytes()).hexdigest()}")
