<?php

namespace Peppermint\Notifications\Feed;

use Peppermint\Notifications\Support\Bruecke;
use RuntimeException;

/**
 * Der Weg eines PRODUKTS: ueber die Bruecke zum Hub — und nicht weiter.
 *
 * Andere PRODUKTE werden seit dem 11.12.2026 nicht mehr ueber den Hub
 * abgefragt (pm #11321): Produkte reden direkt miteinander. Was bleibt, sind
 * die Meldungen, die AI Brain selbst fuehrt.
 *
 * Die Gegenseite — AI Brain selbst — bindet eine eigene Umsetzung, weil es
 * die Bruecke nicht hat. Siehe {@see RemoteSource}.
 */
class BridgeRemoteSource implements RemoteSource
{
    private const BRUECKE = Bruecke::FACADE;

    /** Der Hub selbst — der einzige, der hier antwortet. */
    private const HUB_SLUG = 'ai-brain';

    public function anbieter(): array
    {
        if (! Bruecke::verfuegbar()) {
            // Ohne Bruecke gibt es keine anderen Systeme. Der Einzelbetrieb
            // ist kein Fehlerfall, sondern der zweite zugesicherte Zustand.
            return [];
        }

        return [$this->hub()];
    }

    /**
     * Die Nabe als Anbieterzeile — von Hand, weil sie in keinem
     * Verzeichnis steht (siehe Klassenkopf).
     *
     * ## Warum `url` dazugehoert (#1151)
     *
     * {@see FremdeMeldungen} macht damit einen noch relativen Verweis
     * absolut. Fehlte sie hier, lieferte der Hub weiter relative Verweise —
     * und `/bugs/1122` meint in diesem Produkt nichts.
     *
     * Die Adresse steht in der eigenen Konfiguration: Es ist die, mit der
     * dieses Produkt AI Brain ohnehin anspricht.
     *
     * @return array{slug: string, key: string, label: string, url: string|null}
     */
    private function hub(): array
    {
        $adresse = trim((string) config('ai-brain-bridge.base_url'));

        return [
            'slug' => self::HUB_SLUG,
            'key' => self::HUB_SLUG,
            'label' => 'AI Brain',
            'url' => $adresse === '' ? null : $adresse,
        ];
    }

    public function holen(string $slug, string $adresse, int $grenze): array
    {
        if ($slug !== self::HUB_SLUG) {
            // Laut statt leer: Eine leere Liste laese sich als „dort ist
            // nichts", und das waere eine Behauptung.
            throw new RuntimeException("„{$slug}\" wird nicht ueber AI Brain abgefragt — hier antwortet nur der Hub selbst.");
        }

        return Auspacken::antwort(
            (self::BRUECKE)::call('list-notifications-tool', $this->mitTypen($slug, ['limit' => $grenze])),
        );
    }

    /**
     * Die gezeigten Arten des anderen Systems mitgeben (pm #10227).
     *
     * Dieselbe Einstellung wie im Posteingang (`inbox.fremde_typen`), damit
     * Meldungsseite, Zahl im Kopf und Posteingang dasselbe zeigen. Eine
     * eigene Angabe unter `notifications.fremde_typen` geht vor.
     *
     * @param  array<string, mixed>  $argumente
     * @return array<string, mixed>
     */
    private function mitTypen(string $slug, array $argumente): array
    {
        $typen = ((array) (config('notifications.fremde_typen') ?? config('inbox.fremde_typen', [])))[$slug] ?? null;

        if (is_array($typen)) {
            $argumente['types'] = array_values(array_map('strval', $typen));
        }

        return $argumente;
    }
}
