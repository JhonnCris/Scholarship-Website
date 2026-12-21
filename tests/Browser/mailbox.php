<?php

use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;

// Loaded only by the loopback Playwright process. Nothing is served over HTTP.
Event::listen(MessageSent::class, function (MessageSent $event) {
    $mail = $event->message;
    $recipient = $mail->getTo()[0]->getAddress();
    if (preg_match('/^browser-[a-f0-9]{32}@example\.test$/D', $recipient)
        && preg_match('~href="(http://127\.0\.0\.1:8123/(?:email/verify|reset-password)/[^"]+)"~', $mail->getHtmlBody(), $match)) {
        file_put_contents(storage_path('framework/testing/'.$recipient), html_entity_decode($match[1]), LOCK_EX);
    }
});
