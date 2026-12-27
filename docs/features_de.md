# Was ist möglich?

External Files in Media Library kann mehr, als einzelne URLs in deine Mediathek aufzunehmen. Diese Seite zeigt die Funktionen nach Zielen geordnet und führt dich zu den Einstellungen und zur ausführlichen Dokumentation.

**Du weißt nicht, wo du anfangen sollst?** Der Schnellstart führt dich Schritt für Schritt durch die häufigsten Aufgaben und richtet alles für dich ein: Medien → „Externe Dateien hinzufügen“ → „Schnellstart“. Siehe [Schnellstart](setup_de.md).

## Ich möchte …

### … Dateien von anderen Orten in meiner Mediathek nutzen

Füge Dateien über ihre URL hinzu oder wähle einen Dienst, z. B. FTP, Dropbox, YouTube, eine andere WordPress-Website oder mit Erweiterungen AWS S3, Google Drive oder WebDAV. Die Dateien nutzt du wie lokale Dateien, sie bleiben aber an ihrer externen Quelle.

Bilder, die Browser direkt von ihrer externen Quelle laden (ohne den Proxy deiner Website), bekommen ihre Maße beim Import: Dafür wird nur der Anfang der Datei geladen (oder die Datei, die der Import ohnehin lädt, z. B. von einem FTP-Server). Ihre Größen (Vorschaubild, Mittel, die Größen deines Themes …) nutzen das Originalbild mit den Maßen, die WordPress für die Größe berechnen würde. So bekommen `<img>`-Tags, SEO-Plugins und die REST API die richtige Breite und Höhe. Bei Bildern, die vor Version 6.2.0 ohne Proxy importiert wurden, sind keine Maße gespeichert: Ihre Größen nutzen wie bisher die Maße der Größen aus den Einstellungen. Über den Proxy entstehen die Größen beim ersten Aufruf in seinem Cache aus dem Originalbild, so wie WordPress sie erzeugt (zugeschnitten oder proportional), immer im Format des Originalbilds.

Alternativtext, Beschriftung und Beschreibung werden von der Quelle übernommen, wenn sie diese hat: von einer anderen WordPress-Website über ihre REST API, von einer anderen Website des Netzwerks und die Beschriftung aus den IPTC-Daten von Bildern (auch ohne Proxy). Der Titel einer Datei ist immer ihr Dateiname, da der Proxy ihn in der URL der Datei nutzt (z. B. `/emlproxy/bild.jpg`). Synchronisierungen aktualisieren diese Werte, außer du hast sie in deiner Mediathek geändert: Deine Änderungen bleiben erhalten. Kopien einer Datei (z. B. ihre Übersetzungen mit Polylang) behalten ihre eigenen Werte.

* Im Backend: Medien → „Externe Dateien hinzufügen“ oder „Neue Mediendatei hinzufügen“
* Dokumentation: [Schnellstart](quickstart_de.md), [Protokolle](protocols_de.md), [Import einzelner Dateien und Verzeichnisse](import/directories_de.md)
* Im Medien-Dialog der Editoren: die Reiter „Von URL einfügen“ und „Aus externer Quelle“, siehe [Medien-Dialog](media-dialog_de.md)

### … externe Dateien in meinen Inhalten finden und über meine Website ausliefern

Bilder und andere Dateien, die in deinen Inhalten per URL eingebunden sind, laden die Browser deiner Besucher direkt vom fremden Server. Das Plugin findet sie in Beiträgen, Seiten, Templates, Widgets und den Daten von über 20 Pagebuildern. Du entscheidest je Datei, ob sie über deine Mediathek ausgeliefert werden soll. Deine Inhalte werden dabei nie geändert, nur die URLs in ihrer Ausgabe.

* Im Backend: Medien → „Externe Dateien hinzufügen“ → „Dateien in Inhalten finden“ (ab WordPress 7.0) oder über den Schnellstart
* Dokumentation: [Dateien in deinen Inhalten](content-files_de.md)

### … Verzeichnisse automatisch abgleichen

Speichere ein Verzeichnis als externe Quelle und lass neue, geänderte und gelöschte Dateien in einem Intervall deiner Wahl abgleichen. Große Verzeichnisse mit tausenden Dateien werden im Hintergrund importiert. Optional werden auch die Dateien von Unterverzeichnissen abgeglichen. Solange die Synchronisierung einer externen Quelle läuft, wird sie nicht erneut gestartet (z. B. durch ihr Intervall oder durch „Jetzt“): Die laufende Synchronisierung wird abgeschlossen.

* Im Backend: Medien → „Deine externen Quellen“, Einstellungen → „Synchronisierung“

**Vorschau:** Synchronisierst du eine externe Quelle manuell, siehst du vorher, was passieren würde: wie viele Dateien hinzugefügt, aktualisiert und entfernt würden, welche Dateien nicht verarbeitet werden können (z. B. weil ihr Dateityp nicht erlaubt ist) und wie viele unverändert bleiben. Du wählst, welche dieser Änderungen ausgeführt werden. Unveränderte Dateien werden nicht erneut geladen.

