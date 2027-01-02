"""Build the small, self-contained WordPress release from the development tree."""
from pathlib import Path
from concurrent.futures import ThreadPoolExecutor
from tempfile import TemporaryDirectory
from zipfile import ZipFile, ZipInfo, ZIP_DEFLATED
import hashlib
import json
import re
import shutil
import subprocess
import zlib

root = Path(__file__).resolve().parent.parent
version = re.search(r"^Version: (\d+\.\d+\.\d+)$", (root / "style.css").read_text(), re.M)[1]
for name in ("package.json", "package-lock.json"):
    if json.loads((root / name).read_text())["version"] != version:
        raise SystemExit(f"version mismatch in {name}")
target = root / "dist/prism.zip"
target.parent.mkdir(exist_ok=True)


def art_pack(path):
    """Uncompressed byte offsets allow PHP to fetch just the requested SVGs."""
    icons = root / "assets/icons"
    entries = {name: (icons / f"{name}.json").read_bytes() for name in ("catalog", "groups")}
    for code in json.loads(entries["catalog"]):
        for style in ("line", "solid", "glass"):
            folder = icons if style == "glass" else icons / style
            entries[f"{style}/{code}"] = (folder / f"{code}.svg").read_bytes()
    for file in sorted((root / "assets/images/banners").glob("*.svg")):
        entries[f"banner/{file.stem}"] = file.read_bytes()
    entries["icons"] = (root / "assets/fonts/icons.json").read_bytes()
    families = root / "node_modules/@fortawesome/fontawesome-free/metadata/icon-families.json"
    for meta in json.loads(families.read_text()).values():
        for family in meta["familyStylesByLicense"]["free"]:
            if family["family"] != "classic":
                continue
            style = family["style"]
            svg = meta["svgs"]["classic"][style]
            box = " ".join(map(str, svg["viewBox"]))
            entries[f"fa/{style}/{meta['unicode']}"] = (
                f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="{box}" width="1em" height="1em" '
                f'aria-hidden="true" fill="currentColor"><path d="{svg["path"]}"/></svg>'
            ).encode()
    for code, *styles in json.loads(entries["icons"]).values():
        for style in styles:
            if f"fa/{style}/{code}" not in entries:
                raise ValueError(f"missing glyph {style}/{code}")
    index, offset = {}, 0
    for key, data in entries.items():
        index[key] = [offset, len(data)]
        offset += len(data)
    with path.open("wb") as out:
        out.write(json.dumps(index, separators=(",", ":")).encode() + b"\n")
        out.writelines(entries.values())


def source(file):
    text = (root / file).read_text()
    return text.replace("get_template_part(", "prism_part(").replace("get_search_form()", "prism_search_form()")


def php_bundle(out):
    # Only explicitly registered views are callable. Static closures isolate local variables.
    modules = sorted((root / "inc").glob("*.php"))
    functions = source("functions.php").replace("PRISM_PACKED = false", "PRISM_PACKED = true")
    for file in modules:
        include = f"require_once get_theme_file_path( 'inc/{file.name}' );"
        if include not in functions:
            raise ValueError(f"unregistered module {file}")
        code = source(file).removeprefix("<?php").strip()
        if file.name == "admin.php":
            code = "{\n" + code + "\n}"
        functions = functions.replace(include, code)
    if "require_once get_theme_file_path" in functions:
        raise ValueError("unresolved module")
    functions += "\n" + (root / "scripts/runtime.php").read_text().removeprefix("<?php")
    pages = sorted((root / "page-templates").glob("*.php"))
    functions += "\nconst PRISM_PAGE_TEMPLATES = [\n"
    for page in pages:
        label = re.search(r"Template Name: (.+?) \*/", source(page))[1]
        functions += f"    'page-templates/{page.name}' => '{label}',\n"
    functions += "];\n\nfunction prism_render( $view, $args = [] ) {\n    switch ( $view ) {\n"
    views = [root / (name + ".php") for name in ("index", "home", "page", "single", "404", "searchform")]
    for file in views + pages + sorted((root / "template-parts").glob("*.php")):
        key = file.relative_to(root).with_suffix("").as_posix()
        body = re.sub(r"/\* Template Name: .*? \*/", "", source(file))
        if body.rfind("<?php") > body.rfind("?>"):
            body += "\n?>"
        functions += f"    case '{key}':\n        ( static function ( $args ) {{ ?>{body}<?php\n        }} )( $args );\n        return true;\n"
    functions += "    }\n    return false;\n}\n"
    (out / "functions.php").write_text(functions)
    (out / "index.php").write_text(source("scripts/dispatch.php"))
    for name in ("header.php", "footer.php", "comments.php"):
        (out / name).write_text(source(name))


code_fonts = [f"assets/fonts/OpenMono-{style}.woff2" for style in ("Regular", "Medium", "SemiBold", "Italic")]

flag_dir = root / "assets/flags"
flag_names = sorted(p.name for p in (flag_dir / "1x1").glob("*.svg"))
if len(flag_names) != 271 or flag_names != sorted(p.name for p in (flag_dir / "4x3").glob("*.svg")):
    raise ValueError("incomplete flag sets")
# prism_flag_url accepts only two-letter codes. Keep both shapes for every valid code.
flags = [f"assets/flags/{ratio}/{name}" for ratio in ("1x1", "4x3") for name in flag_names
         if re.fullmatch(r"[a-z]{2}\.svg", name)]
render_flags = shutil.which("rsvg-convert") and shutil.which("cwebp")


