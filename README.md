# hgabka/notification-bundle

Admin értesítések Sonata Adminhoz: csengő a fejlécben olvasatlan számlálóval, és egy lista. Azt mutatja, ami figyelmet kér, és rákattintva oda visz, ahol intézni lehet. Csak az admin felületen látszik.

## Telepítés

PHP 8.4, Symfony 7.3 vagy 8, Doctrine, Sonata Admin és az `intl` bővítmény kell hozzá. A csomag a GitHubról települ:

```json
"repositories": [
    { "type": "vcs", "url": "https://github.com/hgabka/notification-bundle.git", "no-api": true }
]
```

```bash
composer require hgabka/notification-bundle
```

`config/bundles.php`: `Hgabka\NotificationBundle\HgabkaNotificationBundle::class => ['all' => true],`

```yaml
# config/routes.yaml: az admin előtagja (és tűzfala) alá
hgabka_notification:
    resource: '@HgabkaNotificationBundle/config/routes.php'
    prefix: /admin
```

Utána migráció (`bin/console doctrine:migrations:diff`, három tábla: `hg_notification*`) és `bin/console assets:install`.

## Ki látja

Egy értesítés **vagy** egy szerepkörnek szól, **vagy** megnevezett felhasználóknak:

- szerepkörnél mindenki látja, aki a szerepkört (a hierarchián át is) megkapja;
- név szerintinél csak a megnevezettek, a rendszergazda sem, ha nincs köztük.

Az olvasottság felhasználónként külön van. A lezárt ügy mindenkinél eltűnik a csengőből.

## Értesítés küldése kódból

A `NotifierInterface`-t bármelyik szolgáltatás megkaphatja (autowiring). Az értesítés egy `Notice` objektum:

```php
use Hgabka\NotificationBundle\Notify\Notice;
use Hgabka\NotificationBundle\Notify\NotifierInterface;
use Hgabka\NotificationBundle\Notify\Severity;

final readonly class ApplicationNotifications
{
    public function __construct(private NotifierInterface $notifier)
    {
    }

    public function newApplication(Project $project): void
    {
        $this->notifier->notify(new Notice(
            key: 'project.' . $project->getId() . '.applications',
            title: 'notification.new_application',
            params: ['%project%' => $project->getName()],
            severity: Severity::Info,
            route: 'admin_app_application_list',
            routeParameters: ['filter' => ['project' => ['value' => $project->getId()]]],
            role: 'ROLE_APPLICATION_ADMIN',
            recipients: $project->getAssignedAdmins(),
            renew: true,
        ));
    }

    public function applicationsHandled(Project $project): void
    {
        $this->notifier->resolve('project.' . $project->getId() . '.applications');
    }
}
```

```yaml
# translations/messages.hu.yaml
notification:
    new_application: '%count% új jelentkezés: %project%'
```

### A `Notice` mezői

| Mező | Kötelező | Mire való |
|---|---|---|
| `key` | igen | az ügy azonosítója, legfeljebb 190 karakter; ez dönti el a csoportosítást |
| `title` | igen | fordítási kulcs vagy kész szöveg |
| `params` | | a fordítás paraméterei; a `%count%`-ot a bundle tölti ki |
| `domain` | | fordítási tartomány, alapból `messages` |
| `severity` | | `Info` (alap), `Warning`, `Error`: az ikon és a szín |
| `route`, `routeParameters` | | ide visz a kattintás; nélküle az értesítés nem link |
| `role` | | ezt a szerepkört megkapók látják, ha nincs `recipients`; üresen a `default_role` |
| `recipients` | | `UserInterface` objektumok vagy azonosítók; ha van, **csak ők** látják |
| `type` | | a fajtája, ezt lehet némítani (pl. `applications`); nélküle a `title` |
| `detail` | | rövid kiegészítő sor (legfeljebb 500 karakter), személyes adat nélkül |
| `renew` | | `true`: minden hívásra újra olvasatlan |

A cím az olvasó nyelvén jelenik meg, mert a kulcs és a paraméterek tárolódnak, nem a kész szöveg.

### Címzettek változása

```php
// átkerült a projekt máshoz; ha senkié, a megadott szerepkör kapja
$this->notifier->setRecipients('project.42.applications', $project->getAssignedAdmins(), 'ROLE_APPLICATION_ADMIN');
```

