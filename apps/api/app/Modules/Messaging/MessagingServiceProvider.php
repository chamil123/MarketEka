<?php

declare(strict_types=1);

namespace App\Modules\Messaging;

use App\Modules\Messaging\Actions\EloquentContactHistory;
use App\Modules\Messaging\Actions\EloquentConversations;
use App\Modules\Messaging\Actions\EloquentUnreadMessages;
use App\Modules\Messaging\Actions\MessagingHealth;
use App\Modules\Messaging\Actions\MessagingPersonalData;
use App\Modules\Messaging\Actions\MessagingRetention;
use App\Modules\Messaging\Broadcasting\ChatChannel;
use App\Modules\Messaging\Console\ReplyFactsCommand;
use App\Modules\Messaging\Contracts\ContactHistory;
use App\Modules\Messaging\Contracts\Conversations;
use App\Modules\Messaging\Contracts\UnreadMessages;
use App\Shared\Health\HealthFigures;
use App\Shared\Modules\ModuleServiceProvider;
use App\Shared\Privacy\PersonalData;
use App\Shared\Retention\RetentionTask;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Broadcast;

/**
 * Contacting sellers: showing a number one tap at a time with its log (K-4-03), and chat between
 * a buyer and a seller (K-4-01), delivered live on each member's private channel when Reverb is
 * on, and blocks between members (K-4-07). Reveals older than 12 months are deleted daily (11 §7).
 * Every night, how each seller answers buyers is computed for their trust facts (K-4-09).
 */
final class MessagingServiceProvider extends ModuleServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        UnreadMessages::class => EloquentUnreadMessages::class,
        Conversations::class => EloquentConversations::class,
        ContactHistory::class => EloquentContactHistory::class,
    ];

    public function register(): void
    {
        // Conversations, numbers seen and blocks in a member's copy and at erasure (K-4-18).
        $this->app->tag([MessagingPersonalData::class], PersonalData::TAG);
        $this->app->tag([MessagingRetention::class], RetentionTask::TAG);
        $this->app->tag([MessagingHealth::class], HealthFigures::TAG);
    }

    public function boot(): void
    {
        parent::boot();

        Broadcast::channel(ChatChannel::PATTERN, ChatChannel::class);

        if ($this->app->runningInConsole()) {
            $this->commands([ReplyFactsCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command('messaging:reply-facts')->dailyAt('02:45')->withoutOverlapping();
        });
    }
}
