"""Bouwt dist/mk-rolrechten.zip voor een GitHub-release.

Gebruik (vanuit deze map):  python build.py

Controleert eerst of het versienummer overal gelijk is (plugin-header, MKRR_VERSION,
manifest en download_url), en zet dan alle pluginbestanden onder mk-rolrechten/ in de zip.
Paden in de zip krijgen altijd '/', anders pakt WordPress hem op Linux verkeerd uit.
"""
import json
import re
import sys
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parent
SLUG = "mk-rolrechten"
SKIP = {".git", ".gitignore", ".gitattributes", "dist", "build.py", "__pycache__", ".vscode", ".idea"}


def fail(msg):
    sys.exit(f"FOUT: {msg}")


php = (ROOT / f"{SLUG}.php").read_text(encoding="utf-8")
header = re.search(r"^Version:\s*(\S+)", php, re.M)
const = re.search(r"define\('MKRR_VERSION',\s*'([^']+)'\)", php)
manifest = json.loads((ROOT / f"{SLUG}-update.json").read_text(encoding="utf-8"))
if not header or not const:
    fail("versienummer niet gevonden in mk-rolrechten.php")
version = header.group(1)
expected_url = f"https://github.com/mediakanjers/MK-ROLRECHTEN/releases/download/v{version}/{SLUG}.zip"
checks = {
    "MKRR_VERSION": const.group(1),
    "manifest version": manifest.get("version"),
}
for name, value in checks.items():
    if value != version:
        fail(f"{name} is {value}, plugin-header is {version}")
if manifest.get("download_url") != expected_url:
    fail(f"download_url in het manifest moet {expected_url} zijn")
if f"v{version}" not in (ROOT / "CHANGELOG.md").read_text(encoding="utf-8"):
    fail(f"CHANGELOG.md heeft nog geen kopje voor v{version}")

files = sorted(
    p for p in ROOT.rglob("*")
    if p.is_file() and not SKIP.intersection(p.relative_to(ROOT).parts)
)
out = ROOT / "dist" / f"{SLUG}.zip"
out.parent.mkdir(exist_ok=True)
with zipfile.ZipFile(out, "w", zipfile.ZIP_DEFLATED) as z:
    for p in files:
        z.write(p, f"{SLUG}/{p.relative_to(ROOT).as_posix()}")

# Zelfcontrole: hoofdbestand aanwezig, niets buiten de pluginmap
with zipfile.ZipFile(out) as z:
    names = z.namelist()
    assert f"{SLUG}/{SLUG}.php" in names, "hoofdbestand ontbreekt in de zip"
    assert all(n.startswith(f"{SLUG}/") and "\\" not in n for n in names), "onjuist pad in de zip"

print(f"v{version}: {len(names)} bestanden -> {out.relative_to(ROOT).as_posix()} ({out.stat().st_size} bytes)")
print(f"Upload als bijlage bij release v{version}: {expected_url}")
