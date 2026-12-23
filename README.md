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

## Értesítés küldése

```php
use Hgabka\NotificationBundle\Notify\Notice;
use Hgabka\NotificationBundle\Notify\NotifierInterface;
use Hgabka\NotificationBundle\Notify\Severity;

$notifier->notify(new Notice(
    key: 'project.42.applications',          // az ügy azonosítója
    title: 'notification.new_application',   // fordítási kulcs; a %count% kitöltődik
    params: ['%project%' => $project->getName()],
    severity: Severity::Info,
    route: 'admin_app_application_list',     // ide visz a kattintás
    recipients: $project->getAssignedAdmins(),   // UserInterface vagy azonosító
    role: 'ROLE_APPLICATION_ADMIN',          // ha nincs címzett, ez a szerepkör kapja
    renew: true,                             // esemény: minden alkalommal újra olvasatlan
));
```

| Metódus | Mit csinál |
|---|---|
| `notify($notice)` | új értesítés, vagy azonos nyitott `key` esetén frissítés és számláló növelés |
| `resolve($key)` | az ügy elintéződött |
| `setRecipients($key, $users, $role)` | a nyitott értesítés címzettjeinek cseréje (pl. megváltozott a hozzárendelés) |

- `renew` nélkül egy tartós hiba csak akkor lesz újra olvasatlan, ha súlyosabb lett, vagy egy napnál régebben szólt.
- A metódusok nem dobnak kivételt (a hiba a naplóba kerül), és nem hívnak `flush()`-t: a küldő módosításait nem érintik.
- A `detail` rövid összefoglaló, személyes adat ne kerüljön bele.

A listában csak az az értesítés link, amelyiknek van `route`-ja; a többit az „Olvasott” gomb veszi ki az olvasatlanok közül.

## Beépített forrás

**Messenger:** ha egy üzenet véglegesen elbukik (nincs több próbálkozás), üzenettípusonként egy értesítés készül. A kivétel szövege nem kerül bele, csak az osztálya. Magától nem záródik le, a listában lehet lezárni.

## Beállítás

```yaml
hgabka_notification:
    default_role: ROLE_SUPER_ADMIN   # ha az értesítés nem nevez meg se szerepkört, se felhasználót
    retention_days: 90               # az ennyi ideje nem frissült értesítések törlődnek
    header: true                     # false: a csengő nem kerül be magától
    sources:
        messenger:
            enabled: true
            role: ~                  # üresen a default_role
```

A csengő a Sonata alap elrendezésének fejlécébe kerül, így az abból öröklő saját elrendezés is megkapja. Ha a projekt a `templates/bundles/SonataAdminBundle/standard_layout.html.twig` fájlt írja felül, azt a bundle sablonja eltakarja: ilyenkor `header: false`, és a csengő kézzel tehető be egy `<ul class="nav navbar-nav">` elemeként: `{{ hgabka_notification_bell() }}`.

## Törlés

`bin/console hgabka:notifications:prune`. A `hgabka/cron-bundle` mellett naponta magától fut.