* Die Vorschau liest nur die Liste der Dateien, sie lädt und ändert nichts. Probleme beim Herunterladen einer Datei sind deshalb erst danach sichtbar.
* Eine Datei gilt als geändert, wenn ihre Größe oder ihr Änderungsdatum von der letzten Synchronisierung abweicht. Bei Dateien, die vor Version 7.0.0 synchronisiert wurden, ist die erste Vorschau eine Schätzung.
* Dateien werden nur entfernt, wenn „Lösche nicht verwendete Dateien“ in den Einstellungen aktiv ist, und nur solche, die du in der Vorschau gesehen hast.
* Die Vorschau gibt es für Dienste, die eine Liste ihrer Dateien liefern: FTP, SFTP, DropBox und die Erweiterungen für S3, Google Cloud Storage, Google Drive und WebDAV. Bei allen anderen bestätigst du nur die Synchronisierung.
* Die geplante Synchronisierung, WP CLI und die Abilities führen alle Änderungen ohne Vorschau aus, auch solche, die du vorher abgewählt hast.
* Deaktiviere die Vorschau für alle in den Einstellungen → „Synchronisierung“ → „Vorschau anzeigen“, für einzelne Rollen in den „Berechtigungen für Werkzeuge“ oder nur für dich mit „Vorschau deaktivieren“ im Dialog. „Vorschau aktivieren“ im selben Dialog zeigt sie wieder.
* Dokumentation: [Verzeichnisse](import/directories_de.md)

### … prüfen, warum eine Verbindung nicht funktioniert

Der Verbindungstest prüft eine externe Quelle Schritt für Schritt und zeigt in verständlichen Worten, ob du Dateien importieren und exportieren kannst, was nicht funktioniert und was du tun kannst.

* Im Backend: Medien → „Deine externen Quellen“, Aktion „Verbindung prüfen“. Er wird auch angeboten, wenn eine externe Quelle nicht geladen werden konnte, in der Vorschau von Synchronisierungen und im Dashboard-Widget. In einer geöffneten externen Quelle prüft „Verbindungstest ausführen“ das geöffnete Verzeichnis.
* Geprüft wird, ob der Server erreichbar ist, die Zugangsdaten gültig sind, das Verzeichnis lesbar ist, eine Datei hochgeladen, heruntergeladen und gelöscht werden kann, exportierte Dateien öffentlich erreichbar sind und genug Speicherplatz frei ist.
* Dafür wird eine kleine Textdatei hochgeladen und wieder gelöscht. Ist das nicht möglich, wird stattdessen eine kleine vorhandene Datei heruntergeladen, sodass der Import trotzdem geprüft wird.
* Eine Verbindung, die nur lesen darf, ist für Importe in Ordnung: Der Test zeigt das als Einschränkung, nicht als Fehler.
* Verfügbar für lokale Verzeichnisse, FTP, SFTP (nur Import), Dropbox und die Erweiterungen für S3, Google Cloud Storage, Google Drive und WebDAV. Der Speicherplatz wird nur geprüft, wenn der Dienst ihn nennt: Dropbox, Google Drive, lokale Verzeichnisse und manche WebDAV-Server (z. B. Nextcloud).
* „Technische Details“ enthält einen Text ohne Zugangsdaten für den Support.

### … externe Quellen mit anderen Benutzern teilen

Administratoren können einzelne externe Quellen für Rollen und Benutzer freigeben, z. B. den Dropbox-Ordner mit den Pressebildern für alle Redakteure. Diese Benutzer können die Quelle öffnen und Dateien daraus importieren, auch im Medien-Dialog der Editoren. Synchronisierung, Export, Umbenennen, Löschen und Speichern einer eigenen Kopie bleiben dem Besitzer und den Administratoren vorbehalten.

* Im Backend: Medien → „Deine externen Quellen“, Aktion „Freigeben“ im Menü der Quelle
* Fehlt die Aktion: Aktiviere sie in den Einstellungen → „Allgemeine Einstellungen“ → „Optionen für den Umgang mit Dateien“ → „Zusätzliche Aktionen für externe Quellen“.
* Voraussetzung: Die Benutzer dürfen externe Dateien und den Dienst der Quelle verwenden (Einstellungen → „Berechtigungen“). Der Dialog zeigt, wem die Berechtigung für den Dienst noch fehlt.
* Die Zugangsdaten werden den Benutzern nicht angezeigt und nur für Dateien dieser Quelle verwendet.
* Bei FTP, SFTP, WebDAV, Dropbox und lokalen Verzeichnissen gilt die Freigabe nur für das gespeicherte Verzeichnis. Bei Diensten ohne feste Pfade, z. B. AWS S3, Google Cloud Storage und Google Drive, zeigt die Quelle ebenfalls nur ihr Verzeichnis. Wer die genaue Adresse einer anderen Datei im selben Bucket bzw. Konto kennt, kann sie aber importieren. Verwende dort eigene Zugangsdaten mit eingeschränkten Rechten.
* Hat in Dropbox jeder Benutzer seine eigene Verbindung, wird für eine freigegebene Quelle die Verbindung ihres Besitzers genutzt.
* Nutzt die Website eine gemeinsame Dropbox-Verbindung, kann jeder Benutzer mit der Berechtigung für Dropbox das ganze Konto öffnen, auch ohne Freigabe. Um nur einzelne Ordner zu teilen, stelle Dropbox auf eine Verbindung je Benutzer um.
* Eine beendete Freigabe verhindert neue Zugriffe auf die Quelle. Bereits importierte Dateien bleiben in der Mediathek.

### … meine Medien auslagern und Speicherplatz sparen

Exportiere neue Uploads und vorhandene Dateien zu einer externen Quelle, z. B. zu AWS S3 und S3-kompatiblen Speichern (Hetzner, IONOS, Wasabi …), Google Cloud Storage, FTP, Dropbox oder WebDAV. Danach werden sie als externe Dateien genutzt und belegen keinen Platz mehr auf deinem Hosting. Auf Wunsch werden die Dateien nach Jahr und Monat in Ordner sortiert. Mit dem Platzhalter für den Zeitstempel in der Ordnerstruktur nutzt du die Objekt-Versionierung: Jeder Export bekommt eine eigene URL, so werden veraltete Stände in CDNs und Browsern umgangen.

