<?php

declare(strict_types=1);

use App\Modules\Catalogue\Models\Page;
use App\Modules\Catalogue\Models\RuleCode;
use App\Modules\Catalogue\Models\SafetyNotice;
use App\Modules\Identity\Contracts\StaffRole;
use App\Shared\Audit\AuditEntry;
use Illuminate\Support\Facades\Artisan;
use Inertia\Testing\AssertableInertia as Inertia;

/**
 * Help pages, safety advice and the posting rules' wording (K-4-21, ADM-05): content managers keep
 * them in three languages in the back office. Every save is audited and reaches the API at once
 * (the catalogue cache is cleared); after that, the database is the source and the pack's import
 * refuses to overwrite it.
 */

/** @return array<string, string|int> */
function pageTexts(string $title = 'Selling a phone', array $changes = []): array
{
    return [
        'position' => 60,
        'title_en' => $title,
        'title_si' => 'දුරකථනයක් විකිණීම',
        'title_ta' => 'தொலைபேசியை விற்றல்',
        'summary_en' => 'What to say and what to show.',
        'summary_si' => 'කිව යුතු දේ සහ පෙන්විය යුතු දේ.',
        'summary_ta' => 'என்ன சொல்ல வேண்டும், என்ன காட்ட வேண்டும்.',
        'body_en' => "Say the model.\r\n\r\n\r\n## Photos\n\n- The screen on\n- The box",
        'body_si' => 'මාදිලිය කියන්න.',
        'body_ta' => 'மாதிரியைச் சொல்லுங்கள்.',
        ...$changes,
    ];
}

function pageByKey(string $key): Page
{
    return Page::query()->where('key', $key)->firstOrFail();
}

it('shows the content screens to content managers only, with the pack\'s texts', function (): void {
    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->get('/staff/content/pages')->assertForbidden();
    $this->get('/staff/content/safety')->assertForbidden();
    $this->get('/staff/content/rules')->assertForbidden();

    signInAsStaff(staffMember(StaffRole::ContentManager));
    $this->get('/staff/content/pages')->assertOk()->assertInertia(fn (Inertia $page) => $page
        ->component('content/pages/Index')
        ->where('pages.total', 7)
        ->where('pages.rows.0.key', 'about')
        ->where('pages.rows.1.title', 'Posting an ad'));
    $this->get('/staff/content/pages?filter[group]=help&search=report')->assertInertia(fn (Inertia $page) => $page
        ->where('pages.total', 1)
        ->where('pages.rows.0.key', 'reporting'));
    $this->get('/staff/content/safety')->assertOk()->assertInertia(fn (Inertia $page) => $page
        ->component('content/safety/Index')
        ->where('notices.total', 8)
        ->where('notices.rows', fn ($rows) => collect($rows)->firstWhere('key', 'vehicle')['used_by'] !== '' && collect($rows)->firstWhere('key', 'delivery')['used_by'] === 'No category'));
    $this->get('/staff/content/rules?filter[group]=F')->assertOk()->assertInertia(fn (Inertia $page) => $page
        ->component('content/rules/Index')
        ->where('rules.rows', fn ($rows) => collect($rows)->isNotEmpty() && collect($rows)->every(fn (array $row): bool => $row['group'] === 'F'))
        ->where('groups.0', ['value' => 'P', 'label' => 'Prohibited items']));

    $about = pageByKey('about');
    $this->get("/staff/content/pages/{$about->id}")->assertOk()->assertInertia(fn (Inertia $page) => $page
        ->component('content/pages/Form')
        ->where('page.title', 'About Marketeka')
        ->where('urls.view', 'http://localhost:3000/en/about'));
});

it('adds a help page in three languages, tidied, audited, and on the API at once', function (): void {
    $staff = signInAsStaff(staffMember(StaffRole::ContentManager));

    // Every language is needed, and an address made of plain letters.
    $this->post('/staff/content/pages/new', ['key' => 'Phones!', ...pageTexts(changes: ['body_ta' => ''])]);
    $errors = staffErrorsOn('/staff/content/pages/new');
    expect(array_keys($errors))->toEqualCanonicalizing(['key'])
        ->and(Page::query()->count())->toBe(7);
    $this->post('/staff/content/pages/new', ['key' => 'phones', ...pageTexts(changes: ['body_ta' => ''])]);
    expect(staffErrorsOn('/staff/content/pages/new'))->toHaveKey('body_ta');
    $this->post('/staff/content/pages/new', ['key' => 'posting', ...pageTexts()]);
    expect(staffErrorsOn('/staff/content/pages/new'))->toHaveKey('key');

    $this->post('/staff/content/pages/new', ['key' => ' Phones ', ...pageTexts()])->assertRedirect();
    $page = pageByKey('phones');
    expect($page->group)->toBe('help')
        ->and($page->status)->toBe('active')
        ->and($page->body_en)->toBe("Say the model.\n\n## Photos\n\n- The screen on\n- The box")
        ->and(AuditEntry::query()->where('action', 'catalogue.page.created')->where('actor_id', $staff->id)->sole()->subject_id)->toBe((string) $page->id);

    $this->withHeaders(['Origin' => '', 'Referer' => '', 'X-Locale' => 'ta'])->getJson('/api/v1/pages/phones')
        ->assertOk()->assertJsonPath('data.title', 'தொலைபேசியை விற்றல்');
});

