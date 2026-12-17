<?php

declare(strict_types=1);

namespace App\Shared\Limits;

use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter as RateLimiterFacade;
use InvalidArgumentException;

/**
 * The rate-limit framework (K-1-15, 12 §1.5): named limits from config/limits.php, counted in the
 * cache store, refused with TooManyAttempts.
 *
 *     $limits->hit('phone_reveal', $request);             // counts one; throws when over the limit
 *     $limits->hit('staff_sign_in', $request, $email);    // counted per email and address
 *     $limits->clear('staff_sign_in', $request, $email);  // after a success
 *
 * Routes use the same limits as middleware: `throttle:form_check` (registered at boot).
 */
final class Limits
{
    public function __construct(private readonly RateLimiter $limiter) {}

    /**
     * Counts one attempt against every rule of the limit.
     *
     * @throws TooManyAttempts when a rule is already at its maximum (nothing is counted then)
     */
    public function hit(string $name, Request $request, ?string $subject = null): void
    {
        $this->check($name, $request, $subject);

        foreach (self::rules($name) as $index => $rule) {
            $this->limiter->hit(self::key($name, $index, $rule['by'], $request, $subject), $rule['per']);
        }
    }

    /**
     * Counts one attempt first, then refuses when that went over a rule's maximum. Parallel
     * requests each take their own count, so a burst cannot all pass a check made before any of
     * them counted (security review, 9 Dec 2026). Use it before work that must not run more often
     * than the limit (sending a code, comparing a code); successes count too.
     *
     * @throws TooManyAttempts
     */
    public function take(string $name, Request $request, ?string $subject = null): void
    {
        $this->check($name, $request, $subject);

        $wait = 0;
        foreach (self::rules($name) as $index => $rule) {
            $key = self::key($name, $index, $rule['by'], $request, $subject);
            if ($this->limiter->hit($key, $rule['per']) > $rule['max']) {
                $wait = max($wait, $this->limiter->availableIn($key));
            }
        }

        if ($wait > 0) {
            throw new TooManyAttempts($name, $wait);
        }
    }

    /**
     * Refuses when a rule is at its maximum, without counting.
     *
     * @throws TooManyAttempts
     */
    public function check(string $name, Request $request, ?string $subject = null): void
    {
        $wait = 0;
        foreach (self::rules($name) as $index => $rule) {
            $key = self::key($name, $index, $rule['by'], $request, $subject);
            if ($this->limiter->tooManyAttempts($key, $rule['max'])) {
                $wait = max($wait, $this->limiter->availableIn($key));
            }
        }

        if ($wait > 0) {
            throw new TooManyAttempts($name, $wait);
        }
    }

    /** Forgets the attempts counted by subject (a sign-in that succeeded); address-wide rules keep counting. */
    public function clear(string $name, Request $request, ?string $subject = null): void
    {
        foreach (self::rules($name) as $index => $rule) {
            if (in_array('subject', (array) $rule['by'], true)) {
                $this->limiter->clear(self::key($name, $index, $rule['by'], $request, $subject));
            }
        }
    }

    /** Attempts left before the tightest rule refuses. */
    public function remaining(string $name, Request $request, ?string $subject = null): int
    {
        $left = PHP_INT_MAX;
        foreach (self::rules($name) as $index => $rule) {
            $left = min($left, $this->limiter->remaining(self::key($name, $index, $rule['by'], $request, $subject), $rule['max']));
        }

        return $left;
    }

    /**
     * Makes every named limit available to Laravel's throttle middleware (`throttle:<name>`),
     * refusing with the same TooManyAttempts.
     */
    public static function register(): void
    {
        /** @var array<string, mixed> $limits */
        $limits = config('limits.limits', []);

        foreach (array_keys($limits) as $name) {
            RateLimiterFacade::for($name, static function (Request $request) use ($name): Limit|array {
                if (self::fromWebsite($request)) {
                    return Limit::none();
                }
                $limits = [];
                foreach (self::rules($name) as $index => $rule) {
                    $limits[] = (new Limit(self::key($name, $index, $rule['by'], $request, null), $rule['max'], $rule['per']))
                        ->response(static function (Request $request, array $headers) use ($name): never {
                            throw new TooManyAttempts($name, (int) ($headers['Retry-After'] ?? 60));
                        });
                }

                return $limits;
            });
        }
    }

    /**
     * A call from the website's own server, by its key (config `limits.website_key`, header
     * X-Site-Key): its shared, cached reads serve every visitor from one address, so the throttle
     * middleware does not count them. Limits counted in code (codes, showing a number) still apply.
     */
    public static function fromWebsite(Request $request): bool
    {
        $key = (string) config('limits.website_key');
        $sent = $request->header('X-Site-Key');

        return strlen($key) >= 32 && is_string($sent) && hash_equals($key, $sent);
    }

    /** The message for a refusal: the limit's own sentence, then when to try again. */
    public static function message(string $name, int $seconds, ?string $locale = null): string
    {
        $reason = __("limits.{$name}", [], $locale);
        if ($reason === "limits.{$name}") {
            $reason = __('limits.default', [], $locale);
        }

        // The unit is chosen after rounding up, so 3,599 seconds read "one hour", not "60 minutes".
        $minutes = (int) ceil($seconds / 60);
        $hours = (int) ceil($seconds / 3600);
        [$unit, $count] = match (true) {
            $seconds < 60 => ['seconds', max(1, $seconds)],
            $minutes < 60 => ['minutes', $minutes],
            $hours < 24 => ['hours', $hours],
            default => ['days', (int) ceil($seconds / 86_400)],
        };

        return $reason.' '.trans_choice("limits.wait.{$unit}", $count, ['count' => $count], $locale);
    }

    /**
     * @return list<array{max: int, per: int, by: string|list<string>}>
     */
    private static function rules(string $name): array
    {
        $rules = config("limits.limits.{$name}");
        if (! is_array($rules) || $rules === []) {
            throw new InvalidArgumentException("No limit named [{$name}] in config/limits.php");
        }

        return array_values(array_map(static fn (array $rule): array => [
            'max' => (int) $rule['max'],
            'per' => (int) $rule['per'],
            'by' => $rule['by'],
        ], $rules));
    }

    /**
     * @param  string|list<string>  $by
     */
    private static function key(string $name, int $index, string|array $by, Request $request, ?string $subject): string
    {
        $parts = [];
        foreach ((array) $by as $dimension) {
            $parts[] = match ($dimension) {
                'ip' => 'ip:'.$request->ip(),
                'user' => ($id = Auth::id()) !== null ? 'user:'.Auth::getDefaultDriver().':'.$id : 'ip:'.$request->ip(),
                'subject' => 'subject:'.($subject === null ? 'ip:'.$request->ip() : mb_strtolower(trim($subject))),
                default => throw new InvalidArgumentException("Limit [{$name}] counts by unknown [{$dimension}]"),
            };
        }

        return "limit:{$name}:{$index}:".hash('xxh128', implode('|', $parts));
    }
}