Browser und CDNs dürfen die Dateien zwischenspeichern: AWS S3, S3-kompatible Speicher und Google Cloud Storage speichern mit jeder exportierten Datei den Header „Cache-Control“ (ein Tag, mit Objekt-Versionierung eine Woche, änderbar über den Hook `efml_export_cache_control`; Dateien ohne Direktzugriff beim Anbieter bekommen keinen). Dateien, die über den Proxy deiner Website ausgeliefert werden, dürfen ebenfalls einen Tag zwischengespeichert werden, aber nicht länger, als der Proxy sie vorhält, wenn ihre URL ihre Version enthält: WordPress hängt sie an die URLs, die es für die Ausgabe erzeugt (z. B. im `srcset` und für Beitragsbilder), und sie ändert sich mit jeder Änderung der Datei (z. B. durch einen Bildoptimierer), damit Browser geänderte Dateien sofort laden (Hook `efml_proxy_file_version`). URLs ohne Version (z. B. in deinen Inhalten gespeichert) werden bei jeder Verwendung geprüft: Browser fragen nach, ob sich die Datei geändert hat, und bekommen ohne Änderung nur eine kurze Antwort statt der Datei (Zwischenspeichern änderbar über den Hook `efml_proxy_cache_control`). Dateien ohne Direktzugriff beim Anbieter und geschützte Downloads von WooCommerce speichert nur der Browser des Besuchers zwischen, nie ein CDN.

Mit der Option „Export im Hintergrund“ in den Export-Einstellungen werden neue Uploads nicht während des Uploads exportiert, sondern gleich danach im Hintergrund, die ältesten zuerst; bis dahin werden sie als lokale Dateien genutzt. Dateien ab 50 MB (z. B. Videos oder Downloads) werden immer so exportiert, damit Zeitlimits des Webservers den Upload nicht abbrechen (Größe änderbar über den Hook `efml_export_large_file_size`, 0 schaltet das ab). Große Dateien werden als Stream gelesen und in Teilen hochgeladen, wo der Dienst das unterstützt (z. B. AWS S3 und S3-kompatible Speicher ab 16 MB, Dropbox, Google Drive, Google Cloud Storage). Mit der Erweiterung „Export nach Dateigröße“ in den Export-Einstellungen kannst du den Export auf Dateien mit einer Mindest- oder Höchstgröße beschränken, global und je externer Quelle: Das Protokoll nennt bei jeder nicht exportierten Datei ihre Größe und die Grenze, die Mediathek markiert diese Dateien. Dateien, die schon in deiner Mediathek liegen, exportierst du mit einem Klick: Einstellungen → „Export“ → „Vorhandene Dateien exportieren“. Sie werden nicht exportiert, wenn andere Plugins nur ihre Größen neu erzeugen (z. B. zum Neuberechnen der Vorschaubilder oder zum Entfernen eines Wasserzeichens), damit diese Plugins weiter mit ihren lokalen Dateien arbeiten können (Hook `efml_export_is_upload`). Sie werden nacheinander im Hintergrund exportiert, den Fortschritt siehst du in der Admin-Leiste. Ein Klick darauf öffnet die Warteschlange, dort siehst du jede Datei und kannst Dateien, die nicht exportiert werden konnten, erneut exportieren. Der Schnellstart bietet das ebenfalls als Option an. In der Mediathek zeigt der Filter für externe Dateien (Listen- und Rasteransicht) die Dateien, die auf ihren Export warten („Wird exportiert“) oder deren Export fehlgeschlagen ist („Export fehlgeschlagen“). In der Listenansicht haben solche Dateien die Aktionen „Jetzt exportieren“, die sie sofort exportiert, und „Fehler anzeigen“, die das Protokoll mit den Fehlern dieser Datei öffnet.

