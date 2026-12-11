<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\LegalDocumentKind;
use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Models\LegalDocument;
use App\Shared\Audit\AuditEntry;
use Inertia\Testing\AssertableInertia as Page;

/**
 * The terms of use and the privacy notice in the back office (K-1-13): content managers draft a
 * version, change it while it is a draft, and publish it with a reason. A published version never
 * changes; a later version must say what changed, in every language.
 */
function legalText(string $word = 'Terms', bool $summary = false): array
{
    $text = [];
    foreach (['en' => $word, 'si' => 'නියම', 'ta' => 'விதிமுறைகள்'] as $locale => $title) {
        $text["title_{$locale}"] = $title;
        $text["body_{$locale}"] = "{$title}\n\nThe first rule.";
        $text["summary_{$locale}"] = $summary ? "What changed ({$locale})" : '';
    }

    return $text;
}

it('is open to content managers', function (): void {
    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->get('/staff/legal')->assertForbidden();

    signInAsStaff(staffMember(StaffRole::ContentManager));
    $this->get('/staff/legal')->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('legal/Index')
        ->where('create.0.url', '/staff/legal/new/terms')
        ->where('documents.total', 0));
});

it('drafts, saves and publishes a first version, with a reason, and audits each step', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));

    $this->get('/staff/legal/new/terms')->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('legal/Form')->where('document', null)->where('version', 1)->where('values.title_en', ''));
    $this->post('/staff/legal/new/terms', legalText())->assertRedirect();
    $document = LegalDocument::query()->sole();
    expect($document->version)->toBe(1)->and($document->status)->toBe('draft');

    $this->post("/staff/legal/{$document->id}", legalText('Terms of use'))->assertRedirect("/staff/legal/{$document->id}");
    expect($document->fresh()?->title_en)->toBe('Terms of use');

    $this->post("/staff/legal/{$document->id}/publish", ['reason' => '']);
    expect(staffErrorsOn("/staff/legal/{$document->id}"))->toHaveKey('reason');
    $this->post("/staff/legal/{$document->id}/publish", ['reason' => 'Approved by the owner'])->assertRedirect();
    expect($document->fresh()?->status)->toBe('published');

    $this->get("/staff/legal/{$document->id}")->assertInertia(fn (Page $page) => $page
        ->where('document.status', 'published')
        ->where('document.acceptances', 'No member has accepted it yet.'));
    expect(AuditEntry::query()->where('subject_type', 'legal_document')->orderBy('id')->pluck('action')->all())
        ->toBe(['identity.legal.drafted', 'identity.legal.updated', 'identity.legal.published'])
        ->and(AuditEntry::query()->where('action', 'identity.legal.published')->sole()->reason)->toBe('Approved by the owner');
});

it('never changes a published version', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));
    $this->post('/staff/legal/new/privacy', legalText('Privacy'));
    $document = LegalDocument::query()->sole();
    $this->post("/staff/legal/{$document->id}/publish", ['reason' => 'Approved by the owner']);

    $this->post("/staff/legal/{$document->id}", legalText('Changed'));
    expect(staffErrorsOn("/staff/legal/{$document->id}"))->toBe(['status' => 'This version is published and cannot change. Draft a new version.']);
    expect($document->fresh()?->title_en)->toBe('Privacy')
        ->and(fn () => $document->fresh()?->forceFill(['title_en' => 'Changed'])->save())->toThrow(LogicException::class)
        ->and(fn () => $document->fresh()?->delete())->toThrow(LogicException::class);
});

it('starts a new version from the last one, one draft at a time, and asks what changed', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));
    $this->post('/staff/legal/new/terms', legalText());
    $first = LegalDocument::query()->sole();
    $this->post("/staff/legal/{$first->id}/publish", ['reason' => 'Approved by the owner']);

    $this->get('/staff/legal/new/terms')->assertInertia(fn (Page $page) => $page
        ->where('version', 2)->where('values.title_en', 'Terms')->where('values.summary_en', ''));
    $this->post('/staff/legal/new/terms', legalText())->assertRedirect();
    $second = LegalDocument::query()->where('version', 2)->sole();

    // A second draft waits: the "new version" page opens it instead.
    $this->get('/staff/legal/new/terms')->assertRedirect("/staff/legal/{$second->id}");
    $this->post('/staff/legal/new/terms', legalText());
    expect(staffErrorsOn("/staff/legal/{$second->id}"))->toHaveKey('kind');

    $this->post("/staff/legal/{$second->id}/publish", ['reason' => 'Approved by the owner']);
    expect(array_keys(staffErrorsOn("/staff/legal/{$second->id}")))->toBe(['summary_en', 'summary_si', 'summary_ta']);
    $this->post("/staff/legal/{$second->id}", legalText(summary: true));
    $this->post("/staff/legal/{$second->id}/publish", ['reason' => 'Approved by the owner']);
    expect(LegalDocument::current(LegalDocumentKind::Terms)?->version)->toBe(2);
});

it('says what is missing in every language', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));

    $this->post('/staff/legal/new/terms', [...legalText(), 'body_ta' => '']);
    expect(staffErrorsOn('/staff/legal/new/terms'))->toBe(['body_ta' => 'The text (Tamil) field is required.'])
        ->and(LegalDocument::query()->count())->toBe(0);
});