### Honnan érdemes hívni

Bárhonnan: eseményfigyelőből, Messenger kezelőből, parancsból, controllerből. A metódusok nem dobnak kivételt (a hiba a naplóba kerül), és nem hívnak `flush()`-t, így a küldő módosításait nem érintik. Ha a hívás tranzakcióban történik és az visszagördül, az értesítés is visszagördül.

Ha a bundle nem minden projektben van meg, a függőség legyen elhagyható: `private ?NotifierInterface $notifier = null`, majd `$this->notifier?->notify(...)`.

## Csoportosítás

Az azonos `key`-ű, még nyitott értesítések **egy sorba** kerülnek. Más csoportosítás (például típus vagy dátum szerint) nincs; a lista az utolsó hívás ideje szerint rendezett, a legfrissebb elöl.

| Helyzet | Mi történik |
|---|---|
| nincs nyitott értesítés ezzel a kulccsal | új sor |
| van nyitott | ugyanaz a sor frissül, a számláló nő (lásd lent), és a lista elejére kerül |
| lezárt (`resolve` vagy „Lezárás” gomb) után jön újabb | új sor, a számláló 1-ről indul |

Frissítéskor a cím, a paraméterek, a cél, a súlyosság, a részlet és a címzettek **az utolsó hívás értékei** lesznek.

A már elolvasott sor akkor lesz újra olvasatlan (mindenkinél), ha:

- a hívás `renew: true` (esemény: új jelentkezés, új üzenet),
- a súlyosság nagyobb lett,
- vagy az előző hívás óta eltelt egy nap (tartós hiba).

**A számláló felhasználónként azt mutatja, ami az ő utolsó olvasása óta érkezett.** Aki elolvasta a „3 új jelentkezés” értesítést, annak a következő jelentkezés után „1 új jelentkezés” lesz, aki még nem látta, annak „4”. Az elolvasott sor megtartja a számát, amíg újra olvasatlanná nem válik. A `resolve` mindenkinek lezárja az ügyet.

### A kulcs megválasztása

A kulcs mondja meg, mi tartozik össze:

| Kulcs | Eredmény |
|---|---|
| `application.817` | minden jelentkezés külön sor |
| `project.42.applications` | projektenként egy sor, számlálóval |
| `applications` | az egész rendszerre egy sor |

Akiknek más a címzettjük, azoknak más kulcs kell: azonos kulcsnál a későbbi hívás lecseréli a címzetteket.

## Némítás típus szerint

Minden felhasználó kikapcsolhatja magának, amiről nem akar értesülni: a listán a sor „Ilyeneket ne jelezzen” gombjával, vagy a lista alatti kapcsolókkal. A némított értesítés nem számít a csengőben és nincs a lenyílóban, a listán szürkén látszik. Másokat nem érint, a visszakapcsolás után a még nyitott ügyek újra megjelennek. Ez a hibákra és a név szerint címzettekre is áll.

A típus a `Notice` `type` mezője; a beépített forrásoké `cron`, `mail`, `links`, `messenger`, `exceptions`. A projekt a sajátjainak nevet adhat, és megtilthatja a némítást:

```php
final class ApplicationTypes implements NotificationTypeProviderInterface
{
    public function types(): iterable
    {
        yield new NotificationType('applications', 'notification.type.applications', role: 'ROLE_APPLICATION_ADMIN');
        yield new NotificationType('security', 'notification.type.security', mutable: false);
    }
}
```

Meg nem nevezett típus a kapcsolóknál a legutóbbi értesítése szövegével látszik. A projekt szolgáltatója a beépített típus nevét is felülírhatja.

**Frissítés 8.2-re:** migráció kell (`hg_notification.notice_type` oszlop, `hg_notification_mute` tábla).

## A felület

A csengő a 10 legfrissebb nyitott ügyet mutatja, és percenként frissül. A listában csak az az értesítés link, amelyiknek van `route`-ja; a többit az „Olvasott” gomb veszi ki az olvasatlanok közül.

## Beépített források

