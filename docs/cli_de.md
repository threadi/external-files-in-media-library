# WP CLI Kommandos

Das Plugin stellt eine Reihe von WP CLI Kommandos bereit.

## Liste aufrufen

`wp eml`

## Hilfe fragen

`wp eml ask "<Frage>" [--user=<ID>]`

Beantwortet eine Frage zu diesem Plugin oder erklärt eine Fehlermeldung. Ist WordPress mit einer KI verbunden, kommt eine
ausformulierte Antwort, sonst werden die Hilfetexte durchsucht. Mit `--user` werden die Einstellungen einbezogen und die
Sprache dieses Benutzers verwendet.

## Import

`wp eml import <URL> [--login=<value>] [--password=<value>] [--queue] [--real_import] [--use_dates] [--use_specific_date=<value>]`

Parameter:

* <URL> zum Importieren in die Mediathek.
* [--login=<Wert>] - Legt das Login fest, die für alle hinzugefügten URLs verwendet werden soll.
* [--password=<Wert>] - Legt das Passwort fest, das für alle hinzugefügten URLs verwendet werden soll.
* [--queue] - Fügt die angegebenen URLs zur Warteschlange hinzu.
* [--real_import] – Importiert Dateien von URLs als echte Dateien, die nicht mit einer externen URL verknüpft sind.
* [--use_dates] – Verwendet die Daten der externen Quelle.
* [--use_specific_date=<Wert>] – Verwendet ein bestimmtes Datum für jede Datei.

## Löschen

`wp eml delete [<URLs>]`

Löscht die angegebenen URLs aus der Mediathek.

## Log bereinigen

`wp eml clear_log`

## Verfügbarkeit prüfen

`wp eml check`

## Hosting auf lokal umstellen

Speichert externe Dateien lokal in der Mediathek, sodass sie von deiner Website ausgeliefert werden. Ohne URLs werden alle externen Dateien umgestellt. Dateien mit Zugangsdaten und Dateien von Services, die das nicht unterstützen, behalten ihr Hosting.

`wp eml switch_to_local [<URLs>]`

## Hosting auf extern umstellen

Liefert lokal gespeicherte externe Dateien wieder von ihrer externen Quelle aus. Ohne URLs werden alle externen Dateien umgestellt. Dateien von Services, die das nicht unterstützen, bleiben lokal gespeichert.

`wp eml switch_to_external [<URLs>]`

## Plugin zurücksetzen

Das folgende Kommando führt zuerst die Kommandos beim Löschen des Plugins aus. Danach wird eine Installation ausgeführt.

Abhängig von deinen Einstellungen im Plugin werden dabei ggfs. vorhandene Dateien aus deiner Mediendatenbank entfernt. Exportierte Dateien werden vorher als lokale Dateien an ihren ursprünglichen Pfad zurückgeholt und nie gelöscht. Lässt sich eine davon nicht zurückholen, wird das Plugin nicht zurückgesetzt. Mit `--force` wird es trotzdem zurückgesetzt, die nicht zurückgeholten Dateien bleiben dann exportierte Dateien.

`wp eml reset_plugin [--force]`

Diese Funktion kann auch im Backend unter Einstellungen > Externe Dateien in der Mediathek > Erweitert ausgeführt werden.

## Externe Quelle hinzufügen

`wp eml add_external_source <Name> --type=<value> --fields=<value>`

Parameter:
* <Name> – Der zu verwendende Name.
* [--type=<value>] – Legt den Typ fest, z. B. „ftp“.
* [--fields=<value>] – Legt die Konfiguration als JSON-Zeichenfolge in einer Zeile fest. Das Format hängt vom verwendeten Typ ab.

## Externe Quelle löschen

`wp eml delete_external_source <Namen>`

Parameter
* <Namen> – Die Namen der zu löschenden externen Quellen.

Externe Quellen, auf die Dateien der Mediathek exportiert wurden, werden nicht gelöscht: Eine Warnung nennt sie.

## Externe Quellen synchronisieren

Führt die Synchronisation der angegebenen externen Quellen direkt aus. Die Synchronisation muss in den Einstellungen aktiviert sein.

`wp eml sync <Namen>`

Parameter:
* <Namen> – Die Namen der externen Quellen, wie sie beim Hinzufügen verwendet wurden (z. B. die URL des Verzeichnisses).

Externe Quellen, deren Synchronisation bereits läuft, werden mit einer Warnung übersprungen.

## Synchronisierte Dateien löschen

Entfernt die Dateien, die aus den angegebenen externen Quellen synchronisiert wurden, aus der Mediathek. Die Dateien in den externen Quellen bleiben unverändert. Die Synchronisation muss in den Einstellungen aktiviert sein.

`wp eml delete_synced_files <Namen>`