Bilder werden zusammen mit ihren Größen und ihrem Original exportiert, wenn der Dienst der externen Quelle das unterstützt (lokales Verzeichnis, FTP, Dropbox, AWS S3 und S3-kompatible Speicher, Google Cloud Storage, WebDAV, Google Drive). Die Größen werden genau wie die Bilder selbst ausgeliefert: über den Proxy deiner Website, wenn er für Bilder aktiviert ist, sonst aus der externen Quelle. Deine Bilder bekommen ein `srcset` mit ihren Größen. Dateien ohne Direktzugriff beim Anbieter liefern ihre Größen immer über den Proxy aus. Bilder, die schon früher exportiert wurden, bekommen ihre Größen über Einstellungen → „Export“ → „Größen exportierter Bilder exportieren“. Erzeugst du die Größen exportierter Bilder neu, z. B. mit `wp media regenerate` oder den Plugins „Regenerate Thumbnails“, „Force Regenerate Thumbnails“, „Regenerate Thumbnails Advanced“ oder „Perfect Images“ (siehe [andere Plugins](plugins_de.md)), lädt das Plugin dafür kurz das Originalbild herunter, exportiert die neuen Größen und entfernt die lokalen Dateien wieder. Ersetzte Größen bleiben in der externen Quelle, weil deine Inhalte sie noch nutzen könnten, und werden mit dem Bild gelöscht. Das gilt auch für den Bildeditor von WordPress (Zuschneiden, Drehen, Skalieren und „Bild wiederherstellen“): Das bearbeitete Bild wird unter seinem neuen Namen exportiert, die bisherigen Dateien bleiben als Sicherung in der externen Quelle. Auch der Block-Editor kann exportierte Bilder zuschneiden und drehen. Plugins, die Dateien umbenennen, werden ebenfalls unterstützt: „Media File Renamer“ mit jeder externen Quelle, andere Plugins, wenn sie die Dateien erreichen (z. B. mit dem lokalen Verzeichnis als externer Quelle oder mit nach dem Export behaltenen lokalen Kopien). Die umbenannten Dateien werden exportiert, die bisherigen in der externen Quelle gelöscht. Löschst du eine exportierte Datei, wird sie überall gelöscht: in jeder externen Quelle, in die sie exportiert wurde (auch wenn ihr Export inzwischen ausgeschaltet ist), mit ihren Größen und früheren Dateien, und ihre lokalen Kopien. Dateien, die gerade nicht gelöscht werden können (z. B. weil die Erweiterung des Dienstes nicht aktiv ist), werden später über die Warteschlange gelöscht (Einstellungen → „Status“ → „Warteschlange“), mit wachsenden Wartezeiten zwischen den Versuchen (5 Minuten, 15 Minuten, 1 Stunde, danach alle 4 Stunden). Dateien, die es auf der externen Quelle nicht mehr gibt (z. B. weil du sie dort gelöscht hast), gelten als gelöscht. Schlägt der Export eines neuen Uploads fehl (z. B. weil die externe Quelle kurz nicht erreichbar ist oder viele Dateien auf einmal hochgeladen werden), bleibt die Datei lokal und wird über die Warteschlange erneut exportiert, noch zweimal nach 5 und nach 15 Minuten; Größen, die nicht exportiert werden konnten, werden dreimal im Abstand von 10 Minuten erneut exportiert. Ist ein Plugin aktiv, das die lokalen Dateien nach dem Upload optimiert oder umbenennt (Imagify, ShortPixel, Smush, EWWW Image Optimizer, TinyPNG, Converter for Media, Media File Renamer), werden neue Uploads 5 Minuten später exportiert, damit die optimierten bzw. umbenannten Dateien exportiert werden. Bildoptimierer, die neben deinen Bildern Varianten in modernen Formaten (WebP, AVIF) anlegen (Imagify, EWWW Image Optimizer, ShortPixel, TinyPNG, Converter for Media, Modern Image Formats), werden ebenfalls unterstützt: Die Varianten werden mit dem Bild und seinen Größen exportiert, mit ihm gelöscht und mit ihm zurückgeholt. Der Proxy liefert sie Browsern, die ihr Format unterstützen, unter derselben URL wie das Bild aus; ohne Proxy werden die Bilder in ihrem eigenen Format ausgeliefert. Bei Imagify und ShortPixel, die über ihre API optimieren, wartet der Export, bis sie das Ende der Optimierung melden. Uploads, deren Export noch wartet, zeigt die Mediathek mit „Wird exportiert“ an. Seit WordPress 7.1 erstellt der Block-Editor die Größen hochgeladener Bilder in deinem Browser: solche Uploads werden exportiert, sobald der Browser ihre Größen gespeichert hat (wird der Browser vorher geschlossen, nach einer Stunde mit auf dem Server erstellten Größen).

Dateien, die du vor ihrem Export in deine Inhalte eingefügt hast, funktionieren weiter: Ihre lokalen URLs (auch die ihrer Größen) werden bei der Ausgabe durch ihre aktuellen URLs ersetzt. Deine Inhalte in der Datenbank werden dabei nicht verändert. Das gilt auch für das Header- und Hintergrundbild deines Themes, die Template-Teile von Block-Themes (z. B. Header und Footer), das zusätzliche CSS und URLs in anderen Schreibweisen, die Pagebuilder nutzen (z. B. `https:\/\/…` in ihren Einstellungen oder `/wp-content/uploads/…` ohne Domain). Wo das Plugin die alte URL nicht ersetzen kann (z. B. im Block-Editor, direkt in Templates von Block-Themes oder in CSS-Dateien von Pagebuildern), leitet WordPress die Anfrage nach der gelöschten lokalen Datei auf ihre aktuelle URL weiter. Das klappt nur, wenn dein Webserver Anfragen nach fehlenden Dateien an WordPress weitergibt, was bei Apache und der üblichen Konfiguration von nginx der Fall ist; unter Werkzeuge → „Website-Zustand“ siehst du, ob es bei deiner Website funktioniert und wie du es behebst. Der Block-Editor und der klassische Editor zeigen diese Bilder in jedem Fall: Lassen sie sich über ihre alte URL nicht laden, werden sie mit ihrer aktuellen URL angezeigt, ohne dass sich deine Inhalte ändern.

Du willst das Auslagern beenden oder das Plugin deaktivieren? Hol die exportierten Dateien mit einem Klick zurück: Einstellungen → „Export“ → „Exportierte Dateien zurückholen“. Sie werden heruntergeladen und als lokale Dateien an ihrem ursprünglichen Pfad gespeichert, ihre Größen werden neu erzeugt. Danach sind sie normale lokale Dateien, und deine Inhalte funktionieren auch ohne das Plugin. Nur Bilder und Links, die du nach dem Export mit ihrer Proxy-URL eingefügt hast (z. B. `/emlproxy/bild.jpg`), brauchen das Plugin: Solange es aktiv ist, leitet der Proxy sie auf die lokale Datei weiter (auch für ihre Größen); füge solche Dateien in deinen Inhalten neu ein, um unabhängig vom Plugin zu sein. Dasselbe gilt für externe Dateien, die du als echte lokale Dateien gespeichert hast (echter Import). Der Export wird dafür ausgeschaltet, die Kopien in den externen Quellen bleiben erhalten oder werden gelöscht, wie du es wählst. Deaktivierst du das Plugin, während es exportierte Dateien gibt, bietet dir ein Dialog vorher das Zurückholen an. Auch bei der Deinstallation und beim Zurücksetzen des Plugins werden exportierte Dateien zurückgeholt und nie gelöscht. Externe Dateien (z. B. über ihre URL hinzugefügte Dateien) werden bei der Deinstallation standardmäßig aus der Mediathek gelöscht: Einstellungen → „Erweitert“ → „Plugin“ → „Delete external files on uninstallation“. Schaltest du diese Option aus und „Switch external files to local hosting during uninstallation“ ein, werden sie stattdessen als lokale Dateien gespeichert; sind beide Optionen aktiv, werden die Dateien gelöscht. Die Einstellungen, die Logs und die externen Quellen des Plugins werden bei der Deinstallation immer gelöscht.

