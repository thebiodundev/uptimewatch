<?php

namespace App\Services\Notifications;

interface TelegramClient
{
    public function sendHtmlMessage(string $chatId, string $htmlMessage): TelegramDeliveryResult;
}
