<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/**
 * The five figures of one or more ads over some days (K-4-16, K-5-08): views, numbers shown,
 * WhatsApp opened, chats started, and saves less removals (never below none). A contact is a number
 * shown, a WhatsApp opened or a chat: a buyer reaching the seller.
 */
final readonly class FigureCounts
{
    public function __construct(
        public int $views = 0,
        public int $reveals = 0,
        public int $whatsapp = 0,
        public int $chats = 0,
        public int $saves = 0,
    ) {}

    public function contacts(): int
    {
        return $this->reveals + $this->whatsapp + $this->chats;
    }

    /** @return array{views: int, reveals: int, whatsapp: int, chats: int, saves: int, contacts: int} */
    public function toArray(): array
    {
        return [
            'views' => $this->views,
            'reveals' => $this->reveals,
            'whatsapp' => $this->whatsapp,
            'chats' => $this->chats,
            'saves' => $this->saves,
            'contacts' => $this->contacts(),
        ];
    }
}