def package_flag(name):
    svg = (root / name).read_bytes()
    # Compare against the zipped vector, not the much larger uncompressed XML.
    size = len(zlib.compress(svg, 9)) - 6
    if render_flags and size >= 800:
        # Comment flags are 16x16, footer flags are 19x14. Allow for 4x displays.
        width = "64" if "/1x1/" in name else "80"
        png = subprocess.check_output(["rsvg-convert", "-w", width, str(root / name)])
        webp = subprocess.check_output(
            ["cwebp", "-quiet", "-lossless", "-m", "5", "-o", "-", "--", "-"], input=png)
        if webp[8:16] != b"WEBPVP8L":
            raise ValueError(f"invalid lossless WebP: {name}")
        if len(webp) < size * 0.85:
            return name.removesuffix(".svg") + ".webp", webp
    return name, svg


def verify(archive, packaged_flags):
    """Catch missing runtime resources and accidental inclusion of the source tree."""
    paths = set(archive.namelist())
    if archive.testzip() or len(paths) != len(archive.namelist()) or len(paths) != 18 + len(code_fonts) + len(flags):
        raise ValueError("unexpected installation contents")
    if {Path(name).with_suffix(".svg").as_posix() for name in packaged_flags} != set(flags):
        raise ValueError("incomplete country code coverage")
    for flag, data in packaged_flags.items():
        if archive.read("prism/" + flag) != data:
            raise ValueError(f"bad flag: {flag}")
    for name in ("functions.php", "index.php", "header.php", "footer.php", "comments.php",
                 "style.css", "assets/prism.min.js", "assets/admin.min.css", "assets/admin.min.js"):
        archive.getinfo("prism/" + name)
    if f"Version: {version}\n" not in archive.read("prism/style.css").decode():
        raise ValueError("missing theme version")
    for name in ("prism/style.css", "prism/assets/admin.min.css"):
        for ref in re.findall(r"url\(([^)]+)\)", archive.read(name).decode()):
            url = ref.strip(" \'\"")
            if not url.startswith(("data:", "#")) and str(Path(name).parent / url) not in paths:
                raise ValueError(f"unresolved resource: {url}")
    functions = archive.read("prism/functions.php").decode()
    # Guest identity belongs to WordPress. Only deletion of the old profile is allowed.
    client = archive.read("prism/assets/prism.min.js").decode()
    if "comment-form-cookies-consent" in functions + client + archive.read("prism/style.css").decode():
        raise ValueError("obsolete comment checkbox in release")
    if "prism-commenter" in re.sub(r"""localStorage\.removeItem\(["']prism-commenter["']\)""", "", client):
        raise ValueError("legacy commenter storage in release")
    for page in (root / "page-templates").glob("*.php"):
        if f"'page-templates/{page.name}' =>" not in functions or f"case 'page-templates/{page.stem}':" not in functions:
            raise ValueError(f"missing template {page.name}")
    index, data = archive.read("prism/assets/icons.pack").split(b"\n", 1)
    offsets = json.loads(index)
    for file in (root / "assets/icons").rglob("*.svg"):
        style = "glass" if file.parent.name == "icons" else file.parent.name
        start, size = offsets[f"{style}/{file.stem}"]
        if data[start:start + size] != file.read_bytes():
            raise ValueError(f"bad icon offset for {file.name}")


def package(out):
    assets = out / "assets"
    assets.mkdir()
    subprocess.run(["node", "scripts/styles.mjs", str(out)], cwd=root, check=True)
    php_bundle(out)
    art_pack(assets / "icons.pack")
    js = (root / "assets/js/prism.js").read_text().replace("prism.js.LEGAL.txt", "../LICENSE")
    (assets / "prism.min.js").write_text(js)
    notices = [root / "LICENSE", root / "node_modules/highlight.js/LICENSE", root / "assets/js/prism.js.LEGAL.txt", *sorted((root / "assets/licenses").glob("*.txt"))]
    (out / "LICENSE").write_text("\n\n".join(f"--- {n.name} ---\n{n.read_text()}" for n in notices))
    with ThreadPoolExecutor(max_workers=4) as pool:
        packaged_flags = dict(pool.map(package_flag, flags))
    for name, data in packaged_flags.items():
        (out / name).parent.mkdir(parents=True, exist_ok=True)
        (out / name).write_bytes(data)
    for name in ["screenshot.jpg", "assets/admin.min.js", "assets/fonts/toast-icons.woff2", *code_fonts,
                 "assets/asr/server.js", "assets/asr/capture.js",
                 *[f"assets/images/{img}.webp" for img in ("design", "journal", "photo")]]:
        (out / name).parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(root / name, out / name)
    files = sorted(f for f in out.rglob("*") if f.is_file())
    if any(not f.stat().st_size for f in files):
        raise ValueError("unexpected release contents")
    with ZipFile(out.parent / "prism.zip", "w", ZIP_DEFLATED) as archive:
        for file in files:
            entry = ZipInfo("prism/" + file.relative_to(out).as_posix())
            entry.external_attr = 0o100644 << 16
            archive.writestr(entry, file.read_bytes(), compress_type=ZIP_DEFLATED, compresslevel=9)
    with ZipFile(out.parent / "prism.zip") as archive:
        verify(archive, packaged_flags)
    (out.parent / "prism.zip").replace(target)
    print(f"Prism v{version}  {len(files)} files  {target}  SHA-256 {hashlib.sha256(target.read_bytes()).hexdigest()}")


with TemporaryDirectory(dir=target.parent) as temp:
    theme = Path(temp) / "prism"
    theme.mkdir()
    package(theme)
