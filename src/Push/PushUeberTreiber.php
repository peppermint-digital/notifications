<?php

namespace Peppermint\Notifications\Push;

use Illuminate\Support\Facades\Log;
use Peppermint\Notifications\Events\NotificationCreated;
use Peppermint\Notifications\Preferences\Channel;
use Peppermint\Notifications\Preferences\Level;
use Peppermint\Notifications\Preferences\PreferenceResolver;

/**
 * Entscheidet, ob eine neue Meldung ueber den Treiber des Produkts gepusht
 * wird ({@see PushTreiber}).
 *
 * Dieselbe Regel wie {@see PushVersand}: Einstellung der Person fuer Push,
 * nur bei `instant`. Ohne gebundenen Treiber tut der Horcher nichts.
 *
 * Fail-open: Dass der Versand nicht eingereiht werden kann, darf den Vorgang
 * nicht abbrechen, der die Meldung ausgeloest hat.
 */
class PushUeberTreiber
{
    public function __construct(private readonly PreferenceResolver $einstellungen) {}

    public static function gebunden(): bool
    {
        return app()->bound(PushTreiber::class);
    }

    public function handle(NotificationCreated $ereignis): void
    {
        if (! self::gebunden()) {
            return;
        }

        $meldung = $ereignis->notification;
        $person = $meldung->field('user_id');

        if ($person === null) {
            return;
        }

        try {
            if ($this->einstellungen->level($person, (string) $meldung->field('type'), Channel::Push) !== Level::Instant) {
                return;
            }

            SendePushUeberTreiber::dispatch($meldung->getKey());
        } catch (\Throwable $fehler) {
            Log::warning('Push ueber den Produkt-Treiber nicht eingereiht.', ['error' => $fehler->getMessage()]);
        }
    }
}
