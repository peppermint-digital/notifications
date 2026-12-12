<?php

namespace Peppermint\Notifications\Push;

use Illuminate\Support\Facades\Log;
use Peppermint\Notifications\Events\NotificationCreated;

/**
 * Reicht eine neue Meldung an den Treiber des Produkts ({@see PushTreiber}).
 *
 * ## Warum hier NICHT nach der Matrix gefiltert wird
 *
 * Mit gebundenem Treiber entscheidet das Produkt, ob gepusht wird
 * (Keeper-Entscheidung 12.12.2026). AI Brain pusht bei jeder Stufe ausser
 * „aus" und riegelt stillgelegte Nutzer ab; die Paketregel von
 * {@see PushVersand} („nur instant") wuerde dort Pushes wegnehmen. Der Treiber
 * fragt die Matrix also selbst — ueber denselben PreferenceResolver.
 *
 * Was das Paket weiter festlegt: nur eine NEUE Meldung (eine fortgeschriebene
 * Sammelmeldung klingelt nicht noch einmal) und nur mit Empfaenger.
 *
 * Ohne gebundenen Treiber tut der Horcher nichts. Fail-open: Dass der Versand
 * nicht eingereiht werden kann, darf den Vorgang nicht abbrechen.
 */
class PushUeberTreiber
{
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

        if ($meldung->field('user_id') === null) {
            return;
        }

        try {
            SendePushUeberTreiber::dispatch($meldung->getKey());
        } catch (\Throwable $fehler) {
            Log::warning('Push ueber den Produkt-Treiber nicht eingereiht.', ['error' => $fehler->getMessage()]);
        }
    }
}
