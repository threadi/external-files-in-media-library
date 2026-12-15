# Import von FTP

Hier wird beschrieben wie du Dateien von einem FTP-Verzeichnis importieren kannst.

## Voraussetzungen

Das FTP-Verzeichnis muss für den Import mit einem der folgenden Protokolle erreichbar sein:

* `ftp://`
* `ftps://`

Es sind immer Zugangsdaten erforderlich. Der Import von anonymen FTP-Verzeichnissen wird nicht unterstützt.

Das Hosting muss die PHP-Bibliotheken _ftp_connect_ bzw. _ftp_ssl_connect_ bereitstellen. Bei Fragen dazu wende dich
an den Support deines Hosters.

## Hinweis

Die Angabe von einer URL mit sichtbaren Zugangsdaten wird _nicht_ unterstützt.

Beispiel: `ftp://login:password@example.com/example.png`

Der Import eines Verzeichnisses nutzt nur die Dateien direkt darin. Die Synchronisierung kann auch die Dateien seiner
Unterverzeichnisse nutzen, siehe [Unterverzeichnisse bei der Synchronisierung](directories_de.md#unterverzeichnisse-bei-der-synchronisierung).

## Beispiele

### Einzelne Datei

Für den Import einer einzelnen Datei von einem FTP-Zugang gibst du die FTP-URL dieser Datei zusammen mit den
FTP-Zugangsdaten an.

Beispiel für eine URL: `ftp://example.com/example.png`

### Verzeichnis importieren

Für den Import aller Dateien eines FTP-Verzeichnisses gibst du die FTP-URL dieses Verzeichnisses zusammen mit den
FTP-Zugangsdaten an.

Beispiel für eine URL: `ftp://example.com/directory-name/`

### Berechtigungen

Nur Benutzer mit der Berechtigung für den Dienst „FTP“ (Einstellungen → „Erweitert“ → „Berechtigungen“) können Dateien über FTP, FTPS und SFTP importieren, auch wenn sie die URL direkt angeben oder in die Warteschlange legen. Anfragen ohne angemeldeten Benutzer (z. B. geplante Synchronisierungen und WP-CLI), der Hook `efml_add_url` und der Produktimport von WooCommerce sind davon nicht betroffen.