Du willst nur einzelne Dateien dauerhaft lokal nutzen? Verwende in der Mediathek die Aktion „Als echte Datei importieren“ (englisch „Import as real file“) bei einer Datei oder als Mehrfachaktion. Das geht mit externen Dateien aller Dienste, die ihre Dateien herunterladen können. Eine bereits lokal gespeicherte Datei (z. B. aus Dropbox) verliert nur ihre externe Verbindung. Eine exportierte Datei wird an ihrem ursprünglichen Pfad wiederhergestellt und **ihre Kopie auf der externen Quelle gelöscht**. Ist der ursprüngliche Pfad inzwischen belegt, bekommt sie einen neuen Dateinamen. Beschränkungen des Zugriffs gelten danach nicht mehr. Dateien einer zentralen Mediathek und Dateien, die von einem anderen Offload-Plugin übernommen wurden, sind ausgenommen.

Du hast Dateien mit der Einstellung „Lokale Dateien nicht löschen“ exportiert und willst den Speicherplatz jetzt freigeben? Lösche ihre lokalen Kopien mit einem Klick: Einstellungen → „Export“ → „Lokale Kopien entfernen“. Jede Datei wird vorher aus ihrer externen Quelle geladen, ihre lokale Kopie wird nur gelöscht, wenn das klappt. Größen, Originalbilder und Varianten (z. B. WebP) werden nur gelöscht, wenn sie in der externen Quelle liegen; Bilder ohne exportierte Größen bekommen ihre Größen vorher exportiert. Von anderen Offload-Plugins übernommene Dateien behalten ihre lokalen Dateien. Die Dateien werden nacheinander im Hintergrund bearbeitet.

Du willst bereits exportierte Bilder nachträglich optimieren? Bildoptimierer brauchen die lokalen Dateien der Bilder, deshalb legt das Plugin für sie lokale Arbeitskopien an. Bei EWWW Image Optimizer passiert das von selbst, wenn du in der Mediathek bei einem Bild auf „Jetzt optimieren!“ bzw. „Erneut optimieren“ klickst. Für die Massenoptimierung aller Bildoptimierer, für einzelne Bilder der anderen Bildoptimierer und für „Original wiederherstellen“ von EWWW Image Optimizer (es braucht seine lokale Sicherung) legst du die Arbeitskopien vorher an: Einstellungen → „Export“ → „Exportierte Bilder für Bildoptimierer vorbereiten“. Die Bilder werden mit ihren Größen und ihrem Original an ihrem ursprünglichen Pfad lokal gespeichert, ebenso früher gespeicherte Sicherungen der Bildoptimierer; ausgeliefert werden die Bilder weiter aus ihren externen Quellen. Sobald der Bildoptimierer das Ende seiner Arbeit an einem Bild meldet (EWWW Image Optimizer, Imagify, ShortPixel, TinyPNG, Smush), werden seine geänderten und neuen Dateien exportiert: Optimierte Dateien ersetzen die gleichnamigen Dateien in der externen Quelle, neue Dateien (z. B. WebP oder AVIF) und die Sicherungen des Bildoptimierers (als `bild.ewww-backup.jpg`, `bild.imagify-backup.jpg` usw.) kommen dazu, und die lokalen Dateien werden entfernt. Sicherungen, die der Bildoptimierer nach einem Wiederherstellen entfernt, werden auch in der externen Quelle gelöscht. Unveränderte Dateien werden nicht erneut hochgeladen. Bildoptimierer ohne eine solche Meldung (z. B. Converter for Media) brauchen danach noch einen Klick: Einstellungen → „Export“ → „Optimierte Bilder exportieren“. Bilder mit Arbeitskopie sind in der Mediathek markiert. Die Arbeitskopien werden nacheinander im Hintergrund angelegt und abgeschlossen, per WP CLI mit `wp eml working_copies`. Auf Kopien deiner Website werden keine Arbeitskopien angelegt; vorher angelegte werden erst auf der Hauptseite abgeschlossen.

Kann die primäre externe Quelle für Exporte nicht genutzt werden (z. B. weil die Erweiterung ihres Dienstes deaktiviert wurde), werden keine Dateien exportiert, auch nicht zu den anderen externen Quellen. Sie bleiben lokale Dateien, ein Hinweis im Backend nennt den Grund. Brauchst du die externe Quelle nicht mehr, schalte ihren Export in der Liste deiner externen Quellen aus. Deine Einstellungen bleiben erhalten: Sobald der Grund behoben ist, funktioniert der Export wieder, und „Vorhandene Dateien exportieren“ holt die zwischenzeitlich hochgeladenen Dateien nach.

