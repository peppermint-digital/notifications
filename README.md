# peppermint/notifications

Benachrichtigungs-Kern für Laravel. Eine Meldung je Person, ein Vokabular je
Produkt, Zustellung über Glocke und Web-Push — zentral über AI Brain oder für
sich allein.

Dazu `@peppermint-digital/notifications` aus demselben Repository: die
Oberfläche, damit die Liste in jedem Produkt gleich aussieht.

> **Stand:** N1 (Gerüst, Adoption, Typ-Register), N2 (Zustellung, Bündelung,
> Mengen-Zugriff) und N3 (Oberfläche). Die Spiegelung über AI Brain (N7) und
> die Einstellungen pro Person (N9) folgen. Die Schritte stehen als Aufgaben im
> AI-Brain-Projekt `notifications`.

## Warum es das Paket gibt

Alle vier Peppermint-Produkte hatten eine eigene `notifications`-Tabelle **und**
eine eigene Glocke — derselbe Fall wie bei Aufgaben und Kalender. Gemessen am
16.10.2026:

| | Zeilen | ungelesen | letzte 30 Tage | Push-Abos | Vokabular |
|---|---|---|---|---|---|
| AI Brain | 17.356 | 16.322 (94 %) | 7.301 | 0 | eine Klasse für alles |
| Peppermint Manager | 5.019 | 1.241 (25 %) | 1.157 | 19 | 28 von 39 Arten benutzt |
| Peppermint Verwaltung | 227 | 217 (96 %) | 26 | – | 5 Klassen |
| Peppermint CRM | 0 | 0 | 0 | – | – |

Die 94 % im Brain sind der eigentliche Befund: Das System wird nicht gelesen,
weil dieselbe Sache 604 Mal einzeln untereinander steht. Deshalb liegt der
Schwerpunkt dieses Pakets auf **Bündelung**, nicht auf Zustellung — zustellen
konnten alle vier schon.

## Installation

```bash
composer require peppermint/notifications
php artisan vendor:publish --tag=notifications-config
```

Danach passiert erst einmal **nichts**: `run_migrations` steht auf `false`, und
das Paket liefert kein Vokabular. Beides ist Absicht — ein Produkt mit 17.000
Bestandszeilen darf durch das Einbinden eines Pakets nicht verändert werden.

## Die drei Entscheidungen beim Einbauen

### 1. Welche Tabelle, welche Spalten

Kein Produkt zieht um. Die vorhandene Tabelle wird adoptiert:

```php
// config/notifications.php
'tables' => ['notifications' => 'meldungen'],
'columns' => [
    'notifications' => [
        'user_id' => 'empfaenger_id',
        'title'   => 'ueberschrift',
        'is_read' => 'gelesen',
        // … nur das, was abweicht
    ],
],
```

Die **Zielform** ist die des Peppermint Managers: echte Spalten statt alles in
einem `data`-JSON. Das ist keine Geschmacksfrage — Bündeln, Sortieren und
Indexieren braucht Spalten, und `json_extract()` in einer `GROUP BY`-Klausel ist
auf keinem Treiber indexierbar.

Drei der vier Produkte haben die Laravel-Standardform. Sie bekommen die
fehlenden Spalten **additiv nachgerüstet**, der Altbestand wird aus `data`
befüllt. Gelöscht wird dabei nichts.

### 2. Welche Arten es gibt

Das Paket liefert **keine**. Der Manager unterscheidet 39, AI Brain bis heute
keine einzige. Zu diesen beiden ein gemeinsames Vokabular zu erfinden, hieße für
beide das falsche; „Neue Mail" bedeutet im Manager etwas und im CRM nichts.

```php
'types' => [
    ['key' => 'task.assigned', 'label' => 'Aufgabe zugewiesen',
     'icon' => 'user-plus', 'color' => 'blue'],
],
```

#### Ein vorhandenes Enum anmelden

Ein Produkt behält sein Enum und meldet es an, statt es zu ersetzen:

```php
// AppServiceProvider::boot()
app(TypeRegistry::class)->registerMany(
    array_map(fn (NotificationType $t) => [
        'key'   => $t->value,
        'label' => $t->label(),
        'icon'  => $t->icon(),
        'color' => $t->color(),
    ], NotificationType::cases()),
);
```

