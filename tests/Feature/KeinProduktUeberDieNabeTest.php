<?php

/*
 * Andere PRODUKTE werden nicht mehr ueber AI Brain abgefragt (pm #11321).
 *
 * Bastian, 10.12.2026: „die tools sollen doch aber untereinander jetzt wieder
 * direkt kommunizieren". Was mit der Nabe selbst spricht (`AiBrain::call()`),
 * bleibt — gesperrt sind nur die drei Gateway-Aufrufe der Bruecke. Gelesen wird
 * der ganze Quelltext, auch Kommentare: Ein Verweis auf einen Weg, den es nicht
 * mehr gibt, schickt den naechsten Leser genau dorthin.
 */
it('ruft die Gateway-API der Bruecke nirgends auf', function (): void {
    $gelesen = 0;
    $treffer = [];

    foreach (['src', 'config', 'resources'] as $ordner) {
        $wurzel = dirname(__DIR__, 2).'/'.$ordner;

        if (! is_dir($wurzel)) {
            continue;
        }

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($wurzel, FilesystemIterator::SKIP_DOTS)) as $datei) {
            $gelesen++;

            if (preg_match('/\b(gateway|providers|anbieterMitGrund)\(/', (string) file_get_contents($datei->getPathname()))) {
                $treffer[] = substr($datei->getPathname(), strlen(dirname(__DIR__, 2)) + 1);
            }
        }
    }

    // Die Untergrenze: Ein Waechter, der nichts liest, ist immer gruen.
    expect($gelesen)->toBeGreaterThan(10)
        ->and($treffer)->toBe([]);
});

// --- Und dasselbe am Verhalten -------------------------------------------

use Peppermint\AiBrainBridge\AiBrainManager;
use Peppermint\AiBrainBridge\Facades\AiBrain;
use Peppermint\Notifications\Feed\BridgeRemoteSource;
use Peppermint\Notifications\Feed\FremdeMeldungen;
use Peppermint\Notifications\Support\Bruecke;

/** Eine eingerichtete Bruecke, die jeden Gateway-Aufruf laut abweist. */
function nurHub(): object
{
    $hub = new class
    {
        public array $aufrufe = [];

        public function call(string $werkzeug, array $argumente = []): array
        {
            $this->aufrufe[] = $werkzeug;

            return ['items' => [['id' => '7', 'title' => 'Aus der Nabe']], 'unread_count' => 1];
        }

        public function __call(string $name, array $argumente): never
        {
            throw new LogicException("Produkt-Abfrage ueber den Hub: {$name}()");
        }
    };

    app()->instance(AiBrainManager::class, $hub);
    Bruecke::vergessen();
    AiBrain::swap($hub);

    return $hub;
}

afterEach(fn () => Bruecke::vergessen());

it('nennt den Hub als einzigen Anbieter und zeigt seine Meldungen weiter', function (): void {
    $hub = nurHub();
    $quelle = new BridgeRemoteSource;

    expect(array_column($quelle->anbieter(), 'slug'))->toBe(['ai-brain']);

    $antwort = (new FremdeMeldungen($quelle))->holen('ich@beispiel.test');

    expect($antwort['items'])->toHaveCount(1)
        ->and($hub->aufrufe)->toBe(['list-notifications-tool']);
});

it('weist ein anderes System laut ab, statt leer zu antworten', function (): void {
    $hub = nurHub();

    expect(fn () => (new BridgeRemoteSource)->holen('peppermint-crm', 'ich@beispiel.test', 5))
        ->toThrow(RuntimeException::class, 'peppermint-crm')
        ->and($hub->aufrufe)->toBe([]);
});