Du nutzt ein Plugin, das unbenutzte Medien sucht und löscht? Vorsicht: Löschst du eine exportierte Datei, wird sie auch auf ihren externen Quellen gelöscht. Externe Dateien haben keine lokale Datei, und ihre Verwendung über externe URLs können solche Plugins oft nicht erkennen, deshalb zeigen sie sie womöglich als unbenutzt oder defekt an. „Media Cleaner“ wird unterstützt: Es prüft exportierte Dateien über ihre früheren lokalen URLs in deinen Inhalten, aus externen Quellen importierte Dateien gelten immer als benutzt (Hook `efml_media_cleaner_check_external_files`), lokale Kopien und Arbeitskopien exportierter Dateien zeigt sein Dateisystem-Scan nicht an, und FTP-Quellen werden bei seinen Scans nicht angesprochen. Solange eine Datei im Papierkorb von Media Cleaner liegt, wird sie nicht ausgeliefert; stell sie dort wieder her, wenn du sie noch brauchst. Bei anderen Plugins dieser Art prüfe jede Datei, bevor du sie löschst. Wie andere Plugins mit externen Dateien arbeiten: [andere Plugins](plugins_de.md).

* Im Backend: Einstellungen → „Export“, danach den Export für eine externe Quelle aktivieren
* Dokumentation: [Verzeichnisse](import/directories_de.md) für die externen Quellen, die Dokumentationen der Erweiterungen für ihre Dienste

### … von einem anderen Offload-Plugin umsteigen

Dateien, die WP Offload Media, Advanced Media Offloader, Stowaway oder Offload Media – Cloud Storage ausgelagert haben, nutzt du ohne erneuten Upload als externe Dateien weiter. Lokale Kopien und die Daten des anderen Plugins bleiben erhalten.

* Im Backend: Schnellstart → „Von einem anderen Offload-Plugin umsteigen“
* Dokumentation: [Umzug](migration_de.md)

### … Direktzugriff beim Anbieter verhindern

Exportiere Dateien in Speicher, die nicht öffentlich sind. Niemand kann sie dort direkt laden, deine Website liefert sie über ihren Proxy oder über zeitlich begrenzte Links aus. Wer sie über deine Website laden darf, regelt deine Website, z. B. WooCommerce bei Downloads von Produkten.

* Im Backend: „Direktzugriff beim Anbieter verhindern“ in den Export-Einstellungen einer externen Quelle, Einstellungen → „Auslieferung“ → „Proxy“
* Dokumentation: [Direktzugriff beim Anbieter verhindern](private-files_de.md)

### … festlegen, wer die Dateien laden darf

Beschränke externe Dateien auf angemeldete Benutzer oder auf ausgewählte Rollen und Benutzer: für alle Dateien, für jede externe Quelle oder für einzelne Dateien. Alle anderen bekommen die Meldung, dass die Datei nicht gefunden wurde.

* Im Backend: Einstellungen → „Auslieferung“ → „Proxy“, Aktion „Zugriff auf Dateien“ bei einer externen Quelle (aktivierbar in den Einstellungen → „Allgemeine Einstellungen“ → „Optionen für den Umgang mit Dateien“), „Zugriff ändern“ bei einer Datei
* Dokumentation: [Wer externe Dateien laden darf](file-access_de.md)

### … Zugangsdaten aus der Datenbank heraushalten

Lege die Zugangsdaten der Dienste als Konstanten in deiner `wp-config.php` fest, auch für mehrere Verbindungen je Dienst (z. B. zwei FTP-Server).

* Im Backend: Einstellungen → „Dienste“ zeigt, welche Konstanten genutzt werden
* Dokumentation: [Zugangsdaten über Konstanten](constants_de.md)

### … sicher mit Kopien meiner Website arbeiten

Auf Kopien deiner Website (z. B. einer Staging-Website) werden keine Dateien zu externen Quellen exportiert oder dort gelöscht, geplante Synchronisierungen pausieren. Das passiert automatisch. Lesen und Ausliefern von Dateien ist davon nicht betroffen.

* Im Backend: Auf einer Kopie erscheint ein Hinweis, über den du sie auch als Hauptseite festlegen kannst
* Dokumentation: [WP CLI](cli_de.md) (`wp eml site`)

### … eine Mediathek für alle Websites einer Multisite nutzen

Wähle eine Website des Netzwerks als zentrale Mediathek, auch mehrere in Gruppen: Uploads der Websites werden dort gespeichert, die Websites nutzen ihre Dateien. Löschungen, neue Dateien und Änderungen an Beschriftung und Alternativtext kommen in allen Websites an. Du legst fest, welche Websites eine Datei nutzen und welche Websites Dateien löschen dürfen. Die zentrale Mediathek kann ihre Dateien zu einer externen Quelle exportieren (z. B. Dropbox oder Cloudflare R2), die dann der einzige Speicher der Dateien aller Websites ihrer Gruppe ist.

* Im Backend: Netzwerkverwaltung → Einstellungen → „External files“
* Dokumentation: [Multisite](multisite_de.md)

### … benachrichtigt werden, wenn etwas nicht stimmt

Das Plugin meldet sich per E-Mail oder in Slack, wenn etwas passiert. In einer Tabelle wählst du für jedes Ereignis, wohin die Nachricht geht. Standardmäßig ist nichts aktiv.

| Ereignis | Wann |
|---|---|
| Synchronisierung abgeschlossen | nach jeder erfolgreichen Synchronisierung |
| Synchronisierung fehlgeschlagen | die Dateien konnten nicht oder nicht vollständig gelesen werden, es wurden keine Dateien mehr gefunden oder die letzte Synchronisierung wurde abgebrochen, z. B. durch ein Zeitlimit |
| Verbindung zu einer externen Quelle verloren | tägliche Prüfung aller externen Quellen, die synchronisiert oder für den Export genutzt werden |
| Externe Dateien nicht mehr verfügbar | Ergebnis der regelmäßigen Prüfung der Verfügbarkeit (Intervall in den allgemeinen Einstellungen) |
| Speicherplatz wird knapp | tägliche Prüfung derselben externen Quellen, sofern der Dienst den freien Platz nennt: Dropbox, Google Drive, lokale Verzeichnisse und manche WebDAV-Server. Die Grenze ist einstellbar (Vorgabe 1.024 MB) |
| Import fehlgeschlagen oder abgebrochen | Importe im Hintergrund oder über die Warteschlange. Fehler im Import-Dialog siehst du direkt dort, und was du selbst abbrichst, wird nicht gemeldet |

