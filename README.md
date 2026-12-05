# Case Library for Elementor

[![Plugin checks](https://github.com/aa71200/wp-case-library-elementor/actions/workflows/ci.yml/badge.svg)](https://github.com/aa71200/wp-case-library-elementor/actions/workflows/ci.yml)

A WordPress plugin for publishing structured case studies with a filterable Elementor grid, custom REST directory endpoint, Elementor Pro Dynamic Tags, and schedule/audience display rules.

## What's included

- **Structured CPT & Taxonomies:** `cl_case` post type with `cl_industry` and `cl_service` taxonomies plus five registered meta fields (`CaseLibrary\CaseMeta::KEYS`: client name, primary metric, metric label, project duration, external URL).
- **Shared REST & Grid Query (`CaseLibrary\Cases`):** Powers both the Elementor **Filterable Case Grid** widget (Elementor `3.18+`) and `GET /wp-json/case-library/v1/cases`.
- **Generation-Token Cache:** Caches directory queries in hashed transients and invalidates on post saves, deletes, taxonomy updates, or settings changes (set TTL to `0` to disable).
- **Elementor Pro & Display Rules:** Adds **Case Library → Case Study Metric** in Dynamic Tags and **Advanced → Display Rules** (audience + time window) on classic Elementor sections/containers.

## REST API example

```bash
curl "https://example.com/wp-json/case-library/v1/cases?industry[]=12&service[]=4&orderby=date&order=DESC&page=1&per_page=10"
```

- Terms inside the same taxonomy combine with `OR`; `industry[]` and `service[]` combine with `AND`.
- Returns `{ "items": [...], "pagination": {...} }` along with `X-WP-Total` and `X-WP-TotalPages` headers.
- Extensible via `save_post_cl_case`, `rest_after_insert_cl_case`, and `rest_prepare_cl_case`.

## Setup

1. Install and activate the release ZIP on WordPress `6.8+` and PHP `7.4+` (tested through PHP `8.3`).
2. Add entries under **Case Studies** and configure archive slug, cache TTL, and default page size under **Case Studies → Settings**.
3. Drop **Filterable Case Grid** in Elementor, optionally pre-scoping it to specific industries/services.

*Notes:* Display Rules only affect rendered Elementor output (not backend access control) and require cache exclusions/vary rules when used with full-page caching. Atomic Elementor elements use separate hooks from classic containers/sections.

## Tests & static analysis

```bash
composer install
composer lint       # WPCS via PHPCS
composer analyse    # PHPStan level 6 (set CASE_LIBRARY_ELEMENTOR_DIR for Elementor symbols)
composer test       # Integration & contract tests (requires CASE_LIBRARY_WP_TESTS_DIR, CASE_LIBRARY_WP_CORE_DIR, CASE_LIBRARY_TEST_DB)
node --check assets/grid.js
```
