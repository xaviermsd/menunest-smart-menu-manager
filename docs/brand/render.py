"""Render the MenuNest banners, social preview and new WordPress.org screenshots.

Needs Python 3, Pillow and Playwright (uses the installed Google Chrome):
    pip install pillow playwright
    python docs/brand/render.py

Screenshots are composed from real captures in shots/ (taken on the staging shop) using
screenshot.html. Screenshots 1 and 3 to 6 were made before this template and are kept as they are.
"""

import io
import json
import pathlib

from PIL import Image
from playwright.sync_api import sync_playwright

HERE = pathlib.Path(__file__).resolve().parent
ROOT = HERE.parent.parent
WPORG = ROOT / ".wordpress-org"

# Text follows the house style: "we" voice, plain hyphens, no long dashes.
SHOTS = {
    "screenshot-2.jpg": {
        "pill": "Build",
        "title": "Add any product, category or page in place",
        "sub": "Click + on a menu item, search, and click a result. WooCommerce products and categories included.",
        "image": "shots/plus-search.png",
        "area": [420, 250, 822, 690],
        "callouts": [
            {"title": "Click + on any item", "text": "No scrolling back to the left panel", "box": "plus", "from": "top"},
            {"title": "Search and click", "text": "Products, product categories, pages, posts and more", "box": "results"},
            {"title": "Added under Lighting", "text": "Real menu items, already nested", "box": ["new_cat", "new_prod"]},
        ],
    },
    "screenshot-7.jpg": {
        "pill": "Build",
        "title": "Search one type at a time",
        "sub": "Pick Products, Product categories, Pages or any other type. Arrow keys and Enter add the highlighted one.",
        "image": "shots/overview.png",
        "area": [420, 180, 822, 740],
        "callouts": [
            {"title": "Click + on Desk Lamps", "text": "The form opens right under it", "box": "desk", "rings": ["plus"]},
            {"title": "Search in: Products", "text": "Or everything at once", "box": "kind"},
            {"title": "Pick with the keyboard", "text": "Add several in a row", "box": "results"},
        ],
    },
}


def shoot(page, url, width, height, scale):
    page.set_viewport_size({"width": width, "height": height})
    page.goto(url)
    page.wait_for_load_state("networkidle")
    page.evaluate("document.fonts.ready")
    return Image.open(io.BytesIO(page.screenshot(type="png")))


def save_jpg(img, path):
    img.convert("RGB").save(path, "JPEG", quality=88, optimize=True, progressive=True)
    print("wrote", path.relative_to(ROOT))


with sync_playwright() as p:
    browser = p.chromium.launch(channel="chrome")

    for scale, name in ((1, "banner-772x250.jpg"), (2, "banner-1544x500.jpg")):
        page = browser.new_page(device_scale_factor=scale)
        save_jpg(shoot(page, (HERE / "banner.html").as_uri(), 772, 250, scale), WPORG / name)
        page.close()

    page = browser.new_page(device_scale_factor=1)
    save_jpg(shoot(page, (HERE / "social.html").as_uri(), 1280, 640, 1), ROOT / "docs" / "social-preview-1280x640.jpg")
    page.close()

    meta = json.loads((HERE / "shots" / "shots.json").read_text())
    for name, spec in SHOTS.items():
        page = browser.new_page(device_scale_factor=2)
        page.set_viewport_size({"width": 1280, "height": 960})
        page.goto((HERE / "screenshot.html").as_uri())
        page.wait_for_load_state("networkidle")
        page.evaluate("([spec, meta]) => renderShot(spec, meta)", [spec, meta[pathlib.Path(spec["image"]).stem]])
        page.evaluate("document.fonts.ready")
        page.wait_for_timeout(300)
        save_jpg(Image.open(io.BytesIO(page.screenshot(type="png"))), WPORG / name)
        page.close()

    # The WordPress.org icons are the animated GIFs (icon-128x128.gif, icon-256x256.gif), made from
    # docs/menunest-logo-animated.svg, so they are not rendered here. icon.svg is the still logo.

    browser.close()
