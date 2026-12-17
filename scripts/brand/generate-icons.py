#!/usr/bin/env python3
"""Regenerate the portal's logo files from one glyph (needs `rsvg-convert`, from librsvg).

    python3 scripts/brand/generate-icons.py

Writes: public/favicon.svg, public/favicon.ico (16+32 PNG-in-ICO), public/brand/app-icon.svg,
public/apple-touch-icon.png (180), public/icon-192.png, public/icon-512.png. The same glyph is
inlined by resources/views/components/brand-mark.blade.php: keep the two in step.

The mark: a roofline over three rising bars (a property portfolio that grows). Tile is the
Liquid Glass brand gradient (#00b4d8 to #00e5bf) with the dark on-accent glyph (#05131f).
"""
import pathlib
import struct
import subprocess
import tempfile

ROOT = pathlib.Path(__file__).resolve().parents[2]
PUBLIC = ROOT / "public"

GLYPH = (
    '<path d="M3.2 11.6 12 4.2l8.8 7.4" fill="none" stroke="currentColor" stroke-width="2.3" '
    'stroke-linecap="round" stroke-linejoin="round"/>'
    '<rect x="6.3" y="16" width="2.9" height="4.2" rx="1.1" fill="currentColor"/>'
    '<rect x="10.55" y="13.6" width="2.9" height="6.6" rx="1.1" fill="currentColor"/>'
    '<rect x="14.8" y="11.4" width="2.9" height="8.8" rx="1.1" fill="currentColor"/>'
)


def tile(rx: float, transform: str) -> str:
    return (
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" color="#05131f">\n'
        '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1">'
        '<stop offset="0" stop-color="#00b4d8"/><stop offset="1" stop-color="#00e5bf"/></linearGradient>'
        '<radialGradient id="h" cx=".25" cy="0" r=".9"><stop offset="0" stop-color="#fff" stop-opacity=".35"/>'
        '<stop offset=".6" stop-color="#fff" stop-opacity="0"/></radialGradient></defs>\n'
        f'<rect width="64" height="64" rx="{rx}" fill="url(#g)"/><rect width="64" height="64" rx="{rx}" fill="url(#h)"/>\n'
        f'<g transform="{transform}">{GLYPH}</g>\n</svg>\n'
    )


def png(svg: pathlib.Path, size: int, out: pathlib.Path) -> None:
    subprocess.run(["rsvg-convert", "-w", str(size), "-h", str(size), str(svg), "-o", str(out)], check=True)


def ico(pngs: list[bytes], out: pathlib.Path) -> None:
    """ICO container holding PNG images (supported by every current browser)."""
    header = struct.pack("<HHH", 0, 1, len(pngs))
    entries, offset = b"", 6 + 16 * len(pngs)
    for data in pngs:
        w = struct.unpack(">I", data[16:20])[0]
        entries += struct.pack("<BBBBHHII", w % 256, w % 256, 0, 0, 1, 32, len(data), offset)
        offset += len(data)
    out.write_bytes(header + entries + b"".join(pngs))


def main() -> None:
    (PUBLIC / "brand").mkdir(exist_ok=True)
    favicon = PUBLIC / "favicon.svg"
    favicon.write_text(tile(14, "translate(10 8.6) scale(1.83)"))
    # App icons: full-bleed opaque square (the OS applies its own mask), glyph inside the safe zone
    app = PUBLIC / "brand" / "app-icon.svg"
    app.write_text(tile(0, "translate(8 7.6) scale(2)"))

    png(app, 180, PUBLIC / "apple-touch-icon.png")
    png(app, 192, PUBLIC / "icon-192.png")
    png(app, 512, PUBLIC / "icon-512.png")

    with tempfile.TemporaryDirectory() as tmp:
        sizes = []
        for s in (16, 32):
            p = pathlib.Path(tmp) / f"{s}.png"
            png(favicon, s, p)
            sizes.append(p.read_bytes())
        ico(sizes, PUBLIC / "favicon.ico")
    print("icons written to", PUBLIC)


if __name__ == "__main__":
    main()
