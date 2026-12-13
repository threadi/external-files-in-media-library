# Schnellstart

Um externe Dateien in deine Mediathek zu importieren, musst du in das Eingabefeld die URLs der Dateien eintragen.

## Voraussetzungen

* Die URLs müssen von deinem WordPress aus erreichbar sein.
* Die Typen der Dateien (z.B. PDF, JPEG ...) hinter den URLs müssen in den Einstellungen des Plugins zugelassen sein.

## Beispiel

`https://example.com/file.pdf`

**Du kannst auch mehrere externe URLs angeben (eine pro Zeile), auch von unterschiedlichen Domains:**

`https://example.com/file.pdf`

`https://example-instrustry.com/file-trust.pdf`

Klicke anschließend auf den Button zum Hinzufügen der Dateien. Warte einen Moment bis die Rückmeldung angezeigt wird.

# Die URL erfordert Zugangsdaten?

Unterhalb des Eingabefeldes für die URLs kannst du Zugangsdaten eintragen, wenn die URLs diese erfordern. Unterstützt wird das Login für:

* AuthBasic via HTTP/HTTPS
* FTP
* SFTP
* SSH

Zusätzlich gibt es auch Unterstützung für einzelne Dienste, die eine eigene Authentifizierung erfordern:

* AWS S3
* Dropbox
* Google Drive
* Google Cloud Storage
* WebDav

Und auch für Dienste ohne Authentifizierung:

* Lokales Verzeichnis
* Inhalt von ZIP-Dateien
