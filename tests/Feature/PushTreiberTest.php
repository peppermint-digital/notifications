<?php

use Illuminate\Support\Facades\Queue;
use Peppermint\Notifications\Delivery\Notifier;
use Peppermint\Notifications\Models\Notification;
use Peppermint\Notifications\Preferences\Channel;
use Peppermint\Notifications\Preferences\Level;
use Peppermint\Notifications\Preferences\PreferenceResolver;
use Peppermint\Notifications\Push\PushTreiber;
use Peppermint\Notifications\Push\SendePush;
use Peppermint\Notifications\Tests\Support\User;

/*
| Push ueber den Treiber des Produkts (vw-paket, 12.12.2026, Bug #1081).
|
| AI Brain pusht ueber seinen eigenen WebPushService: eigene Abo-Tabelle mit
| anderen Spalten (p256dh/auth), eigene VAPID-Schluessel, aesgcm, und ein
| Riegel fuer stillgelegte Nutzer. Der eigene Versand des Pakets (`local`)
| passt dazu nicht. Gemessen: Eine Erinnerung ueber den geteilten Weg kam
| dort ohne Push an.
|
| Ein Produkt bindet deshalb einen PushTreiber. Das Paket entscheidet nach
| der Matrix der Person, OB gepusht wird, und der Treiber, WIE.
*/

class AufgezeichneterTreiber implements PushTreiber
{
    /** @var array<int, array{meldung: Notification, nutzlast: array<string, mixed>}> */
    public array $gesendet = [];

    public function senden(Notification $meldung, array $nutzlast): void
    {
        $this->gesendet[] = ['meldung' => $meldung, 'nutzlast' => $nutzlast];
    }
}

beforeEach(function (): void {
    // So steht AI Brain: Nabe lokal, kein push.driver — also `none`.
    config()->set('notifications.hub', 'local');
    config()->set('notifications.push.driver', null);
    config()->set('app.url', 'https://brain.beispiel.test');

    $this->ich = User::create(['name' => 'Ich', 'email' => 'ich@beispiel.test']);
    $this->treiber = new AufgezeichneterTreiber;
});

function treiberBinden(PushTreiber $treiber): void
{
    app()->instance(PushTreiber::class, $treiber);
}

it('reicht eine neue Meldung an den gebundenen Treiber', function (): void {
    treiberBinden($this->treiber);

    $meldung = app(Notifier::class)->send(
        to: $this->ich,
        type: 'task.assigned',
        title: 'Erinnerung',
        message: 'Angebot Meier — von Bastian',
        link: '/tasks/7',
    );

    expect($this->treiber->gesendet)->toHaveCount(1);
    expect($this->treiber->gesendet[0]['meldung']->getKey())->toBe($meldung->getKey());
    expect($this->treiber->gesendet[0]['nutzlast'])->toMatchArray([
        'title' => 'Erinnerung',
        'body' => 'Angebot Meier — von Bastian',
        'url' => 'https://brain.beispiel.test/tasks/7',
    ]);
});

it('ueberlaesst die Entscheidung dem Treiber, auch wenn Push abgeschaltet ist', function (): void {
    // Keeper, 12.12.2026: Mit gebundenem Treiber entscheidet das Produkt, ob
    // gepusht wird (AI Brain: Stufe != off, stillgelegte Nutzer). Das Paket
    // filtert nicht vor; der Treiber bekommt jede neue Meldung.
    treiberBinden($this->treiber);
    app(PreferenceResolver::class)->set($this->ich, 'task.assigned', [Channel::Push->value => Level::Off]);

    app(Notifier::class)->send(to: $this->ich, type: 'task.assigned', title: 'Aufgabe');

    expect($this->treiber->gesendet)->toHaveCount(1);
});

it('pusht eine fortgeschriebene Sammelmeldung nicht ein zweites Mal', function (): void {
    treiberBinden($this->treiber);
    $notifier = app(Notifier::class);

    $notifier->rolling(to: $this->ich, type: 'chat.message', title: 'Chat', message: fn (int $n): string => "{$n} neue");
    $notifier->rolling(to: $this->ich, type: 'chat.message', title: 'Chat', message: fn (int $n): string => "{$n} neue");

    expect($this->treiber->gesendet)->toHaveCount(1);
});

it('laesst die Meldung stehen, wenn der Treiber scheitert', function (): void {
    treiberBinden(new class implements PushTreiber
    {
        public function senden(Notification $meldung, array $nutzlast): void
        {
            throw new RuntimeException('Push-Dienst antwortet nicht');
        }
    });

    $meldung = app(Notifier::class)->send(to: $this->ich, type: 'task.assigned', title: 'Aufgabe');

    expect($meldung)->not->toBeNull();
    expect(Notification::query()->count())->toBe(1);
});

it('geht ueber die Warteschlange, nicht im Ereignis', function (): void {
    Queue::fake();
    treiberBinden($this->treiber);

    app(Notifier::class)->send(to: $this->ich, type: 'task.assigned', title: 'Aufgabe');

    Queue::assertPushed(Peppermint\Notifications\Push\SendePushUeberTreiber::class, 1);
    expect($this->treiber->gesendet)->toBe([]);
});

it('tut ohne Bindung nichts — wie bisher', function (): void {
    Queue::fake();

    app(Notifier::class)->send(to: $this->ich, type: 'task.assigned', title: 'Aufgabe');

    Queue::assertNothingPushed();
});

it('ersetzt im Betrieb local den eigenen Versand, statt doppelt zu pushen', function (): void {
    Queue::fake();
    config()->set('notifications.push.driver', 'local');
    config()->set('notifications.push.public_key', 'oeffentlich');
    config()->set('notifications.push.private_key', 'privat');
    // Was der Provider im Betrieb `local` zusaetzlich einhaengt. Nicht den
    // ganzen Provider neu hochfahren: Der Treiber-Horcher hinge dann zweimal.
    Illuminate\Support\Facades\Event::listen(
        Peppermint\Notifications\Events\NotificationCreated::class,
        [Peppermint\Notifications\Push\PushVersand::class, 'handle'],
    );
    treiberBinden($this->treiber);

    app(Notifier::class)->send(to: $this->ich, type: 'task.assigned', title: 'Aufgabe');

    Queue::assertNotPushed(SendePush::class);
    Queue::assertPushed(Peppermint\Notifications\Push\SendePushUeberTreiber::class, 1);
});

it('reicht auch bei Stufe „Zusammenfassung" an den Treiber — die Paketregel „nur sofort" gilt hier nicht', function (): void {
    // AI Brain pusht heute bei jeder Stufe ausser „aus". Filterte das Paket
    // vorher mit seiner eigenen Regel, fielen dort Pushes weg.
    treiberBinden($this->treiber);
    app(PreferenceResolver::class)->set($this->ich, 'task.assigned', [Channel::Push->value => Level::Digest]);

    app(Notifier::class)->send(to: $this->ich, type: 'task.assigned', title: 'Aufgabe');

    expect($this->treiber->gesendet)->toHaveCount(1);
});