Parameter:
* <Namen> – Die Namen der externen Quellen, wie sie beim Hinzufügen verwendet wurden.

## Exportstatus ändern

`wp eml change_export_state <Names> [--enable] [--disable]`

Parameter:
* <Names> – Liste der Namen der zu ändernden externen Quellen.
* [--enable] – Markierung, um die angegebenen Namen für den Export zu aktivieren.
* [--disable] – Markierung, um die angegebenen Namen für den Export zu deaktivieren.

## Warteschlange abarbeiten

Importiert die in der Warteschlange wartenden URLs direkt, z. B. wenn WP-Cron deaktiviert ist. URLs von Importen, die im Hintergrund laufen, werden von diesen Importen abgearbeitet.

`wp eml process_queue`

## Warteschlange bereinigen

Dadurch werden fehlerhafte URLs aus der Warteschlange entfernt.

`wp eml cleanup_queue`

## Listen mit URLs aufräumen

Dadurch werden die CSV- und XML-Dateien gelöscht, die über den CSV- oder XML-Service hochgeladen oder heruntergeladen und seit der eingestellten Anzahl an Tagen nicht mehr verwendet wurden. Die zuletzt heruntergeladene Version einer als externe Quelle gespeicherten URL bleibt immer erhalten.

`wp eml cleanup_lists`

Optionale Parameter:

* `--service=csv` oder `--service=xml`, um nur die Dateien eines Services aufzuräumen
* `--days=3`, um Dateien zu löschen, die seit 3 Tagen nicht verwendet wurden (statt des Werts aus den Einstellungen)
* `--force`, um das Aufräumen auch auszuführen, wenn es in den Einstellungen deaktiviert ist
* `--dry-run`, um nur anzuzeigen, welche Dateien gelöscht würden

## Warteschlange löschen

Dadurch werden alle Einträge in der Warteschlange gelöscht.

`wp eml clear_queue`

## Mediendateien exportieren

Dadurch werden alle lokalen Dateien der Mediathek, die noch nicht exportiert sind und deren Dateityp in den Plugin-Einstellungen erlaubt ist, in die externen Quellen mit aktiviertem Export exportiert. Das ist derselbe Export wie über den Button „Vorhandene Dateien exportieren“ in den Export-Einstellungen, nur werden alle Dateien direkt exportiert. Dateien, die nicht exportiert werden konnten, bleiben lokal, sind in der Mediathek markiert und stehen als Fehler in der Warteschlange.

`wp eml export`

## Größen exportierter Bilder exportieren

Dadurch werden die Größen von Bildern, die ohne sie exportiert wurden, in ihre externen Quellen exportiert, sofern deren Dienste das unterstützen. Die Größen werden aus der lokalen Kopie eines Bildes oder aus dem aus seiner externen Quelle heruntergeladenen Bild erzeugt. Das ist dasselbe wie über den Button „Größen jetzt exportieren“ in den Export-Einstellungen, nur werden alle Bilder direkt verarbeitet.

`wp eml export_sizes`

## Exportierte Dateien zurückholen

Dadurch werden alle exportierten Dateien als lokale Dateien an ihren ursprünglichen Pfad in der Mediathek zurückgeholt, z. B. bevor du das Plugin deaktivierst. Die Dateien werden aus ihren externen Quellen heruntergeladen, ihre Größen werden neu erzeugt, und danach sind sie normale lokale Dateien. Deine Inhalte funktionieren so auch ohne das Plugin. Der Export wird dafür ausgeschaltet. Das ist dasselbe Zurückholen wie über den Button „Exportierte Dateien zurückholen“ in den Export-Einstellungen, nur werden alle Dateien direkt zurückgeholt. Dateien, die nicht zurückgeholt werden konnten, bleiben exportierte Dateien und stehen als Fehler in der Warteschlange.

`wp eml localize [--delete-on-target]`

* [--delete-on-target] - Löscht danach die Kopien in den externen Quellen. Ohne diese Angabe bleiben sie erhalten.

## Lokale Kopien exportierter Dateien entfernen

Dadurch werden die lokalen Kopien exportierter Dateien gelöscht, deren lokale Dateien beim Export behalten wurden (Einstellung „Lokale Dateien nicht löschen“), z. B. um Speicherplatz freizugeben. Jede Datei wird vorher aus ihrer externen Quelle geladen, ihre lokale Kopie wird nur gelöscht, wenn das klappt. Größen, Originalbilder und Varianten (z. B. WebP) werden nur gelöscht, wenn sie in der externen Quelle liegen. Von anderen Offload-Plugins übernommene Dateien behalten ihre lokalen Dateien. Das ist dasselbe wie über den Button „Lokale Kopien entfernen“ in den Export-Einstellungen, nur werden alle Dateien direkt bearbeitet. Dateien, die ihre lokalen Kopien behalten haben, stehen als Fehler in der Warteschlange.