* Ein Problem wird einmal gemeldet, nicht bei jeder Prüfung. Ist es gelöst, bekommst du eine kurze Nachricht. Was gleichzeitig auffällt, kommt in einer gemeinsamen Nachricht.
* **E-Mail:** Ohne eigene Adresse geht die Nachricht an die E-Mail-Adresse der Website-Administration. Aktivierst du E-Mails nach Synchronisierungen, wird auch die Option „E-Mail-Benachrichtigung“ in den Einstellungen der Synchronisierung aktiv. Damit kannst du je externer Quelle eine eigene Adresse festlegen. Sie erhält alle Nachrichten zu dieser Quelle und immer das Ergebnis ihrer Synchronisierungen. Deaktivierst du die Option, werden auch die E-Mails nach Synchronisierungen deaktiviert.
* Am Ende jeder E-Mail führt ein Link zu der Stelle, an der du sie abschalten kannst.
* **Eigene Gestaltung:** Kopiere `templates/notification-email.php` aus dem Plugin nach `external-files-in-media-library/notification-email.php` in deinem Child-Theme und passe sie dort an. Die verfügbaren Werte stehen am Anfang der Datei, mit der Testnachricht siehst du das Ergebnis. Hat deine Datei einen Fehler, wird die Vorlage des Plugins verwendet und der Fehler im Protokoll vermerkt.
* **Slack:** Lege in Slack eine App mit einem „Incoming Webhook“ für deinen Kanal an und trage dessen URL ein. Sie wird verschlüsselt gespeichert und nicht mit den Einstellungen exportiert.
* „Testnachricht senden“ prüft beide Wege. Kommt eine Nachricht nicht an, steht der Grund im Protokoll.
* Zugangsdaten und Parameter von URLs stehen nie in einer Nachricht. Auf Kopien deiner Website werden die externen Quellen nicht geprüft.
* Für Entwickler: Mit `efml_notification_channels` ergänzt du eigene Wege, mit `efml_notification_events` eigene Ereignisse und mit `efml_notification_email_recipient` änderst du die Empfänger.

Im Backend: Einstellungen → „Externe Dateien in der Mediathek“ → „Benachrichtigungen“

### … Aufgaben automatisieren

* [WP CLI](cli_de.md) für Importe, Synchronisierungen und Wartung
* [REST API](rest_de.md), um externe Dateien aus anderen Systemen zu verwalten
* [Abilities](abilities_de.md) für KI-Agenten und den MCP-Adapter

## Schnell finden

* **Schnellstart:** Medien → „Externe Dateien hinzufügen“ → „Schnellstart“ führt dich durch die häufigsten Aufgaben, siehe [Schnellstart](setup_de.md). Ihn sehen nur Administratoren.
* **Dienst wählen:** Medien → „Externe Dateien hinzufügen“ zeigt alle Dienste als Kacheln. Icons zeigen, welche Funktionen ein Dienst bietet (Synchronisierung, Export, kein Direktzugriff beim Anbieter, Zugangsdaten per Konstante). Mit dem Filter „Funktionen“ darüber zeigst du nur Dienste mit bestimmten Funktionen. Dienste aus Erweiterungen, die nicht aktiv sind, stehen unter „Weitere Dienste mit kostenlosen Erweiterungen“ und lassen sich dort installieren und aktivieren. Dienste, die zuerst eine Verbindung brauchen, zeigen den Button „Verbinden“. Warum manche Dienste eine Erweiterung brauchen, steht unter [Erweiterungen](extensions_de.md).
* **Ansicht der Dienste:** Seit WordPress 7.0 kannst du die Dienste durchsuchen, sortieren und zwischen Raster und Tabelle wählen. Das Zahnrad bietet weitere Einstellungen, z. B. die Größe der Kacheln. Deine Einstellungen werden für deinen Benutzer gespeichert, der Button zum Zurücksetzen der Ansicht stellt die Vorgaben wieder her. Ältere Versionen von WordPress zeigen einfache Kacheln mit dem Filter „Funktion“.
* **Ansicht deiner externen Quellen:** Seit WordPress 7.0 kannst du deine externen Quellen durchsuchen, sortieren und filtern, z. B. nach ihrem Dienst oder dem Zustand von Synchronisierung und Export, und zwischen Tabelle und Raster wählen. Die Spalten zeigen den Zustand von Synchronisierung und Export, ein Klick darauf öffnet die Einstellungen zum Aktivieren und Deaktivieren. „Synchronisieren“ startet die Synchronisierung sofort. Alle anderen Aktionen, z. B. eine externe Quelle umbenennen oder ihre Dateien löschen, stehen im Menü am Ende jeder Zeile, auch die Einstellungen. Die Aktionen „Freigeben“, „Zugriff auf Dateien“ und „Als JSON exportieren“ erscheinen nur, wenn du sie in den Einstellungen → „Allgemeine Einstellungen“ → „Optionen für den Umgang mit Dateien“ auswählst. Ist etwas nicht verfügbar, steht es in der Spalte und ein Klick erklärt den Grund. Deine Einstellungen werden für deinen Benutzer gespeichert. Benutzer sehen nur die Optionen, für die sie die Berechtigung haben, und nur ihre eigenen externen Quellen, Administratoren sehen alle. Ältere Versionen von WordPress zeigen eine Tabelle mit denselben Optionen.
* **Dashboard:** Das Widget „External files“ zeigt, was zu erledigen ist (z. B. Dateien, die nicht exportiert werden konnten oder nicht mehr verfügbar sind), was gerade läuft, deine nächsten Synchronisierungen und die Menge der externen Dateien. Ohne externe Dateien führt es Administratoren zum Schnellstart. Es erscheint nur, wenn du den Export oder die Synchronisierung nutzt oder etwas zu erledigen ist, und jeder Nutzer sieht nur, was er auch verwenden darf. Über „Ansicht anpassen“ kannst du es ausblenden.
* **Befehlspalette:** Drücke auf jeder Seite des Backends `Strg + K` (`Cmd + K` unter macOS) und gib z. B. „FTP“, „S3“, „Export“ oder den Namen einer deiner externen Quellen ein. Dienste werden auch unter anderen Namen gefunden, z. B. „Nextcloud“ für WebDAV oder „Hetzner“ für die S3-Erweiterung. Die Befehlspalette gibt es seit WordPress 6.9 auf allen Seiten des Backends. Sie findet auch einzelne Einstellungen, z. B. „Offload“ oder „Timeout“, und öffnet sie hervorgehoben.
* **Suche in den Einstellungen:** Das Feld oben rechts in den Einstellungen filtert beim Tippen die Einstellungen des aktuellen Reiters. Die Reiter zeigen die Zahl ihrer Treffer, eine Liste unter den Einstellungen die Treffer in anderen Reitern und Seiten des Plugins. Einstellungen, die erst sichtbar sind, wenn eine andere Einstellung aktiviert ist, stehen mit einem Link auf diese Einstellung in der Liste.
* **Medien-Dialog:** Den Filter für externe Dateien und eine Markierung an externen und exportierten Dateien gibt es auch im Dialog zum Auswählen von Mediendateien, siehe [Medien-Dialog](media-dialog_de.md).
* **Hilfe:** Der Reiter „Hilfe“ oben rechts auf den Seiten dieses Plugins beginnt mit „Was ist möglich?“.

