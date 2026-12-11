# Search

The Search module (K-3) keeps a copy of the live ads in Meilisearch. The design is in `docs/marketplace-research/10-technical-architecture.md` §3.4 and §7 ("As built"), and the index document is in `11-database-design.md` §14. MySQL is the source of truth: the index can always be rebuilt, and nothing exists only there.

## Rules

- **Search ads only through `Search\Contracts\ListingSearch`.** Never call the engine, its HTTP API or `Search\Engine\*` from another module. The engine can then be replaced (Typesense or OpenSearch at the review point of 5 million ads).
- **Only Search writes to the index**, and only from what Listings' `SearchableAds` gives: live ads, not held, not deleted. Nothing private goes into a document (private fields, phone numbers, emails, the seller); `IndexingTest` checks this.
- **Every change that alters what search may show needs a Listings event** that Search listens to (`ListingStatusChanged`, `ListingDeleted`, `ListingUpdated`, `SellerAdsHeld`). If you add a way to change a live ad, or to hide one, send one of these, or add an event and list it in `SearchServiceProvider`.
- **Filters are generated, never coded (K-3-06).** What can narrow a search, and what is counted, comes from the category's form (`filterable` fields) through `AttributeRules::filters()` and `EngineListingSearch`. `GET /api/v1/search` returns the filters ready to draw (`Search\Http\SearchFilters`), and the website draws that list as it is. To add a filter, mark the field filterable in the catalogue. Never add a filter for one category in PHP or TypeScript.
- **Ranking is the index's `rankingRules` (`IndexLayout::RANKING`, K-3-08)**: text relevance, then freshness by day, then the quality score. Paid placements never enter it (BR8): they get their own labelled slots (K-6-06). A buyer's order (`SearchSort`) sits after `words`. Change the rules only with the relevance test set, and `search:rebuild` on deploy.
- **The quality score is Listings'** (`QualityScore`, weights in `config/listings.php`). Search only reads it. After changing the weights: `listings:quality`, then `search:rebuild`.
- **Results are cards from Listings (`AdCards`), in the order the index found them.** Never build a card from the index document: photo links, wording and visibility belong to Listings.
- **"Did you mean" corrects only what the index cannot place** (`Spelling`): a word that finds nothing alone, never a number, to the nearest catalogue or dictionary word. A spelling people use belongs in the synonym dictionary or a place's aliases, not in code.
- **Search counts never say who searched** (`search_query_counts`, `QueryLog`). Never add a user, address, device or session to them, and keep the filter that drops personal-looking words. A popular search is shown to others only past `search.suggest.min_found`.
- **Suggestions say where they lead** (`target`: words, or a category with filters). The website builds the address from it; never send it a URL.
- **A place is one slug** (`place`: province, district or town; K-3-07), looked up with Catalogue's `Places::bySlug()`. Places are counted one level below the chosen one. Never add parameters per level.
- **A filter the buyer chooses values in is counted without its own condition** (select fields, kind of ad, seller); a multi-select and a yes are counted with every filter. Keep this when adding a kind of filter, and add its case to `FacetsTest`.
- **Text is compared in its romanised key** (`Search\Actions\SearchKey`), in both the document and the query. Change the key's tables only with the relevance test set (K-3-05), because every document must then be rebuilt.
- **The synonym dictionary belongs to Catalogue** (`search_synonyms`). Staff edit it in the back office, which sends `SynonymsChanged`, and Search pushes it to the engine. Never write synonyms into the index settings by hand or in code. A spelling that the romanised key already joins needs no group, and a place spelling belongs in the place's aliases.
- **Run the relevance test set after a change to the key, the document, the settings or the dictionary's first lists**: `composer relevance` with a Meilisearch running (`MEILISEARCH_TEST_HOST`, `MEILISEARCH_TEST_KEY`). Do not lower its thresholds to make a change pass.
- **After a change to the index settings (`IndexLayout->settings()`, which reads `config/search.php`) or to the document (`AdDocuments`), run `php artisan search:rebuild` on deploy.** The new index is swapped in only when it is complete.
- **The database fallback must keep up with the query pipeline** (K-3-13): a new field name, operator or sort in an engine query needs the same in Listings' `EloquentBrowsableAds`, or that search answers 503 while the engine is down. `FallbackTest` compares the database's answers with the engine's: add a case for a new kind of filter.
- The engine is configuration (`config/search.php`, `SEARCH_ENGINE`). Tests use the `array` engine. `MeilisearchEngineTest` also runs against a real Meilisearch when `MEILISEARCH_TEST_HOST` is set. Run it after changing the driver or the settings.

## Commands

```bash
docker compose up -d meilisearch   # local engine (compose.yaml), key from MEILISEARCH_KEY
php artisan search:rebuild         # build the index from MySQL and swap it in
php artisan search:sync            # apply waiting changes; runs every minute, alerts on lag
php artisan search:status          # engine, documents against live ads, waiting changes, lag
```
