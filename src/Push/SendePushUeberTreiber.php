<?php

namespace Peppermint\Notifications\Push;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Peppermint\Notifications\Models\Notification;

/**
 * Eine Meldung ueber den Treiber des Produkts pushen ({@see PushTreiber}).
 *
 * Ein Fehlschlag wird vermerkt und nicht wiederholt, wie bei
 * {@see SendePush}: Die Meldung steht in der Glocke, und ein zweiter Versuch
 * Minuten spaeter waere ein verspaeteter Ton.
 */
class SendePushUeberTreiber implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int|string $notificationId) {}

    public function handle(): void
    {
        if (! PushUeberTreiber::gebunden()) {
            return;
        }

        $meldung = Notification::query()->find($this->notificationId);

        if ($meldung === null) {
            return;
        }

        try {
            app(PushTreiber::class)->senden($meldung, PushNutzlast::aus($meldung));
        } catch (\Throwable $fehler) {
            Log::warning('Push ueber den Produkt-Treiber gescheitert.', [
                'notification' => $meldung->getKey(),
                'error' => $fehler->getMessage(),
            ]);
        }
    }
}
