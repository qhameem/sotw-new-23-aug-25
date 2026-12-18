# SEO opportunities

Admins can open `/admin/seo-opportunities` from the sidebar or Search history. This report does not publish pages.

## Deployment

1. Deploy the code with rebuilt Vite assets and apply migration `2026_12_18_000002_create_seo_opportunity_tables.php` before serving new search requests.
2. Run `php artisan seo:check-catalog` once to classify existing searches. Laravel schedules it daily at 02:15 in the application timezone. Ensure the server runs Laravel's scheduler every minute.
3. For manual Google data, export the English Search Console Performance report for web searches and upload Queries.csv with the report dates. Use the intended property and no filters if comparing to a later automated import. Each valid report replaces the previous query data. An empty or invalid import leaves it intact.
4. For automatic sync, enable the Search Console API for a Google service account and give it read access to the Search Console property. Keep its JSON key outside the public directory and source control. Set GSC_CREDENTIALS_PATH to its absolute path and GSC_PROPERTY to the exact property ID (default sc-domain:softwareontheweb.com). Rebuild cached config. Run `php artisan seo:sync-search-console` to verify access. With the path configured, Laravel schedules this daily at 03:15. Never use an OAuth client secret file as a service account key.

## Reading the report

- Site history groups final modal searches over a rolling 28, 90 or 365 days. Filters remove common crawler, sensitive and malformed terms. This heuristic is incomplete. Keep the report admin-only.
- Zero results counts only completed responses with neither products nor categories. The denominator counts measured searches. Missing measurements, including historical events, stay unknown. Browser-reported counts are advisory.
- No matches now uses the public catalog search criteria at the last check. Each run checks up to 500 distinct terms, prioritizing unchecked and oldest checks. Pending queries have no verdict.
- Possible missing products flags domains and unmatched single words with at least four letters or digits. Existing names, slugs and hosts, including pending listings, suppress duplicates. Manually verify suggestions.
- Google data covers the imported interval independently of site history. Scheduled imports request up to 25,000 final web queries for a 28-day period ending three days ago in Pacific time. Search Console may omit queries. Normalized exact matches combine clicks and impressions and weight average position by impressions. No match does not imply zero impressions.
- Site search terms, IP addresses and user agents are never submitted to Google by this report. Google access only requests property-level query data.

[Google Search Analytics API](https://developers.google.com/webmaster-tools/v1/searchanalytics/query)