## Hilfe bekommen

Klicke auf **Hilfe** neben dem Titel der Seiten dieses Plugins und gib ein, was du machen möchtest, ein Stichwort oder eine
Fehlermeldung. Dieselbe Suche findest du in der WordPress-Hilfe (oben rechts), im Import-Dialog und in der Befehlspalette
(Strg + K): Gib dort deine Frage ein und wähle den Eintrag, der sie an die Hilfe für externe Dateien stellt.

* **Ohne KI:** Die Hilfetexte, Einstellungen und Seiten werden nach deinen Wörtern durchsucht.
* **Mit KI:** Ist dein WordPress unter *Einstellungen → Konnektoren* mit einem Anbieter verbunden (ab WordPress 7.0),
  bekommst du eine Antwort in deiner Sprache mit passenden Links und Hilfetexten. Deine Frage und die Texte der Hilfe werden
  an diesen Anbieter gesendet, aber keine Dateien, Zugangsdaten oder Adressen deiner Website. Jeder Benutzer kann 30 Fragen
  pro Stunde stellen, die Kosten hängen von deinem Anbieter ab.

Bekannte Fehlermeldungen werden in den Dialogen, im Log und im Verbindungstest erklärt. Die ursprüngliche Meldung bleibt in
den technischen Details erhalten.

Für Entwickler:

* Eigene Hilfetexte und Erklärungen ergänzen: `ExternalFilesInMediaLibrary\Plugin\Knowledge_Base_Entry` erweitern und die
  Klasse mit `efml_knowledge_base_entries` hinzufügen. `get_patterns()` gibt die Meldungen zurück, die der Eintrag erklärt.
  Eigene Gruppen werden mit `efml_knowledge_base_groups` ergänzt.
* `efml_assistant_use_ai` schaltet die KI ab, `efml_assistant_models` ändert die bevorzugten Modelle und
  `efml_assistant_limit` die Anzahl der Fragen pro Stunde.

## Aufbau der Einstellungen

| Reiter | Enthält |
|---|---|
| Allgemeine Einstellungen | Grundeinstellungen für den Import, den Dialog und den Umgang mit Dateien, zusätzliche Aktionen für externe Quellen |
| Dienste | Übersicht aller Dienste und ihre Einstellungen, die Navigation zeigt nur die Dienste, die du nutzt |
| Auslieferung | „Dateitypen“ mit einem Abschnitt je Dateityp (Bilder, Videos, PDF …) und „Proxy“ |
| Export | Export von Dateien zu externen Quellen |
| Synchronisierung | Synchronisierung externer Quellen |
| Benachrichtigungen | Nachrichten per E-Mail und Slack |
| Erweitert | Dateien, Plugin, Abilities, Verschiedenes, Berechtigungen |
| Status | Protokoll, Warteschlange, Statistik |
| Integrationen | Einstellungen für andere Plugins wie WooCommerce, Polylang oder Instant Images (nur wenn eines davon aktiv ist) |

Ein Dienst gilt als genutzt, wenn eine externe Quelle oder eine externe Datei ihn verwendet, wenn seine Zugangsdaten als
Konstanten hinterlegt sind oder wenn eine seiner Einstellungen geändert wurde. Alle anderen Dienste findest du in der
Übersicht unter „Weitere Dienste“ und über die Suche. Mit dem Hook `efml_service_is_used` entscheidest du das selbst.

Abschnitte von Dateitypen ohne geänderte Einstellungen sind eingeklappt. Dateitypen mit geänderten Einstellungen sind
geöffnet und mit „(angepasst)“ gekennzeichnet. Klappst du einen Abschnitt auf oder zu, wird das für deinen Benutzer
gespeichert.