Eine Art, die **nicht** angemeldet ist, fällt auf eine Vorgabe zurück statt zu
werfen: Eine Benachrichtigung ohne passendes Symbol ist besser als eine
Ausnahme, die dem Leser die ganze Liste nimmt. Wer Vollständigkeit erzwingen
will, schaltet `strict_types` ein.

### 3. Allein oder über AI Brain

```php
'hub' => 'local',  // oder 'brain'
```

- **`local`** — das Produkt steht für sich. Eigene Tabelle, eigene
  VAPID-Schlüssel, vollständiges Benachrichtigungssystem. Wer nur den Manager
  einsetzt, braucht nichts weiter.
- **`brain`** — das Produkt schreibt **weiterhin zuerst lokal** und meldet die
  Zustellung zusätzlich an AI Brain. Brain pusht und spiegelt die Meldung an die
  anderen Produkte zurück.

Dass auch im `brain`-Betrieb lokal geschrieben wird, ist der wichtigste
Unterschied zu `peppermint/contacts`: Eine Benachrichtigung ist nichts wert,
wenn sie beim Ausfall der Gegenstelle unsichtbar wird. Die Glocke zeigt dann
einen unvollständigen Stand — aber sie zeigt einen. **Fail-open, nicht
fail-closed.**

### 4. Push: über den Hub, selbst oder gar nicht (seit v0.32)

```env
NOTIFICATIONS_PUSH_DRIVER=local   # oder hub, none
VAPID_PUBLIC_KEY=…                # php artisan notifications:push-schluessel
VAPID_PRIVATE_KEY=…
VAPID_SUBJECT=mailto:…            # Vorgabe: APP_URL
```

- **`hub`**: AI Brain hält Abos und Schlüssel, das Produkt reicht ein Abo nur
  weiter. Das ist die Vorgabe bei `hub = brain`.
- **`local`**: eigene Tabelle `push_subscriptions` (Migrationsordner
  `database/push-migrations`, nur in diesem Betrieb geladen, eine vorhandene
  Tabelle bleibt unberührt), eigenes VAPID-Paar, eigener Versand über
  `minishlink/web-push`. Jede neue Meldung (nicht die Fortschreibung einer
  Sammelmeldung) geht als Job `SendePush` in die Warteschlange, wenn die Person
  für diese Art Push auf `instant` stehen hat. Abgelaufene Abos (404/410)
  werden gelöscht.
- **`none`**: kein Push. Der Abo-Endpunkt antwortet 503 `push_disabled`. Das
  ist die Vorgabe bei `hub = local`, damit ein Produkt durch das Anheben des
  Pakets nicht still anfängt, Abos zu speichern.

**Push über den Treiber des Produkts (`PushTreiber`).** Ein Produkt mit
gewachsenem eigenem Push-Versand (AI Brain: eigene Abo-Spalten `p256dh`/`auth`,
eigene VAPID-Schlüssel, `aesgcm`, Riegel für stillgelegte Nutzer) bindet
`Peppermint\Notifications\Push\PushTreiber`. Das Paket reicht dann jede neue
Meldung (nicht die Fortschreibung einer Sammelmeldung) mit Nutzlast
(`PushNutzlast`) als Job `SendePushUeberTreiber` an den Treiber. OB und WIE
gepusht wird, entscheidet der Treiber — er fragt die Einstellung der Person
selbst (`PreferenceResolver`); die Paketregel „nur `instant`" gilt hier nicht,
weil AI Brain bei jeder Stufe außer `off` pusht. Das gilt in jedem Betrieb; im Betrieb `local` ersetzt ein gebundener
Treiber den eigenen Versand, damit dieselbe Meldung nicht zweimal klingelt.
Ohne Bindung ändert sich nichts.

```php
$this->app->bind(PushTreiber::class, fn () => new class implements PushTreiber {
    public function senden(Notification $meldung, array $nutzlast): void
    {
        $person = User::find($meldung->user_id);

        if (app(PreferenceResolver::class)->zustellen($person, $meldung->type, Channel::Push)) {
            app(WebPushService::class)->sendToUser($person, $nutzlast);
        }
    }
});
```

