<?php

declare(strict_types=1);

namespace App\Modules\Catalogue;

use App\Modules\Catalogue\Actions\Editor\EloquentAttributeEditor;
use App\Modules\Catalogue\Actions\Editor\EloquentCannedReplyEditor;
use App\Modules\Catalogue\Actions\Editor\EloquentCategoryEditor;
use App\Modules\Catalogue\Actions\Editor\EloquentPageEditor;
use App\Modules\Catalogue\Actions\Editor\EloquentPlaceEditor;
use App\Modules\Catalogue\Actions\Editor\EloquentRuleTextEditor;
use App\Modules\Catalogue\Actions\Editor\EloquentSafetyNoticeEditor;
use App\Modules\Catalogue\Actions\Editor\EloquentSynonymEditor;
use App\Modules\Catalogue\Actions\EloquentCannedReplies;
use App\Modules\Catalogue\Actions\EloquentCategories;
use App\Modules\Catalogue\Actions\EloquentCategoryIcons;
use App\Modules\Catalogue\Actions\EloquentCategorySuggestions;
use App\Modules\Catalogue\Actions\EloquentChatWarnings;
use App\Modules\Catalogue\Actions\EloquentMarkets;
use App\Modules\Catalogue\Actions\EloquentPages;
use App\Modules\Catalogue\Actions\EloquentPlaces;
use App\Modules\Catalogue\Actions\EloquentRuleCodes;
use App\Modules\Catalogue\Actions\EloquentSafetyNotices;
use App\Modules\Catalogue\Actions\EloquentScreeningTerms;
use App\Modules\Catalogue\Actions\EloquentSearchSynonyms;
use App\Modules\Catalogue\Actions\Forms\FormEngine;
use App\Modules\Catalogue\Console\ImportCatalogueCommand;
use App\Modules\Catalogue\Console\ImportCategoryIconsCommand;
use App\Modules\Catalogue\Console\ImportPhotoHintsCommand;
use App\Modules\Catalogue\Contracts\AttributeEditor;
use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Catalogue\Contracts\CannedReplies;
use App\Modules\Catalogue\Contracts\CannedReplyEditor;
use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Catalogue\Contracts\CategoryEditor;
use App\Modules\Catalogue\Contracts\CategoryIcons;
use App\Modules\Catalogue\Contracts\CategorySuggestions;
use App\Modules\Catalogue\Contracts\ChatWarnings;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Contracts\PageEditor;
use App\Modules\Catalogue\Contracts\Pages;
use App\Modules\Catalogue\Contracts\PlaceEditor;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Catalogue\Contracts\RuleCodes;
use App\Modules\Catalogue\Contracts\RuleTextEditor;
use App\Modules\Catalogue\Contracts\SafetyNoticeEditor;
use App\Modules\Catalogue\Contracts\SafetyNotices;
use App\Modules\Catalogue\Contracts\ScreeningTerms;
use App\Modules\Catalogue\Contracts\SearchSynonyms;
use App\Modules\Catalogue\Contracts\SynonymEditor;
use App\Shared\Modules\ModuleServiceProvider;

final class CatalogueServiceProvider extends ModuleServiceProvider
{
    /**
     * New for each use: they read the catalogue as it is now (they also follow its version).
     *
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        Categories::class => EloquentCategories::class,
        CategorySuggestions::class => EloquentCategorySuggestions::class,
    ];

    /** @var array<class-string, class-string> */
    public array $singletons = [
        Markets::class => EloquentMarkets::class,
        Places::class => EloquentPlaces::class,
        PlaceEditor::class => EloquentPlaceEditor::class,
        CategoryEditor::class => EloquentCategoryEditor::class,
        AttributeEditor::class => EloquentAttributeEditor::class,
        AttributeRules::class => FormEngine::class,
        RuleCodes::class => EloquentRuleCodes::class,
        ChatWarnings::class => EloquentChatWarnings::class,
        CategoryIcons::class => EloquentCategoryIcons::class,
        SafetyNotices::class => EloquentSafetyNotices::class,
        ScreeningTerms::class => EloquentScreeningTerms::class,
        SearchSynonyms::class => EloquentSearchSynonyms::class,
        SynonymEditor::class => EloquentSynonymEditor::class,
        Pages::class => EloquentPages::class,
        PageEditor::class => EloquentPageEditor::class,
        SafetyNoticeEditor::class => EloquentSafetyNoticeEditor::class,
        RuleTextEditor::class => EloquentRuleTextEditor::class,
        CannedReplies::class => EloquentCannedReplies::class,
        CannedReplyEditor::class => EloquentCannedReplyEditor::class,
    ];

    public function boot(): void
    {
        parent::boot();

        if ($this->app->runningInConsole()) {
            $this->commands([ImportCatalogueCommand::class, ImportCategoryIconsCommand::class, ImportPhotoHintsCommand::class]);
        }
    }
}
