# Import von lokalem Verzeichnis

Hier wird beschrieben wie du Dateien von einem lokalen Verzeichnis auf dem Hosting des Projektes importieren kannst.

## Voraussetzungen

Du benötigst von dem Verzeichnis lediglich den absoluten Pfad. Du kannst den ggfs. unter Werkzeuge > Website-Zustand > Info sehen.

## Hinweis

Der absolute Pfad muss mit führendem `file://` angegeben werden.

Beispiel: `file:///var/www/website/httpdocs/picture.png`

## Berechtigungen

Nur Benutzer mit der Berechtigung für den Dienst „Lokales Server-Verzeichnis“ (Einstellungen → „Erweitert“ → „Berechtigungen“) können lokale Dateien importieren, auch wenn sie den Pfad direkt als URL angeben oder in die Warteschlange legen. Anfragen ohne angemeldeten Benutzer (z. B. geplante Synchronisierungen und WP-CLI) und der Hook `efml_add_url` sind davon nicht betroffen. Nur Dateien unterhalb des erlaubten Basisverzeichnisses (das Document Root deines Hostings, siehe den Hook `efml_file_base`) lassen sich importieren und werden in der Ansicht lokaler Verzeichnisse angezeigt.