`notifications:push-schluessel` schreibt ein neues Paar nur in die `.env`,
zeigt es nicht an und ersetzt ein vorhandenes nur mit `--force`. **Ein neuer
Schlüssel macht jedes bestehende Abo lautlos wertlos**, und jedes Gerät muss
neu abonnieren (`PushToggle`/`usePush` erkennt den fremden Schlüssel und
ersetzt das Abo).

**Hinweis „Push auf diesem Gerät aus" (seit v0.33).** `<PushHinweis />` steht,
solange auf diesem Gerät nichts ankommt: kein Abo, keine Erlaubnis oder ein
Abo, das der Server nicht mehr kennt. Ein Klick schaltet ein; bei gesperrter
Erlaubnis nennt er die Schritte statt eines Knopfs — im Browser über die
Adresszeile, in der App vom Home-Bildschirm (`display-mode: standalone`) über
die Einstellungen des Handys, je für iOS und Android. „Später" gilt nur für die
laufende Sitzung (sessionStorage). Wo der Browser kein Push kann, erscheint er
nicht. Ob das Produkt Push anbietet, entscheidet das Produkt — es hängt ihn
nur dann ein.

```tsx
{push.verfuegbar && <PushHinweis routes={{ worker: '/sw.js' }} />}
```

Ob der Server ein Abo noch kennt, fragt `usePush` über
`POST api/push/subscribe/status` (`{bekannt: true|false|null}`). Im Betrieb
`local` antwortet die eigene Tabelle — nur Zeilen der angemeldeten Person;
im Hub-Betrieb und ohne Push `null`, dann gilt das Verhalten bis v0.32
(nachmelden). Ein Abo mit `bekannt: false` wirft `subscribe()` weg und legt ein
frisches an — mit gleichem Schlüssel gäbe der Browser sonst denselben toten
Endpunkt zurück.

## Benutzung

### Zustellen

```php
app(Notifier::class)->send(
    to: $empfaenger,
    type: 'task.assigned',
    title: 'Aufgabe zugewiesen',
    message: "Du wurdest \"{$task->title}\" zugewiesen.",
    subject: $task,
    triggeredBy: auth()->user(),
    link: "/tasks/{$task->id}",
);
```

Gibt `null` zurück, wenn der **Einmal-Riegel** gegriffen hat — niemand wird
über die eigene Handlung benachrichtigt. Im Manager steht diese Prüfung heute
28 Mal einzeln da; hier einmal.

