# WordPress REST API

Mithilfe der WordPress REST API kann man externe Dateien in der Mediathek
auch aus der Ferne verwalten. Dazu stellt das Plugin einen Endpunkt zur Verfügung
der mit verschiedenen Methoden angesprochen werden kann.

Der Zugriff ist nur mit gültiger Autorisierung möglich. Das kann z.B. mit dem
von WordPress bereitgestellten Anwendungspasswort erfolgen.

## Der Endpunkt

`/wp-json/efml/v1/file/`

## Methoden

### POST

* Erstellt einen neuen Eintrag zu einer externen URL in der Mediathek
* Der Benutzer braucht die Berechtigung für externe Dateien (sonst Status 403) und für den Dienst der URL (sonst wird die Datei nicht hinzugefügt)
* Parameter:
  * "url" mit der externen URL
  * "login" mit einem Login (optional)
  * "password" mit dem dazugehörigen Passwort (optional, nur zusammen mit "login")
  * "fields" mit den Feldern der Verbindung, wie sie der Import-Dialog verwendet, z.B. `{"login":{"value":"user"},"password":{"value":"secret"}}` (optional, wird statt "login" und "password" verwendet)
* Antwort:
  * Status 200 ohne Inhalt, wenn die Datei hinzugefügt wurde
  * Status 400 mit einer Meldung, wenn keine URL angegeben ist oder die Datei nicht hinzugefügt werden konnte

### GET

* Gibt die Daten einer externen Datei in der Mediathek zurück
* Der Benutzer braucht die Berechtigung "manage_options" (sonst Status 403)
* Parameter:
  * "url" mit der externen URL
* Antwort:
  * Status 200 mit den Daten der Datei: "url" (die URL, die diese Website für die Datei verwendet, ohne Zugangsdaten), "post_id", "title", "date", "filesize", "protocol", "file_type", "local_saved" und "proxied"
  * Status 400, wenn keine URL angegeben ist
  * Status 404, wenn die URL keine externe Datei in der Mediathek ist

### DELETE

* Löscht eine angegebene externe URL
* Der Benutzer braucht die Berechtigung für externe Dateien und muss die Datei löschen dürfen (sonst Status 403)
* Parameter:
  * "url" mit der externen URL
* Antwort:
  * Status 200 ohne Inhalt, wenn die Datei gelöscht wurde
  * Status 400, wenn keine URL angegeben ist
  * Status 404, wenn die URL keine externe Datei in der Mediathek ist

## Hinweise

* Es werden alle vom Plugin unterstützten Protokolle auf diesem Weg unterstützt.
* Es ist nicht möglich, auf diesem Weg automatisch synchronisierte Dateien zu löschen.
