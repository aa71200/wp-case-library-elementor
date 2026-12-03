# Changelog

## 1.0.1 — 2026-12-03
- Added native PSR-4 fallback autoloading in `src/autoload.php` so cloning without `vendor/autoload.php` does not fatal during activation or uninstall.
- Removed `'suppress_filters' => true` from `Cases::search()` so multilingual and search query filters apply properly.
- Improved automatic excerpt extraction from block HTML using `excerpt_remove_blocks()` and block tag spacing before `wp_trim_words()`.
- Ignored post autosaves and revisions on `save_post_cl_case` and replaced the 128-slot modulus bucket in `QueryCache` with collision-safe hashed keys tracked under a bounded generation index.
- Replaced the page-wide `MutationObserver` in `assets/grid.js` with `DOMContentLoaded` scanning and Elementor's `frontend/element_ready` hook.
- Updated `GET /case-library/v1/cases` to return HTTP `200` with `items: []` and accurate pagination metadata when `page` exceeds `total_pages`.
- Added `node --check assets/grid.js` to CI and expanded PHPUnit coverage for `DisplayRules` edit/preview bypasses, `GridView` rendering, autosave cache guards, and block excerpts.

## 1.0.0 — 2026-12-02
- Initial release with structured case studies (`cl_case`), Elementor Filterable Case Grid widget, Dynamic Tag metric support, Display Rules, and REST endpoint.