`wp eml delete_local_copies`

## Arbeitskopien für Bildoptimierer

Bildoptimierer brauchen die lokalen Dateien der Bilder. „create“ legt lokale Arbeitskopien aller exportierten Bilder an, die weiter aus ihren externen Quellen ausgeliefert werden: das Bild, seine Größen, sein Original und früher gespeicherte Sicherungen der Bildoptimierer, jeweils an ihrem ursprünglichen Pfad. Danach startest du die Massenoptimierung deines Bildoptimierers. „finish“ exportiert die geänderten und neuen Dateien aller Arbeitskopien (optimierte Dateien unter ihrem Namen, neue Dateien wie WebP und die Sicherungen des Bildoptimierers) und entfernt die lokalen Dateien. Arbeitskopien werden von selbst abgeschlossen, sobald ein Bildoptimierer das Ende seiner Arbeit an einem Bild meldet (EWWW Image Optimizer, Imagify, ShortPixel, TinyPNG, Smush). „status“ zeigt die Anzahl der Bilder mit und ohne Arbeitskopie. Das ist dasselbe wie über die Buttons „Exportierte Bilder für Bildoptimierer vorbereiten“ und „Optimierte Bilder exportieren“ in den Export-Einstellungen, nur werden alle Bilder direkt verarbeitet.

`wp eml working_copies <create|finish|status>`

## Dateien in Inhalten

Durchsucht deine Inhalte nach Dateien, die per URL eingebunden sind (siehe [Dateien in deinen Inhalten](content-files_de.md)). „start“ durchsucht alle Inhalte und wartet auf das Ende, „status“ zeigt das Ergebnis der letzten Suche. Deine Inhalte werden nicht geändert.

`wp eml content_scan <start|status>`

Die gefundenen Dateien mit ihren IDs anzeigen, standardmäßig nur die auf anderen Servern:

`wp eml content_files list [--case=<case>] [--status=<status>] [--format=<format>]`

* [--case] - Nur diese Fälle anzeigen, mit Komma getrennt. A: auf einem anderen Server, B: auf einem anderen Server und auch in der Mediathek, C: Datei der Mediathek, D: lokale Datei, die nicht in der Mediathek ist, E: bereits eine externe Datei. Standard: A,B
* [--status] - Nur Dateien mit diesem Status anzeigen: „open“, „unconfirmed“, „active“, „ignored“ oder „failed“
* [--format] - „table“, „csv“, „json“, „yaml“, „ids“ oder „count“

Eine Aktion für eine oder mehrere Dateien ausführen oder für alle, bei denen sie möglich ist:

`wp eml content_files <import|deliver|stop|export|ignore|unignore> <id>...`

`wp eml content_files import --all`

Bei „import“ berücksichtigt die Option `--all` nur offene Dateien auf anderen Servern.

## Hauptseite oder Kopie

Zeigt, ob diese Website die Hauptseite oder eine Kopie davon ist (z. B. eine Staging-Seite). Auf einer Kopie werden keine Dateien in externe Quellen exportiert oder dort gelöscht, und zeitgesteuerte Synchronisierungen pausieren.

`wp eml site status`

Diese Website als Hauptseite festlegen, z. B. nach dem Umzug der Live-Seite auf eine neue Domain oder im Deployment:

`wp eml site main`

Diese Website als Kopie bestätigen (der Schutz bleibt aktiv, der Hinweis im Backend wird ausgeblendet):

`wp eml site copy`

## Umzug von anderen Offload-Plugins

Zeigt den Stand des Umzugs von Dateien anderer Offload-Plugins (siehe [Umzug](migration_de.md)):

`wp eml migration status`

Einen laufenden Umzug ohne Zeitlimit fortsetzen, z. B. wenn WP-Cron abgeschaltet ist:

`wp eml migration run`

Den Umzug aller Dateien oder eines einzelnen Anhangs rückgängig machen. Die Dateien werden dann wieder mit ihren lokalen Dateien und den Daten des anderen Plugins genutzt, aktiviere das andere Plugin danach wieder:

`wp eml migration revert`

`wp eml migration revert --attachment=42`

## Zentrale Mediatheken in einer Multisite

Die zentralen Mediatheken eines Multisite-Netzwerks verwalten (siehe [Multisite](multisite_de.md)):

`wp eml network status`

`wp eml network join 3 2`

`wp eml network visibility 1 42 only --sites=2,3`

`wp eml network usage 1 42`

`wp eml network sync 3`

`wp eml network transfer-local 3 4`

`wp eml network unused 1 --check`

`wp eml network duplicates 1 --merge`

`wp eml network move 1 5`

`wp eml network fix-addresses --dry-run`

`wp eml network digest`

`wp eml network run`