it('changes and retires a help page, but keeps its address and the about page', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));
    $reporting = pageByKey('reporting');

    $this->post("/staff/content/pages/{$reporting->id}", ['key' => 'complaints', ...pageTexts('Reporting'), 'status' => 'retired'])
        ->assertRedirect("/staff/content/pages/{$reporting->id}");
    expect(pageByKey('reporting')->title_en)->toBe('Reporting')
        ->and(pageByKey('reporting')->status)->toBe('retired')
        ->and(AuditEntry::query()->where('action', 'catalogue.page.updated')->sole()->after)->toMatchArray(['title_en' => 'Reporting', 'status' => 'retired']);
    $this->withHeaders(['Origin' => '', 'Referer' => ''])->getJson('/api/v1/pages/reporting')->assertNotFound();

    $about = pageByKey('about');
    $this->post("/staff/content/pages/{$about->id}", [...pageTexts('About us'), 'status' => 'retired']);
    expect(staffErrorsOn("/staff/content/pages/{$about->id}"))->toBe(['status' => 'The about page is linked from the foot of every page, so it cannot be retired.'])
        ->and(pageByKey('about')->title_en)->toBe('About Marketeka');
});

it('changes the safety advice\'s words, with as many checklist items in each language', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));
    $notice = SafetyNotice::query()->where('key', 'electronics')->firstOrFail();
    $texts = [
        'title_en' => 'Phones and gadgets', 'title_si' => (string) $notice->title_si, 'title_ta' => (string) $notice->title_ta,
        'short_en' => $notice->short_en, 'short_si' => 'අලුත් කෙටි උපදෙස.', 'short_ta' => $notice->short_ta,
        'checklist_en' => ['Meet in a busy place.', '', 'Test it.'], 'checklist_si' => ['එක'], 'checklist_ta' => ['ஒன்று', 'இரண்டு'],
    ];

    $this->post("/staff/content/safety/{$notice->id}", $texts);
    expect(staffErrorsOn("/staff/content/safety/{$notice->id}"))->toBe(['checklist_si' => 'Give the same number of checklist items in each language (2 in English).']);

    $this->post("/staff/content/safety/{$notice->id}", [...$texts, 'checklist_si' => ['එක', 'දෙක']])->assertRedirect();
    expect(AuditEntry::query()->where('action', 'catalogue.safety_notice.updated')->sole()->after)->toMatchArray(['title_en' => 'Phones and gadgets', 'checklist_en' => ['Meet in a busy place.', 'Test it.']]);
    $this->withHeaders(['Origin' => '', 'Referer' => '', 'X-Locale' => 'si'])->getJson('/api/v1/safety/electronics')
        ->assertJsonPath('data.short', 'අලුත් කෙටි උපදෙස.')
        ->assertJsonPath('data.checklist', ['එක', 'දෙක']);
});

it('changes a rule\'s words only, with a reason kept in the audit log', function (): void {
    $staff = signInAsStaff(staffMember(StaffRole::ContentManager));
    $rule = RuleCode::query()->where('code', 'C04')->firstOrFail();
    $texts = [
        'title_en' => 'Real photos only', 'title_si' => $rule->title_si, 'title_ta' => $rule->title_ta,
        'explanation_en' => $rule->explanation_en, 'explanation_si' => $rule->explanation_si, 'explanation_ta' => $rule->explanation_ta,
        'fix_hint_en' => $rule->fix_hint_en, 'fix_hint_si' => $rule->fix_hint_si, 'fix_hint_ta' => $rule->fix_hint_ta,
        // Not the editor's to change.
        'decision' => 'remove', 'severity' => 'severe',
    ];

    $this->post("/staff/content/rules/{$rule->id}", $texts);
    expect(staffErrorsOn("/staff/content/rules/{$rule->id}"))->toHaveKey('reason');
    $this->post("/staff/content/rules/{$rule->id}", [...$texts, 'fix_hint_ta' => '', 'reason' => 'Sellers did not understand it.']);
    expect(staffErrorsOn("/staff/content/rules/{$rule->id}"))->toHaveKey('fix_hint_ta');

    $this->post("/staff/content/rules/{$rule->id}", [...$texts, 'reason' => 'Sellers did not understand it.'])->assertRedirect();
    $entry = AuditEntry::query()->where('action', 'catalogue.rule_code.updated')->sole();
    expect($entry->reason)->toBe('Sellers did not understand it.')
        ->and($entry->before)->toBe(['title_en' => 'Photos'])
        ->and($entry->after)->toBe(['title_en' => 'Real photos only'])
        ->and($entry->actor_id)->toBe($staff->id)
        ->and(RuleCode::query()->where('code', 'C04')->value('decision'))->toBe('return');
    $this->withHeaders(['Origin' => '', 'Referer' => ''])->getJson('/api/v1/rules')
        ->assertJsonPath('data.2.rules', fn (array $rules): bool => collect($rules)->firstWhere('code', 'C04')['title'] === 'Real photos only');

    // A rule an ad cannot be fixed for keeps no fix hint, whatever is sent.
    $account = RuleCode::query()->whereNull('fix_hint_en')->firstOrFail();
    $this->post("/staff/content/rules/{$account->id}", [
        'title_en' => $account->title_en, 'title_si' => $account->title_si, 'title_ta' => $account->title_ta,
        'explanation_en' => $account->explanation_en.' More.', 'explanation_si' => $account->explanation_si, 'explanation_ta' => $account->explanation_ta,
        'fix_hint_en' => 'Change it.', 'reason' => 'Clearer for members.',
    ])->assertRedirect();
    expect(RuleCode::query()->findOrFail($account->id)->fix_hint_en)->toBeNull();
});

it('stops the pack overwriting the database once staff have edited the content', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));
    $page = pageByKey('posting');
    $this->post("/staff/content/pages/{$page->id}", [...pageTexts('Posting your ad'), 'status' => 'active'])->assertRedirect();

    expect(Artisan::call('catalogue:import'))->toBe(1)
        ->and(pageByKey('posting')->title_en)->toBe('Posting your ad');
});
