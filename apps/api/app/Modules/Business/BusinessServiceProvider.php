<?php

declare(strict_types=1);

namespace App\Modules\Business;

use App\Modules\Business\Actions\BusinessPersonalData;
use App\Modules\Business\Actions\EloquentBusinesses;
use App\Modules\Business\Contracts\Businesses;
use App\Modules\Business\Listeners\RecordVerificationOutcome;
use App\Modules\Identity\Events\BusinessVerificationChanged;
use App\Shared\Modules\ModuleServiceProvider;
use App\Shared\Privacy\PersonalData;
use Illuminate\Support\Facades\Event;

/**
 * Business accounts (R2, Phase 5): a member's business and its verification (K-5-01); the shop
 * page, team members and dealer tools follow (K-5-02 to K-5-08).
 */
final class BusinessServiceProvider extends ModuleServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        Businesses::class => EloquentBusinesses::class,
    ];

    public function register(): void
    {
        $this->app->tag([BusinessPersonalData::class], PersonalData::TAG);
    }

    public function boot(): void
    {
        parent::boot();

        Event::listen(BusinessVerificationChanged::class, RecordVerificationOutcome::class);
    }
}
