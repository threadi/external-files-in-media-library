# Abilities API (KI / MCP)

Das Plugin stellt seine Funktionen als Abilities über die Abilities API von WordPress bereit
(verfügbar seit WordPress 6.9). KI-Agenten können damit externe Dateien in der Mediathek
verwalten, z.B. über den MCP Adapter von WordPress.

Alle Abilities

* verwenden den Präfix `external-files-in-media-library/`
* sind der Kategorie `efml` zugeordnet
* sind über die REST API verfügbar (`show_in_rest`) und für den MCP Adapter als öffentlich markiert
* geben einen `WP_Error` mit einem lesbaren Grund zurück, wenn etwas fehlschlägt

## Einstellungen

Die Einstellungen für die Abilities findest du unter *Einstellungen > External files in Media Library > Erweitert > Abilities*:

* **Abilities aktivieren**: standardmäßig aktiv. Ist die Option deaktiviert, werden weder die Kategorie noch eine Ability dieses Plugins registriert.
* **Modus für Abilities**: `nur lesen` (Standard) oder `alle`. Im Modus `nur lesen` werden nur die Abilities registriert,
  die in ihren Annotationen als `readonly` markiert sind (z.B. `get-file`, `list-files`, `get-log`, `list-sources`).
  Abilities, die etwas hinzufügen, ändern oder löschen, stehen nur zur Verfügung, wenn du ausdrücklich `alle` auswählst.
* **Status**: zeigt, ob die Abilities API verfügbar ist, welcher Modus aktiv ist und welche Abilities bereitgestellt werden.

Das Plugin stellt nur die Abilities bereit. Um sie mit einem KI-Agenten zu nutzen, benötigst du ein MCP-Plugin deiner Wahl,
das die Abilities API von WordPress unterstützt, z.B. den MCP Adapter von WordPress.

Beide Einstellungen lassen sich auch per Hook ändern:

```
add_filter( 'efml_abilities_enabled', '__return_false' );
add_filter( 'efml_abilities_mode', function() { return 'all'; } );
```

## Abilities

### Dateien

| Ability | Beschreibung | Eingabe |
|---|---|---|
| `add` | Eine einzelne URL hinzufügen, gibt die Attachment-ID zurück | `url`, `login`, `password` |
| `import` | Mehrere URLs oder Verzeichnisse importieren, gibt die Dateien und den Grund für jede fehlgeschlagene URL zurück | `urls`, `source_id`, `login`, `password`, `queue`, `real_import`, `use_dates` |
| `get-file` | Daten einer externen Datei | `attachment_id` oder `url` |
| `list-files` | Paginierte Liste der externen Dateien | `source_id`, `mime_type`, `hosting`, `availability`, `search`, `url_contains`, `page`, `per_page` |
| `delete` | Eine externe Datei aus der Mediathek löschen | `attachment_id` oder `url` |
| `check-availability` | Prüfen, ob Dateien noch erreichbar sind; ohne Datei werden alle Dateien in Teilen geprüft | `attachment_id` oder `url`, `limit`, `offset` |
| `switch-to-local` | Eine externe Datei lokal speichern | `attachment_id` oder `url` |
| `switch-to-external` | Eine lokal gespeicherte Datei wieder über ihre externe URL verwenden | `attachment_id` oder `url` |
| `convert-to-real-file` | Eine externe Datei als echte Datei in der Mediathek speichern und ihre Verbindung zur externen Quelle entfernen | `attachment_id` oder `url`, `confirm` |
| `reset-thumbnails` | Die erzeugten Vorschaubilder einer Datei löschen | `attachment_id` oder `url` |
| `reset-proxy-cache` | Den Proxy-Cache löschen | - |

### Informationen

| Ability | Beschreibung | Eingabe |
|---|---|---|
| `get-statistics` | Anzahl und Größe der Dateien nach Hosting, Dienst und Dateityp | - |
| `get-help` | Hilfetexte dieses Plugins, z.B. um Fragen zu beantworten oder eine Fehlermeldung zu erklären | `search` |
| `get-log` | Einträge aus dem Log, z.B. um den Grund für einen fehlgeschlagenen Import zu finden | `url`, `search`, `state`, `limit`, `offset` |
| `list-services` | Nutzbare Dienste mit den von ihnen benötigten Feldern | - |

### Externe Quellen und Synchronisation

