<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

use App\Shared\I18n\Locale;

/** One chat safety warning of the policy pack (K-4-05). */
final readonly class ChatWarningData
{
    /**
     * @param  array{en: string, si: string, ta: string}  $texts
     * @param  list<array{lang: string, term: string}>  $terms  the trigger words, for ChatWarningDetect::Terms
     */
    public function __construct(
        public string $key,
        public ChatWarningAudience $shownTo,
        public ChatWarningDetect $detect,
        public array $texts,
        public array $terms,
    ) {}

    public function text(Locale $locale): string
    {
        return $this->texts[$locale->value];
    }
}
