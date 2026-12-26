# Wer externe Dateien laden darf

Standardmäßig kann jeder eine externe Datei laden, der ihre URL auf deiner Website kennt. Du kannst das auf angemeldete Benutzer oder auf ausgewählte Rollen und Benutzer beschränken.

Erfordert _External Files in Media Library_ 6.3.0 oder neuer.

## Drei Ebenen

| Ebene | Wo |
|---|---|
| Alle externen Dateien | Einstellungen → „Auslieferung“ → „Proxy“ → „Zugriff auf Dateien“ |
| Eine externe Quelle | Medien → „Deine externen Quellen“ → Aktion „Zugriff auf Dateien“ |
| Einzelne Dateien | Datei bearbeiten → Box „Externe Datei“ → „Zugriff ändern“, für mehrere Dateien die Mehrfachaktion „Zugriff auf externe Dateien festlegen“ in der Listenansicht der Mediathek |

Die Aktion bei externen Quellen erscheint nur, wenn du sie in den Einstellungen → „Allgemeine Einstellungen“ → „Optionen für den Umgang mit Dateien“ → „Zusätzliche Aktionen für externe Quellen“ aktivierst. Bestehende Einschränkungen gelten weiter, wenn du sie deaktivierst.

Es gilt die genaueste Einstellung: die der Datei, sonst die ihrer externen Quelle, sonst die für alle externen Dateien. Eine einzelne Datei kann also öffentlich sein, obwohl ihre externe Quelle eingeschränkt ist. Gehört eine Datei zu mehreren externen Quellen mit eigener Einstellung, muss ein Benutzer alle erfüllen.

Zur Auswahl stehen:

* **Öffentlich:** jeder, wie bisher.
* **Angemeldete Benutzer:** jeder, der auf deiner Website angemeldet ist, in einer Multisite nur Benutzer dieser Website.
* **Ausgewählte Rollen und Benutzer**

Administratoren und Benutzer, die eine Datei bearbeiten dürfen, können sie immer laden. Alle anderen bekommen den Fehler 404 („nicht gefunden“) und erfahren so nicht, dass es die Datei gibt.

Die Einstellung für alle externen Dateien gilt auch für Dateien, die du aus deiner Mediathek exportiert hast, z. B. für dein Logo. Das Freigeben einer externen Quelle ist etwas anderes: Es regelt, wer die Quelle im Backend nutzen darf.

Löschst du eine externe Quelle mit eigener Einstellung, behalten ihre Dateien diese Einstellung.

## Wer das ändern darf

Standardmäßig nur Administratoren. Weitere Rollen wählst du in den Einstellungen → „Erweitert“ → „Berechtigungen“ → „Zugriff auf Dateien festlegen“. Diese Benutzer können nur Dateien ändern, die sie bearbeiten dürfen, und ihre eigenen externen Quellen. Sie können geschützte Dateien auch öffentlich machen.

## Wie die Dateien geschützt werden

Eingeschränkte Dateien liefert immer deine Website aus, auch wenn der Proxy für ihren Dateityp ausgeschaltet ist. Gemeinsame Caches (z. B. CDNs) werden angewiesen, sie nicht zu speichern, und Browser müssen bei jeder Nutzung bei deiner Website nachfragen.

Bei Dateien ohne Direktzugriff beim Anbieter kann deine Website auf einen signierten Link weiterleiten (siehe [Direktzugriff beim Anbieter verhindern](private-files_de.md)). Für eingeschränkte Dateien gilt ein solcher Link höchstens 5 Minuten. So lange funktioniert er für jeden, der ihn bekommt.

### Lokal gespeicherte Dateien

Dateien im Upload-Verzeichnis liefert dein Webserver selbst aus, ohne WordPress zu fragen. Deshalb werden eingeschränkte Dateien, die lokal gespeichert sind, mit allen Bildgrößen in ein geschütztes Verzeichnis `uploads/.efml-protected-…` verschoben und bekommen eine URL des Proxys. Links auf ihre früheren URLs in deinen Inhalten werden bei der Ausgabe ersetzt, wenn das Ersetzen lokaler URLs aktiviert ist. Direkte Aufrufe der früheren URLs von anderen Websites funktionieren nicht mehr.

Wird die Datei wieder öffentlich, wandert sie zurück und bekommt ihre frühere URL. Gibt es dort inzwischen eine andere Datei mit diesem Namen, wird diese nicht überschrieben und die Datei bekommt eine neue URL. Nach Änderungen an vielen Dateien läuft das Verschieben im Hintergrund über WP-Cron weiter. Bis dahin sind die restlichen Dateien noch öffentlich.

Das Verzeichnis ist durch einen zufälligen Namen und durch Dateien für Apache und IIS geschützt, viele Konfigurationen von nginx sperren zudem Namen mit führendem Punkt. Werkzeuge → Website-Zustand zeigt, ob dein Webserver Dateien von dort ausliefert. Bei nginx kannst du das ausdrücklich verbieten:

```nginx
location ^~ /wp-content/uploads/.efml-protected- {
    deny all;
}
```

Deinstallierst du dieses Plugin, werden alle Dateien zurück in das Upload-Verzeichnis verschoben und sind wieder öffentlich. Deaktivierst du es nur, lassen sich geschützte Dateien nicht laden, bis du es wieder aktivierst.

## Grenzen

* **Adresse bei der externen Quelle:** Ist eine Datei dort öffentlich, kann sie jeder laden, der diese Adresse kennt. Die Box der Datei zeigt einen Hinweis. Für exportierte Dateien nutze [Direktzugriff beim Anbieter verhindern](private-files_de.md).
* **Eingebettete Videos**, z. B. von YouTube oder Vimeo, liefert nicht deine Website aus. Sie lassen sich nicht schützen.
* **Bereits geladene Dateien:** Kopien in Browsern oder CDNs aus der Zeit, als die Datei öffentlich war, bleiben dort bis zu ihrem Ablauf. Leere den Cache deines CDN.
* **Namen:** Titel und Beschreibungen der Dateien werden nicht versteckt, nur die Dateien selbst.
* **WooCommerce:** Käufer können eingeschränkte Dateien ihrer Produkte herunterladen, da WooCommerce die Bestellung prüft.
* **Multisite:** Die Einstellungen gelten für jede Website einzeln.

## Hooks

* `efml_file_access_rules` – die Regeln, die für eine Datei gelten.
* `efml_file_access_allowed` – ob ein Benutzer eine eingeschränkte Datei laden darf, z. B. für eine aktive Mitgliedschaft.
* `efml_protected_file_names` – die Namen der Dateien eines Anhangs, die in das geschützte Verzeichnis verschoben werden.

```php
add_filter( 'efml_file_access_allowed', function ( bool $allowed, int $attachment_id, int $user_id ): bool {
	return $allowed || ( $user_id > 0 && 'active' === get_user_meta( $user_id, 'my_membership', true ) );
}, 10, 3 );
```