| Forrás | Alapból | Mi kell hozzá | Mikor szól, mikor záródik |
|---|---|---|---|
| `cron` | be | `hgabka/cron-bundle` ^8.14 | ütemezett feladat hibázott, időtúllépett, összeomlott vagy késik; lezárul, ha rendbe jött |
| `mail` | be | `symfony/mailer` | a levelező nem tudott elküldeni egy levelet (bárki küldte); kézzel zárható |
| `links` | be | `hgabka/node-bundle` ^8.22 | a `hgabka:links:check` törött linket talált; csak a lista változásakor lesz újra olvasatlan, lezárul, ha nincs több |
| `messenger` | be | `symfony/messenger` | egy üzenet véglegesen elbukott; kézzel zárható |
| `exceptions` | **ki** | | a kérések hibái; kézzel zárható |

Mindegyiknek van `enabled`, `role` és `users` beállítása. A törött linkeket érdemes a szerkesztőknek adni (`links: { role: ... }` a projekt saját szerepkörével).

Kódból küldött „állapot” jellegű értesítéshez a `Notice` `standing: true` mezője való: nem számlál, és csak akkor lesz újra olvasatlan, ha a `params` változott, vagy súlyosabb lett.

**Kivételek** (alapból kikapcsolva): a kérések hibái, ugyanarról a `kernel.exception` eseményről, amelyet a `hgabka/logger-bundle` kivétel-értesítője is figyel (a logger bundle nem kell hozzá, és a beállításai erre nem hatnak). A kód egy helyén dobott, azonos osztályú kivétel egy sor, számlálóval. A 4xx hibák (nem található, tiltott, hibás kérés) nem kerülnek be. A kivétel szövege sem, csak az osztálya, a fájl és a sor. A logger `trigger()` metódusának kézi hívásai nem jelennek meg.

Ha a `hgabka/logger-bundle` (8.16-tól) adatbázisba menti a kivételt, az értesítés a napló megfelelő sorára visz. A link csak annak jelenik meg, akinek joga van megnézni; ugyanez érvényes minden Sonata admin oldalra mutató értesítésre.

```yaml
hgabka_notification:
    sources:
        exceptions:
            enabled: true
            role: ROLE_SUPER_ADMIN   # üresen a default_role
            users: []                # felhasználónevek; ha nem üres, csak ők látják, a role nem számít
```

A `users` a bejelentkezési azonosítókat várja (`getUserIdentifier()`), pl. `users: ['admin']`. A `messenger` forrásnál ugyanígy működik.

**Messenger:** ha egy üzenet véglegesen elbukik (nincs több próbálkozás), üzenettípusonként egy értesítés készül. A kivétel szövege nem kerül bele, csak az osztálya. Magától nem záródik le, a listában lehet lezárni.

## Beállítás

```yaml
hgabka_notification:
    default_role: ROLE_SUPER_ADMIN   # ha az értesítés nem nevez meg se szerepkört, se felhasználót
    retention_days: 90               # az ennyi ideje nem frissült értesítések törlődnek
    header: true                     # false: a csengő nem kerül be magától
    sources:
        exceptions:
            enabled: false
            role: ~
            users: []
        cron: { enabled: true }
        mail: { enabled: true }
        links: { enabled: true, role: ~ }
        messenger:
            enabled: true
            role: ~                  # üresen a default_role
            users: []
```

A csengő a Sonata alap elrendezésének fejlécébe kerül, így az abból öröklő saját elrendezés is megkapja. Ha a projekt a `templates/bundles/SonataAdminBundle/standard_layout.html.twig` fájlt írja felül, azt a bundle sablonja eltakarja: ilyenkor `header: false`, és a csengő kézzel tehető be egy `<ul class="nav navbar-nav">` elemeként: `{{ hgabka_notification_bell() }}`.

## Törlés

`bin/console hgabka:notifications:prune`. A `hgabka/cron-bundle` mellett naponta magától fut.

## 8.3.0

- A kivétel-értesítés a logger-bundle (8.16) kivétel-naplójának sorára visz.
- Tiltott Sonata admin oldalra mutató értesítés link nélkül jelenik meg.

## 8.2.3

- Az időzített feladat rövid, fordítható címet kapott, ezt mutatja a `hgabka/cron-bundle` adminja a parancsnév helyett. A `hgabka/utils-bundle` 8.23 vagy újabb kell.

## 8.2.2

- A Doctrine ORM elavulási figyelmeztetése megszűnt: az azonosító részét adó kapcsolatokról lekerült a hatástalan `nullable: false`. Sémaváltozás nincs.
