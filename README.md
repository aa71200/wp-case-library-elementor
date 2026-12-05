# Case Library for Elementor

[![Plugin checks](https://github.com/aa71200/wp-case-library-elementor/actions/workflows/ci.yml/badge.svg)](https://github.com/aa71200/wp-case-library-elementor/actions/workflows/ci.yml)

Manage case studies in WordPress and publish an Elementor directory that visitors can search by keyword and filter by industry or service. Editors can give each case a client name, primary metric, metric label, project duration and external URL.

## Installation

1. Upload the release ZIP under **Plugins → Add New Plugin → Upload Plugin**, then activate it. The ZIP includes the Composer autoloader.
2. Add entries under **Case Studies**. Set the archive slug, cache lifetime and default page size under **Case Studies → Settings**.
3. With Elementor 3.18 or later, insert **Filterable Case Grid**. The selected terms limit a widget's collection. Each visitor filter stays within that collection. Badge rules use the first matching industry or service.
4. In Elementor Pro, open the Dynamic Tags picker on a native Heading or Text Editor control and select **Case Library → Case Study Metric**. Choose the current case or enter a published case ID. Use **Advanced → Display Rules** on classic Elementor containers or sections to set an audience and an optional window in the site's time zone.

The core requires WordPress 6.8+ and PHP 7.4+. The supported PHP test matrix runs through 8.3. Source checkouts include a PSR-4 autoloader fallback under `src/`, while release ZIPs ship an optimized Composer autoloader with no dev dependencies. Case studies use the site's active theme for single pages and archives.

## WordPress and Elementor integration

The CPT is `cl_case`. Its taxonomy names are `cl_industry` and `cl_service`. Core REST exposes their content through `/wp/v2/cl_case`, `/wp/v2/cl_industry` and `/wp/v2/cl_service`. The five registered meta keys are defined in `CaseLibrary\CaseMeta::KEYS`. Only users who can edit a case can write its meta through the editor or core REST.

The grid and `GET /case-library/v1/cases` use the same query and public card representation in `CaseLibrary\Cases`. The REST parameters are `industry[]`, `service[]`, `search`, `orderby` (date, modified, title), `order` (ASC, DESC), `page` and `per_page` (1–50). Pass term IDs. Terms within one taxonomy use OR, and the two taxonomies combine with AND. The response contains `items` (returning HTTP `200` with an empty list if `page` exceeds `total_pages`) and `pagination`, with total counts also sent as `X-WP-Total` and `X-WP-TotalPages`.

The directory's bounded cache stores query IDs and counts using collision-safe hashed transient keys under a generation token. Content saves (excluding autosaves and revisions), deletes, relevant term and relationship changes, and settings updates invalidate the generation token. Use a zero TTL to bypass this transient cache. Standard WordPress hooks such as `save_post_cl_case`, `rest_after_insert_cl_case` and `rest_prepare_cl_case` are available for extensions. The Elementor integration uses `elementor/widgets/register`, `elementor/dynamic_tags/register` and the per-element `should_render` filters, and initializes frontend grids through Elementor's `frontend/element_ready` hook.

## Tests and static analysis

Run `composer install` to add development tools. Point `CASE_LIBRARY_WP_TESTS_DIR` at the WordPress develop checkout's `tests/phpunit` directory and `CASE_LIBRARY_WP_CORE_DIR` at the matching released WordPress files. Set `CASE_LIBRARY_TEST_DB` to an isolated database with `tests` as a name segment. `CASE_LIBRARY_TEST_DB_USER`, `CASE_LIBRARY_TEST_DB_PASSWORD` and `CASE_LIBRARY_TEST_DB_HOST` control its connection. The test bootstrap recreates the test tables.

- `composer test` runs the WordPress integration suite and the Elementor contract tests.
- `composer lint` runs PHP_CodeSniffer with WordPress Coding Standards.
- `composer analyse` runs PHPStan at level 6. Set `CASE_LIBRARY_ELEMENTOR_DIR` to the supported Elementor source directory for symbol discovery. CI uses Elementor 3.18.0.
- `node --check assets/grid.js` checks the browser script syntax.

## Operational limits

- The tag is selectable in native text controls with Elementor Pro. The grid and classic editor display rules are available on Elementor Free. Atomic editor elements use different hooks.
- Display Rules control rendered output. Keep protected content behind WordPress access controls. Bypass full-page caching on pages with audience or time rules, or configure the cache to vary by the relevant audience and expire before the next time boundary.
- Changing the archive slug changes its link. Set up a redirect on the site when a public archive URL has already been published.