Der Dienst **sucht keine Empfänger** („alle Projektmitglieder außer dem
Auslöser" greift in produkteigene Beziehungen) und **pusht nicht selbst**. Er
feuert `NotificationCreated`; wer pushen oder spiegeln will, hängt sich daran.

### Rollen statt wiederholen

```php
app(Notifier::class)->rolling(
    to: $empfaenger,
    type: 'chat.message',
    title: $unterhaltung->name,
    message: fn (int $n) => "{$n} neue Nachrichten",
    subject: $unterhaltung,
    triggeredBy: $absender,
);
```

Gibt es zu diesem Gegenstand schon eine **ungelesene** Meldung dieser Art für
diese Person, wird sie fortgeschrieben statt verdoppelt. Erst wenn jemand
gelesen hat, beginnt ein neuer Zyklus.

Der Zähler steht in `data.rolled_count`, **nicht** im Text. Der Manager liest
ihn heute per regulärem Ausdruck aus der Nachricht zurück
(`/^(\d+) neue Nachrichten$/`) — das hält genau so lange, wie niemand den
Wortlaut ändert, und beim Übersetzen des Produkts gar nicht.

Fortschreiben feuert `NotificationRolled`, **nicht** `NotificationCreated`: Wer
pusht, soll hier normalerweise schweigen. Der Browser hat die Meldung schon
gezeigt, und ein zweiter Ton für dieselbe Sache ist genau die Flut, gegen die
das Rollen gebaut ist.

### Lesen

```php
app(NotificationFeed::class)->for($user);          // ['items' => [...], 'unread_count' => 7]
app(NotificationFeed::class)->unreadCount($user);  // nur die Zahl
```

Gleichartige ungelesene Meldungen am selben Gegenstand bilden **eine** Zeile
mit Zähler. Jede Zeile behält die Kennungen aller Meldungen dahinter (`ids`) —
sonst träfe „gelesen" nur eine davon, und der Zähler im Kopf widerspräche der
Liste darunter.

Die Zahl am Abzeichen zählt **Einzelmeldungen**, nicht Zeilen: Sie soll sagen,
wie viel ungesehen ist, nicht wie viele Kacheln daraus wurden.

### Aktionen

```php
app(NotificationActions::class)->markRead($user, $ids);   // immer eine LISTE
app(NotificationActions::class)->markAllRead($user);
app(NotificationActions::class)->delete($user, $ids);
```

Der Empfänger-Filter **ist** die Berechtigung. Fremde Kennungen laufen ins
Leere, statt den ganzen Aufruf scheitern zu lassen — bei gebündelten Zeilen
kann eine veraltete Kennung dabei sein, ohne dass jemand etwas falsch macht.

### Routen (optional)

```php
Route::middleware(['web', 'auth'])
    ->prefix('notifications')
    ->name('notifications.')
    ->group(base_path('vendor/peppermint/notifications/routes/notifications.php'));
```

Mitgeliefert wegen einer Falle: Steht irgendwo eine Route mit Platzhalter
(`/{notification}`), schluckt die Modellbindung `read-many` und `destroy-many`
als Kennung. Im Manager steht deshalb ein Warnkommentar in `routes/web.php`.
Hier gibt es gar keine Platzhalter-Route mehr — jede Aktion nimmt ohnehin eine
Liste —, und ein Test hält das fest.

## Die Oberfläche

```bash
npm install github:peppermint-digital/notifications
```

Dazu **eine Zeile** in der `app.css` des Produkts, sonst fehlen die Farben:

```css
@source '../../node_modules/@peppermint-digital/notifications/dist';
```

Tailwind scannt `node_modules` nicht von allein. Ohne die Zeile rendert alles,
nur eben farblos — und das sieht nach einem Designfehler aus, nicht nach einer
fehlenden Konfiguration.

### Glocke

```tsx
const feed = useNotifications();          // holt, pollt, handelt

<NotificationBell
    items={feed.items}
    unreadCount={feed.unreadCount}
    onResolve={feed.resolve}
    onDelete={feed.remove}
    onMarkAllRead={feed.markAllRead}
    onOpen={(item) => item.link && router.visit(item.link)}
    footer={<Link href="/notifications">Alle ansehen</Link>}
/>
```

### Liste (Posteingang, eigene Seite)

Dieselbe Komponente, nur ohne Klappe — die Glocke rendert intern genau diese
Liste. Dass es **eine** ist, ist der Punkt: Im Manager gab es sie zweimal, und
die Glocke kannte 15 der 39 Arten.

```tsx
<NotificationList
    items={feed.items}
    onResolve={feed.resolve}
    onDelete={feed.remove}
    onMarkAllRead={feed.markAllRead}
    onDeleteAll={feed.removeAll}
    formatTime={formatRelative}
/>
```

### Nur bestimmte Arten: `types` (seit v0.34.0, pm #10227)

`list-notifications-tool` nimmt `types` (Liste der fachlichen Arten, `''` = ohne
Art); Liste und `unread_count` folgen der Auswahl. Dasselbe gilt für die
`MeldungsQuelle` im Posteingang (`NachTypenFilterbar` aus `peppermint/inbox`):
Liste, Bestand, „alle als gelesen" und „alle löschen" treffen nur diese Arten.
Ein Produkt, das Meldungen eines anderen Systems zeigt, schickt seine Liste aus
`inbox.fremde_typen` mit (eigene Angabe unter `notifications.fremde_typen` geht
vor). Anlass: Betriebsmeldungen aus AI Brain gehören nicht in den Posteingang
des Managers.

### Posteingangs-Knopf für die Kopfzeile

```tsx
<InboxButton onNavigate={(ziel) => router.visit(ziel)} />
```

Ein Symbol, ein Abzeichen mit der Zahl, ein Klick auf eine Seite — keine
Klappe. Die Vorgaben zeigen auf den **gemeinsamen** Posteingang:
`/posteingang` und `GET /posteingang/ungelesen` aus `peppermint/inbox`.

Bis zum 29.10.2026 waren es `/notifications/inbox` und
`/api/inbox/unread-count` — die produkteigene Meldungsseite und die Zahl der
ungelesenen Meldungen *dieses* Systems. Richtig, solange es die gemeinsame
Seite nicht gab; danach führte der Briefkasten auf einen Ausschnitt, und die
Zahl sprach über etwas anderes als die Seite, die sie aufmacht (AI Brain
#1152).

Ein Produkt, das **ohne** `peppermint/inbox` läuft, setzt beide Werte auf
seine Meldungsseite zurück:

```tsx
<InboxButton href="/notifications/inbox" countUrl="/api/inbox/unread-count" />
```

**Sofort neu zählen (seit v0.34.0, pm #10227).** Neben dem Minutentakt fragt
der Knopf neu, wenn das Fensterereignis `peppermint:posteingang-geaendert`
kommt (`POSTEINGANG_GEAENDERT`; die Posteingangs-Seite aus
`@peppermint-digital/inbox` ab v0.8.0 löst es nach jedem Abhaken und Löschen
aus) und wenn der Browser die Seite mit „Zurück" aus seinem Zwischenspeicher
holt (`pageshow` mit `persisted`). Vorher stand nach dem Abhaken bis zu eine
Minute die alte Zahl da.

**Die Zahl an zweiter Stelle (seit v0.34.1, pm #10233).** Braucht ein Produkt
sie noch woanders, etwa am Telefon in einem Menü statt des Knopfes, zählt es
selbst mit `usePosteingangZahl()` und reicht sie dem Knopf herein. Dann fragt
nur einer:

```tsx
const ungelesen = usePosteingangZahl();

<InboxButton count={ungelesen} onNavigate={(ziel) => router.visit(ziel)} />
<MeinMenue posteingang={ungelesen} />
```

### Wohin ein Klick geht: `oeffneVerweis`

> **Eine Zeile mit `source` gehört nie in den Router der aufnehmenden
> Anwendung.** `oeffneVerweis` entscheidet am Ziel, und das ist richtig — aber
> nur, solange das Ziel stimmt. Deshalb für eine fremde Zeile kein Router:
> `oeffneVerweis(item.link, item.source ? undefined : (ziel) => router.visit(ziel))`.
>
> Am 29.10.2026 gab der Manager noch `/emails?account=3` heraus (er hatte das
> Paket noch nicht). In AI Brain sah die Zeile dadurch aus wie eine eigene,
> der Router forderte `brain…/emails?account=3` an, bekam keine
> Inertia-Antwort — und Inertia tat **sichtbar nichts**. Zeigefinger, Klick
> ins Leere. Ein falsches Ziel kann man melden, ein stummes nicht.

```tsx
import { oeffneVerweis } from '@peppermint-digital/notifications';

onOpen={(item) => oeffneVerweis(item.link, (ziel) => router.visit(ziel))}
```

Entschieden wird am **Ziel**, nicht an der Herkunft: Ein anderer Ursprung
(oder ein anderes Schema wie `mailto:`) geht an den Browser, alles Hiesige in
den Router — auch wenn es absolut geschrieben ist.

Das gehört ins Paket, weil es in jedem Produkt dieselben sechs Zeilen sind.
Und es war dreimal verschieden geschrieben:

- Die Meldungsseiten prüfen `/^https?:\/\//`. Richtig, aber in vier Dateien
  abgeschrieben — und ein absoluter Verweis auf den **eigenen** Host verlässt
  damit unnötig die Anwendung.
- Die Posteingangs-Seiten entscheiden an `source`. Trifft heute zu und ist
  trotzdem der falsche Maßstab: Ob ein Klick die Anwendung verlässt, steht in
  der Adresse.
- Die Glocke nahm immer `router.visit` — seit fremde Zeilen eine absolute
  Adresse tragen, forderte sie damit eine fremde Seite als Seite *dieser*
  Anwendung an.

### Die Meldungsseite ist auf dem Weg hinaus (AI Brain #9069)

`NotificationPage` und `NotificationList` sind seit dem 29.10.2026 als
veraltet markiert. Der gemeinsame Posteingang (`InboxPage` aus
`peppermint/inbox`) kann seit `inbox` v0.7.0 alles, was sie können — Löschen
einzeln und in Gänze, Filter nach Lesestand und Herkunft, Neu laden,
Gruppierung in „Neu"/„Früher" — und dazu das, was sie nie konnten: alle Arten
aus allen vier Systemen an einem Ort.

Bastians Vorgabe: „Es soll alles über die neue Maske laufen und die alte
Version komplett verschwinden."

Was dafür in diesem Paket dazukam: `MeldungsQuelle` setzt jetzt auch
`LoeschbareQuelle` um — ein Durchgang zu `NotificationActions::delete()` und
`deleteAll()`, die es längst gab. **Sie ist die einzige löschbare Art** im
Posteingang: Eine Meldung existiert nur, um gesehen zu werden, danach darf sie
weg. Bei einer Aufgabe oder einem Beleg wäre dasselbe wirkungslos oder ein
Datenverlust im Fremdsystem.

Wer an der alten Seite etwas ergänzen will, ergänzt es im Inbox-Paket: Was
hier dazukommt, müsste beim Abbau noch einmal umziehen.

### Was das Produkt beisteuert

Alles, was nur dort Sinn ergibt, kommt als Funktion herein statt als Sonderfall
hineingebaut zu werden:

| Haken | wofür |
|---|---|
| `onOpen` | Navigation — Inertia-`router` statt `window.location` |
| `isDuplicate` | was anderswo schon steht (im Manager: die Aufgaben-Reiter) |
| `renderActions` | zusätzliche Knöpfe (im Manager: Rückruf bei verpasstem Anruf) |
| `renderDetails` | Zusatzzeilen (Aufgabentitel, Projektname) |
| `formatTime` | „vor 2 Stunden" statt einer ISO-Zeichenkette |

Fremde Quellen — im Manager die Wiedervorlagen — mischt das Produkt selbst in
`items` und setzt `source`; das Paket behandelt sie wie jede andere Zeile.

### Abhängigkeiten

`lucide-react` ist eine **Peer**-Abhängigkeit mit weiter Spanne
(`>=0.400.0 <2`). Gemessen am 16.10.2026: AI Brain liegt auf `0.475`,
Manager, CRM und Verwaltung auf `1.x`. Eine engere Angabe machte die
Installation in mindestens einem der vier unmöglich — der Fehler, der beim
Tiptap-Paket schon einmal jede Installation gekostet hat.

**Und die Falle in der Falle:** Der erste Versuch hieß `^0.400.0 || ^1.0.0`
und scheiterte trotzdem. Bei Versionen unter 1.0 fixiert das Dach die
**Minor**-Stelle — `^0.400.0` heißt `>=0.400.0 <0.401.0` und schließt `0.475`
aus. Wer eine Spanne über 0.x-Versionen braucht, schreibt sie aus.

Radix wird **nicht** gezogen. Die Klappe der Glocke ist von Hand gebaut: eine
weitere Peer-Abhängigkeit, die in vier Produkten in vier Fassungen vorliegen
kann, lohnt für ein Aufklappen nicht.

## Tests

```bash
composer install
bin/test-beide-treiber.sh

npm install
npm test
```

SQLite allein genügt nicht: Es nimmt Dinge an, an denen MySQL abbricht, und drei
der vier Produkte laufen in Produktion auf MySQL. Die Wegwerf-Datenbank für den
zweiten Lauf nennt das Skript, wenn sie fehlt.

## Zwei Fallen, beide schon bezahlt

**Eine Modellmethode darf nicht heißen wie ein Feld.** Findet Eloquent zu einem
Attribut, das nicht in `$attributes` steht, eine gleichnamige Methode, ruft es
sie als *Beziehung* auf. Eine Methode `icon()`, die `field('icon')` liest, ruft
damit sich selbst — bis der Speicher voll ist, mit einer Fehlermeldung tief im
Dienst-Container, die nirgends auf das Modell zeigt. Deshalb `iconName()` und
`typeDefinition()`. Ein Test wacht darüber
(`tests/Feature/ModellMethodenNamenTest.php`).

**Umwandlungen gehören auf die echten Spaltennamen.** Eine Umwandlung, die auf
`is_read` registriert ist, läuft in einer Tabelle mit der Spalte `gelesen`
nie — und `=== true` ist dort ab da überall falsch.

## Lizenz

MIT.
