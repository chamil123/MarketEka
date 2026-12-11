<?php

declare(strict_types=1);

namespace App\Shared\Messaging;

/**
 * Sends messages and logs every one (K-1-24, 10 §12). Implemented by the Notifications module,
 * which owns the channels and the outbound log; any module may send through this interface, so
 * Identity can send a sign-in code without depending on Notifications.
 *
 * Notices to members about their ads and account (K-2-22) are the Notifications module's own: it
 * listens to the other modules' events, keeps them in the notification centre, and sends them
 * through this interface by email, SMS or web push (K-4-13). Choosing channels from preferences, quiet hours and
 * cost comes with K-4-14. send() is for messages whose channel the caller chooses, such as
 * one-time codes (WhatsApp first, SMS fallback).
 */
interface Notifier
{
    /** Sends the message now. Never throws for a delivery problem: the Delivery says what happened. */
    public function send(OutboundMessage $message): Delivery;
}