| Ability | Beschreibung | Eingabe |
|---|---|---|
| `list-sources` | Gespeicherte externe Quellen des aktuellen Benutzers | `service` |
| `add-source` | Ein Verzeichnis mit seinen Zugangsdaten als externe Quelle speichern, die Verbindung wird vorher getestet | `service`, `directory`, `fields` |
| `delete-source` | Eine externe Quelle löschen | `source_id` |
| `list-directory` | Dateien und Unterverzeichnisse einer externen Quelle, ohne sie zu importieren | `source_id`, `directory` |
| `sync-source` | Die Synchronisation einer externen Quelle jetzt ausführen | `source_id` |
| `get-sync-status` | Status der Synchronisation, letzter und nächster Lauf der externen Quellen | `source_id` |
| `test-source` | Prüfen, ob eine externe Quelle erreichbar und lesbar ist, ohne dort etwas zu speichern | `source_id` |
| `preview-sync` | Anzahl und Namen der Dateien, die eine Synchronisation hinzufügen, aktualisieren und entfernen würde. Den Aufruf wiederholen, bis `done` true ist | `source_id` |
| `set-sync-settings` | Die automatische Synchronisation einer externen Quelle ein- oder ausschalten und ihr Intervall festlegen | `source_id`, `enabled`, `interval` |
| `delete-synced-files` | Alle synchronisierten Dateien einer externen Quelle aus der Mediathek löschen | `source_id` |

### Zugriff

| Ability | Beschreibung | Eingabe |
|---|---|---|
| `get-file-access` | Wer eine externe Datei über die Website laden kann, woher diese Regel stammt und Hinweise auf Lücken im Schutz | `attachment_id` oder `url` |
| `get-source-access` | Für wen eine externe Quelle freigegeben ist und wer ihre Dateien laden kann | `source_id` |

Diese Abilities lesen die Einstellungen nur. Ändern kannst du sie im Backend, siehe [Zugriff auf Dateien](file-access_de.md).

### Warteschlange

| Ability | Beschreibung | Eingabe |
|---|---|---|
| `queue-add` | URLs in die Warteschlange stellen, statt sie direkt zu importieren | `urls`, `source_id`, `login`, `password`, `real_import`, `use_dates` |
| `queue-status` | Anzahl wartender und fehlgeschlagener URLs sowie die neuesten Einträge | - |
| `queue-process` | Die nächsten URLs aus der Warteschlange jetzt importieren | - |
| `queue-cleanup` | Fehlgeschlagene URLs (`errors`) oder alle Einträge (`all`) entfernen | `mode` |

### Export

| Ability | Beschreibung | Eingabe |
|---|---|---|
| `export-file` | Eine lokale Datei in die für den Export aktivierten externen Quellen exportieren | `attachment_id` |
| `set-export-state` | Eine externe Quelle als Exportziel aktivieren oder deaktivieren | `source_id`, `enabled` |

### Dateien in Inhalten

| Ability | Beschreibung | Eingabe |
|---|---|---|
| `scan-content` | Inhalte nach Dateien durchsuchen, die per URL eingebunden sind. Den Aufruf wiederholen, bis `running` false ist | - |
| `list-content-files` | Seitenweise Liste der gefundenen Dateien mit Status, Verwendung und möglichen Aktionen | `cases`, `statuses`, `search`, `page`, `per_page` |
| `handle-content-file` | Eine Aktion für eine Datei ausführen: `import`, `deliver`, `stop`, `export`, `ignore` oder `unignore` | `id`, `action` |

Siehe [Dateien in deinen Inhalten](content-files_de.md).

### Zentrale Mediatheken (Multisite)

| Ability | Beschreibung | Eingabe |
|---|---|---|
| `network-status` | Gruppen des Netzwerks mit ihrer zentralen Mediathek und dem Zustand ihrer Websites | - |
| `network-file-usage` | Websites, die eine Datei einer zentralen Mediathek nutzen, mit der Anzahl der Inhalte | `central`, `attachment_id` |
| `network-set-visibility` | Ändern, welche Websites eine Datei einer zentralen Mediathek nutzen dürfen | `central`, `attachment_id`, `mode`, `sites` |

## Berechtigungen

Jede Ability prüft die Berechtigungen, die auch im Backend verwendet werden:

