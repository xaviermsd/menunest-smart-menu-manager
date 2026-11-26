# Changelog

All notable changes to MenuNest: Smart Menu Manager are listed here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the
project uses [Semantic Versioning](https://semver.org/).

## [1.1.1] - 2026-11-26

### Changed

- Tested with WordPress 7.2 and PHP 8.6.
- The Menus screen script uses a plain trim helper instead of jQuery.trim, which WordPress 7.2 flags and jQuery 4 removes.
- A unit test now accepts the stricter HTML cleaning in WordPress 7.2.

## [1.1.0] - 2026-11-17

### Added

- Search in the plus button form: find pages, posts, WooCommerce products, product categories, categories, tags and any other menu content, and add it as a real menu item under that parent.
- "Search in" list to search everything or one kind of content only.
- "Include subcategories (nested)" in the plus form for categories with subcategories.
- Arrow keys and Enter to pick search results; several items can be added in a row.

### Changed

- The plus form has two tabs, Search and Custom link, and remembers the last one used.
- Search results for subcategories show their parent categories.
- When WooCommerce and blog categories share a name like "Category", search results and the Bulk add preview say "Product Category" or "Post Category".
- The import mapping search now uses the same search, and shows private posts without the "Private:" prefix.

## [1.0.0] - 2026-10-30

### Added

- Add new items under a chosen parent from any "Add to Menu" button.
- Plus button on every menu item to add a sub-item in place.
- Bulk add from a pasted list, with preview, links, nesting and category matching.
- Add a category together with all its subcategories.
- Collapse, expand and search on the Menus screen, with the toolbar kept in view while you scroll.
- Automatic backups before every menu save, manual backups, one-click restore, JSON download, and a limit per menu.
- Export a menu as JSON; import with preview, matching, manual mapping, warnings and progress.
- History log with JSON and text download.
- Duplicate a menu.
- Backup notice before first use, and a Help tab on the Menus screen.
