<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Console;

use App\Modules\Catalogue\Actions\CatalogueCache;
use App\Modules\Catalogue\Actions\Import\ImportCannedReplies;
use App\Modules\Catalogue\Actions\Import\ImportCatalogue;
use App\Modules\Catalogue\Actions\Import\ImportCategoryIcons;
use App\Modules\Catalogue\Actions\Import\ImportChatWarnings;
use App\Modules\Catalogue\Actions\Import\ImportLocations;
use App\Modules\Catalogue\Actions\Import\ImportPages;
use App\Modules\Catalogue\Actions\Import\ImportRuleCodes;
use App\Modules\Catalogue\Actions\Import\ImportScreeningTerms;
use App\Modules\Catalogue\Actions\Import\ImportSynonyms;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Events\SynonymsChanged;
use App\Shared\Audit\ActorType;
use App\Shared\Audit\AuditLog;
use Illuminate\Console\Command;

/**
 * Loads the reviewed seed data from the repository's data/ folder (K-0-12, K-0-13, K-0-14):
 * the category icon set, categories, fields, options, units and safety notices, then places, then the posting rules
 * with their codes (K-2-18), the screening terms that hold an ad for review (K-2-17), and the help
 * pages and the about page (K-4-21), and moderators' canned replies (K-L-04).
 */
final class ImportCatalogueCommand extends Command
{
    protected $signature = 'catalogue:import
        {--data= : The repository data/ folder (default: config catalogue.seed_path)}
        {--force : Import even though staff have edited the catalogue (their edits are overwritten)}';

    protected $description = 'Load the category icons, categories, fields, options, units, safety notices, places, posting rules, screening terms, chat warnings, search synonyms, help pages and canned replies from data/ (idempotent)';

    public function handle(Markets $markets, ImportCategoryIcons $icons, ImportCatalogue $catalogue, ImportLocations $locations, ImportRuleCodes $rules, ImportScreeningTerms $terms, ImportChatWarnings $warnings, ImportSynonyms $synonyms, ImportPages $pages, ImportCannedReplies $replies, AuditLog $audit): int
    {
        // After staff have edited the catalogue in the back office, the database is the source of
        // truth and the seed would overwrite their work (07 §8).
        if ($audit->has('catalogue.', ActorType::Staff) && ! $this->option('force')) {
            $this->components->error('Staff have edited the catalogue in the back office; importing would overwrite their changes. Use --force only to start again from data/.');

            return self::FAILURE;
        }

        $data = rtrim((string) ($this->option('data') ?: config('catalogue.seed_path')), '/\\');
        $market = $markets->default();

        $this->components->info("Importing into market {$market->code} from {$data}");

        $iconResult = $icons("{$data}/catalogue/out/icons.json");
        $results = $catalogue("{$data}/catalogue/out", "{$data}/policy/out/safety_notices.csv", $market);
        $results['category_icons'] = $iconResult;
        $results['locations'] = $locations("{$data}/locations/out/locations.csv", $market);
        $results['rule_codes'] = $rules("{$data}/policy/out/policy.json");
        $results['screening_terms'] = $terms("{$data}/policy/out/policy.json");
        $results['chat_warnings'] = $warnings("{$data}/policy/out/policy.json");
        $results['search_synonyms'] = $synonyms("{$data}/catalogue/out/synonyms.json", $market);
        $results['pages'] = $pages("{$data}/policy/out/policy.json");
        $results['canned_replies'] = $replies("{$data}/policy/out/policy.json");

        CatalogueCache::bump();
        event(new SynonymsChanged);

        $this->table(
            ['Table', 'Created', 'Updated', 'Unchanged', 'Retired'],
            array_map(static fn ($r) => array_values($r->toArray()), array_values($results)),
        );

        return self::SUCCESS;
    }
}