* Alle Abilities erfordern die Berechtigung zum Verwalten externer Dateien (`eml_manage_files`).
* `get-log`, `queue-process` und `queue-cleanup` erfordern zusätzlich `manage_options` (wie die Warteschlange in den Einstellungen).
* `sync-source`, `preview-sync`, `set-sync-settings` und `delete-synced-files` erfordern die Berechtigung für die Synchronisation.
* `preview-sync` erfordert zusätzlich die Berechtigung für die Vorschau, die in den Einstellungen aktiv sein muss (Fehler `efml_preview_disabled`, Status 403).
* `sync-source` und `preview-sync` lehnen eine externe Quelle ab, deren Synchronisation bereits läuft (Fehler `efml_sync_running`, Status 409).
* `export-file` und `set-export-state` erfordern die Berechtigung für den Export.
* `add-source` und `delete-source` erfordern die Berechtigungen zum Verwalten bzw. Löschen externer Quellen.
* `delete-source` lehnt eine externe Quelle ab, auf die Dateien der Mediathek exportiert wurden (Fehler `efml_source_has_exported_files`, Status 409).
* `network-status` erfordert `manage_network_options`, `network-file-usage` und `network-set-visibility` erfordern dies oder das Recht, die Datei in der zentralen Mediathek zu bearbeiten. Sie gibt es nur, wenn eine zentrale Mediathek genutzt wird (siehe [Multisite](multisite_de.md)).
* `import` mit `real_import` und `convert-to-real-file` erfordern die Berechtigung für den echten Import.
* `convert-to-real-file` lehnt Dateien ab, die exportiert wurden oder die nur bestimmte Benutzer laden können, bis der Aufruf mit `confirm` wiederholt wird (Fehler `efml_confirmation_required`, Status 409): Danach ist die Kopie in der externen Quelle gelöscht bzw. kann jeder die Datei laden.
* `get-file-access` und `get-source-access` erfordern die Berechtigung für den Zugriff auf Dateien. `get-source-access` ist nur für den Besitzer einer externen Quelle und für Administratoren möglich.
* `delete` prüft, ob der Benutzer den Anhang löschen darf, `export-file`, `switch-to-local`, `switch-to-external`, `convert-to-real-file`, `get-file-access`, `reset-thumbnails` und `check-availability` (für eine einzelne Datei), ob er ihn bearbeiten darf.
* Benutzer auf der Liste „Zugriff für diese Benutzer verhindern“ können keine Ability nutzen.
* Externe Quellen anderer Benutzer können nur von Administratoren verwendet werden (oder wenn die Einstellung zum Anzeigen aller Quellen aktiv ist).
* Freigegebene externe Quellen: `list-sources`, `list-directory` und `import` sind auch für die Benutzer möglich, für die sie freigegeben sind. `import` lehnt dabei URLs ab, die nicht zur Quelle gehören (Fehler `efml_url_not_in_source`, Status 403).
* Der Dienst einer externen Quelle muss für den aktuellen Benutzer erlaubt sein.

## Zugangsdaten

Zugangsdaten werden von keiner Ability zurückgegeben.

Damit Zugangsdaten nicht Teil der Unterhaltung mit einem KI-Agenten werden, speichert man sie einmalig
als externe Quelle (im Backend oder mit `add-source`) und verwendet deren `source_id` für `import`,
`queue-add`, `list-directory` und `sync-source`. Die Zugangsdaten werden verschlüsselt gespeichert.

## Nutzung über die REST API

Die Abilities können über die REST API von WordPress ausgeführt werden:

`/wp-json/wp-abilities/v1/abilities/external-files-in-media-library/<name>/run`

* Nur lesende Abilities erfordern `GET`, die Eingabe wird als Query-Parameter `input` gesendet.
* `delete`, `delete-source`, `delete-synced-files` und `queue-cleanup` erfordern `DELETE`.
* Alle anderen Abilities erfordern `POST` mit der Eingabe als JSON: `{"input":{"url":"https://example.com/file.pdf"}}`

## Abilities anpassen

Über den Hook `efml_abilities` lassen sich Abilities vor ihrer Registrierung entfernen oder ändern:

```
add_filter( 'efml_abilities', function( $abilities ) {
    unset( $abilities['delete-source'], $abilities['delete-synced-files'] );
    return $abilities;
});
```

## Hinweise

* Mit `source_id` werden die von `list-directory` als `url` gelieferten Werte unverändert für `import` und `queue-add`
  verwendet, auch wenn es keine echten URLs sind (z.B. `DropBox/meine datei.pdf`). Pfade relativ zum Verzeichnis der
  externen Quelle sind ebenfalls möglich.
* Import und Synchronisation von Dateien aus ZIP-Archiven hängen vom Formular im Backend ab und sind über
  Abilities nicht möglich. Die Dienste YouTube und WordPress REST API lesen den verwendeten Dienst ebenfalls aus
  diesem Formular, ihre Importe funktionieren über Abilities daher möglicherweise nicht.
* Die Dienste werden vor dem Ausführen einer Ability für den aktuellen Benutzer initialisiert. Dadurch sind Dienste
  wie DropBox auch nutzbar, wenn der Benutzer beim Initialisieren von WordPress noch nicht bekannt ist (z.B. über
  einen MCP-Server).
* Dienste, die über OAuth verbunden werden (z.B. DropBox), müssen im Backend verbunden werden.
* Synchronisation und Export müssen in den Plugin-Einstellungen aktiviert sein, um deren Abilities zu verwenden.
* `test-source` speichert keine Testdatei. Ob Dateien exportiert werden können, prüft der Verbindungstest im Backend.
* `set-sync-settings` ändert nur das Intervall und den Status. Alle anderen Einstellungen der Synchronisation bleiben erhalten.
* Für Aufgaben, die die gesamte Mediathek oder nur die Wartung betreffen (z.B. alle Dateien exportieren oder wiederherstellen,
  das Plugin zurücksetzen oder das Log leeren), gibt es keine Abilities. Dafür gibt es das Backend und [WP-CLI](cli_de.md).
* Automatisch synchronisierte Dateien können nicht mit `delete` gelöscht werden. Dafür gibt es `delete-synced-files`.
