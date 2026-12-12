<?php

namespace Peppermint\Notifications\Push;

use Peppermint\Notifications\Models\Notification;

/**
 * Push ueber den Weg des Produkts.
 *
 * Das Paket kennt drei Betriebe ({@see PushBetrieb}): `hub`, `local`, `none`.
 * AI Brain passt in keinen davon. Es pusht seit Mai 2026 selbst, ueber seine
 * gewachsene Abo-Tabelle (Spalten `p256dh`/`auth`, nicht `public_key`/
 * `auth_token`), seine VAPID-Schluessel aus `services.webpush`, mit `aesgcm`,
 * und mit einem Riegel fuer stillgelegte Nutzer. Der eigene Versand des
 * Pakets wuerde dort die Schluessel als leer lesen. Gemessen am 11.12.2026:
 * Eine Erinnerung ueber den geteilten Weg kam in AI Brain ohne Push an.
 *
 * ## Wer was entscheidet
 *
 * OB gepusht wird, entscheidet das Paket: nach der Einstellung der Person fuer
 * den Weg Push, dieselbe Matrix wie im Betrieb `local`, und nur fuer eine NEUE
 * Meldung (eine fortgeschriebene Sammelmeldung klingelt nicht noch einmal).
 * WIE gepusht wird, entscheidet der Treiber: Abos, Schluessel, Transport.
 *
 * ## Binden
 *
 * Ein Produkt bindet eine Umsetzung im Container. Ohne Bindung bleibt alles
 * wie bisher. Mit Bindung ersetzt der Treiber den eigenen Versand auch im
 * Betrieb `local` — zwei Wege fuer dieselbe Meldung waeren zwei Toene.
 *
 * Aufgerufen wird er in der Warteschlange ({@see SendePushUeberTreiber}),
 * nie im Ereignis: Ein Push-Dienst antwortet in Sekunden oder gar nicht.
 */
interface PushTreiber
{
    /**
     * @param  array<string, mixed>  $nutzlast  Was der Service Worker bekommt,
     *         wie {@see PushNutzlast::aus()} es baut. Der Treiber darf sie
     *         ergaenzen; die Meldung selbst liegt fuer alles Weitere bei.
     */
    public function senden(Notification $meldung, array $nutzlast): void;
}
