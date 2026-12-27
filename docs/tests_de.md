# Unit-Tests

Die Unit-Tests prüfen das Plugin mit PHPUnit in einem eigenen WordPress (der WordPress-Testsuite). Diese Seite erklärt,
wie du sie ausführst, wie du die Abdeckung misst und welche Hilfen es für neue Tests gibt. Die Installation der
Testumgebung steht in der [Readme](../readme.md#php-unit-tests). Tests mit echten Konten der Dienste beschreibt
[Live-Tests](live-tests_de.md).

## Tests ausführen

```bash
composer test-install          # einmalig: das WordPress der Tests und seine Datenbank
bin/test-servers.sh start      # optional: FTP-, FTPS-, SFTP- und HTTP-Server auf 127.0.0.1
composer test                  # alle Tests einer einzelnen Website
composer test-multisite        # die Tests für Multisites (ihr Name enthält "Multisite")
bin/test-servers.sh stop
```

- Ohne die Testserver werden die Tests für FTP, FTPS, SFTP und HTTP übersprungen. Die SFTP-Tests brauchen zusätzlich
  die PHP-Erweiterung `ssh2`. `composer test -- -v` zeigt, warum Tests übersprungen wurden.
- Das Verzeichnis für die Dateien der Server lässt sich mit `EFML_TEST_SERVERS_DIR` ändern, die Ports mit den
  Variablen aus `bin/test-servers.sh`.
- `ManyFilesTrait` testet Verzeichnisse mit vielen Dateien. Ihre Anzahl legen `EFML_TEST_LIST_COUNT` (Standard 10000)
  und `EFML_TEST_IMPORT_COUNT` (Standard 300) fest.
- Eine einzelne Datei: `vendor/bin/phpunit tests/Unit/Plugin/Update.php`, ein einzelner Test zusätzlich mit
  `--filter test_run_without_newer_version`.

Eine Änderung ist fertig, wenn der gesamte Lauf im Vergleich zum Lauf vor der Änderung keine neuen Fehler hat. Tests
müssen auch im gesamten Lauf bestehen, nicht nur allein.

## Abdeckung

Beide Befehle brauchen die PHP-Erweiterung pcov (z. B. unter Debian: `apt install php-pcov`).

| Befehl | Ergebnis |
|---|---|
| `composer test-coverage` | Abdeckung der Tests einer einzelnen Website als Text im Terminal |
| `composer test-coverage-full` | Abdeckung der Tests einer einzelnen Website und der Tests für Multisites, zusammengeführt: Zusammenfassung im Terminal, `coverage/clover.xml` und der HTML-Bericht in `coverage/html/` |

`composer test-coverage-full` speichert die Abdeckung jedes Laufs in `coverage/*.cov` und führt sie mit
`bin/coverage-merge.php` zusammen. Starte vorher die Testserver, sonst ist der Code für FTP, SFTP und HTTP nicht
abgedeckt. Der GitHub-Workflow „Testing“ führt den Befehl im Job „coverage“ aus und zeigt die Zusammenfassung in der
Übersicht des Jobs.

Die Abdeckung umfasst nur `app/` ohne `app/Dependencies/`. Dateien, die kein Test lädt, zählen als nicht abgedeckt.

## Aufbau

| Pfad | Inhalt |
|---|---|
| `tests/bootstrap.php` | lädt das WordPress der Tests und das Plugin, definiert `EFML_PHPUNIT` |
| `tests/externalFilesTests.php` | Basisklasse aller Tests |
| `tests/Unit/` | die Tests, sortiert wie `app/` (`ExternalFiles`, `Plugin`, `Services`, `ThirdParty`, `Servers`, `Scenarios`) |
| `tests/Data/` | Dateien für die Tests |
| `tests/Fakes/` | minimale Versionen von WP-CLI |
| `tests/Servers/` | die Skripte der Testserver |
| `tests/*Trait.php` | gemeinsame Teile von Tests (siehe unten) |
| `tests/Live/` | Live-Tests mit echten Konten, siehe [Live-Tests](live-tests_de.md) |
| `tests/Playwright/` | End-to-End-Tests im Browser, siehe die [Readme](../readme.md#playwright) |

## Basisklasse

Jeder Test erweitert `ExternalFilesInMediaLibrary\Tests\externalFilesTests`. Sie

- beantwortet die HTTP-Anfragen für die Testdateien auf `example.com` und lässt den Test bei jeder anderen externen
  Anfrage fehlschlagen,
- hält `TRUNCATE TABLE` in der Transaktion des Tests und stellt Optionen wieder her, die ein Test dauerhaft gespeichert
  hat,
- löscht die Verzeichnisse, die ein Test auf den Testservern angelegt hat,
- vergisst die zwischengespeicherten Dateitypen und die Werte von Anfragen des Tests (siehe unten),
- bietet die folgenden Hilfen.

| Hilfe | Verwendung |
|---|---|
| `get_test_file( $type, $protocol )` / `get_faulty_test_file()` | URL oder Pfad einer Testdatei, z. B. `get_test_file( 'pdf', 'http' )` |
| `replace_http_mock( $callback )` / `restore_http_mock()` | eigene Antworten für HTTP-Anfragen einer Testklasse; `get_http_response()` erzeugt eine Antwort mit Status, Headern und Inhalt |
| `call_ajax( $handler, $post, $get )` | führt einen AJAX-Handler wie eine Anfrage aus: gibt die Ausgabe, das Ende über `wp_die()` und die JSON-Antwort zurück |
| `call_request( $handler, $get, $post )` | führt einen Handler eines Formulars aus (z. B. `admin_action_…`): gibt die Weiterleitung und das Ende über `wp_die()` zurück |
| `get_media_file_count()` | Anzahl der Dateien in der Mediathek |

## Werte von Anfragen

Das Plugin liest Werte von Anfragen nur über `ExternalFilesInMediaLibrary\Plugin\Request::get()`, mit denselben
Parametern wie `filter_input()`. Während einer Anfrage nutzt es ausschließlich `filter_input()`. Auf der
Kommandozeile sieht `filter_input()` keine Werte, deshalb setzen Tests sie:

```php
Request::set_test_values( INPUT_GET, array( 'method' => 'rest' ) );
```

Die Werte werden mit demselben Filter über `filter_var()` gefiltert. Das geht nur mit der Konstante `EFML_PHPUNIT` aus
`tests/bootstrap.php`. Die Basisklasse entfernt sie nach jedem Test. `call_ajax()` und `call_request()` setzen sie
ebenfalls.

## Testen wie eine Website läuft

PHPUnit läuft auf der Kommandozeile: Kein Benutzer ist angemeldet, `wp_doing_ajax()` ist false und Hooks, die das
Plugin nur unter einer Bedingung registriert, fehlen.

- Nutze die Einstellungen einer neuen Installation. Schalte keine Option ab, nur damit ein Test besteht.
- Registriere Hooks wie eine Anfrage: Optionen setzen und `init()` des Objekts aufrufen.
- Führe Abläufe des Backends als AJAX-Anfrage mit einem Administrator aus (`call_ajax()`) und geplante Abläufe per
  Cron ohne Benutzer.
- Teste beide Seiten jeder Verzweigung mit `wp_doing_ajax()`, `wp_doing_cron()`, `is_admin()` und
  `current_user_can()`.
- Jeder behobene Fehler bekommt einen Test, der ohne die Korrektur fehlschlägt.

## Eigene Prozesse

Konstanten, die das Plugin während einer Anfrage definiert (z. B. `EFML_URL_IMPORT_RUNNING`), und Einstellungen, die
nur einmal pro Prozess registriert werden, bleiben für den Rest des Laufs bestehen. Tests, die davon abhängen, laufen
in einem eigenen Prozess:

```php
/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class AddUrlsViaRequest extends externalFilesTests {
```

## Gemeinsame Teile

| Trait oder Datei | Verwendung |
|---|---|
| `LocalExportTrait` | ein lokales Verzeichnis als externe Quelle mit aktiviertem Export: `enable_local_export( $options, $prefix )` in `set_up()`, `disable_local_export()` in `tear_down()`. Tests mit eigenen Einstellungen des Exports legen nur die Quelle an, mit `add_local_export_source( $prefix )`. |
| `SynchronizationTrait` | Einstellungen und Hooks der Synchronisierung (`enable_synchronization()`), der Data Provider `provide_sync_requests` (per AJAX und per Cron) und `run_sync()` |
| `SubdirectoriesSyncTrait` | Synchronisierung von Unterverzeichnissen für jedes Protokoll mit eigener Verzeichnisansicht |
| `AbilitiesTrait` | führt Abilities wie ein KI-Agent aus (`run_ability( 'name', $input )`, `assert_error()`). `AbilitiesCompleteness.php` schlägt fehl, wenn eine Ability keinen solchen Test oder keine Doku hat oder wenn es für einen WP-CLI-Befehl weder eine Ability noch eine Begründung gibt. |
| `ManyFilesTrait` | Verzeichnisse mit vielen Dateien auf den Testservern |
| `TestServers` (Klasse) | Zugriff auf die Testserver, überspringt den Test ohne sie |
| `StreamWrapperSpy` (Klasse) | zeichnet den Zugriff auf ein Stream-Protokoll (z. B. `ftp://`) auf, statt zu verbinden |
| `tests/Fakes/WP_CLI.php`, `WP_CLI_Utils.php` | minimales WP-CLI, das die Meldungen sammelt (`\WP_CLI::get_messages( 'success' )`); `\WP_CLI::error()` beendet einen Befehl mit `WP_CLI_Fake_Error`. Nur in Tests mit eigenem Prozess laden, siehe `tests/Unit/Plugin/CliCommands.php`. |

### Synchronisierung

Jeder Test einer Synchronisierung synchronisiert mindestens zweimal und ändert die externe Quelle dazwischen: Eine
Datei wird gelöscht, eine kommt dazu und eine bleibt. Die gebliebene Datei muss derselbe Anhang sein (gleiche ID), die
gelöschte ist entfernt, die neue importiert. Bei Unterverzeichnissen gehört zu den geänderten und den gebliebenen
Dateien eine Datei in einem Unterverzeichnis.

### Dienste

Dienste mit eigenem API-Client bieten einen Filter für einen simulierten Client, z. B. `efml_dropbox_client` (siehe
`tests/Unit/Services/DropboxProtocol.php`). Anfragen über die HTTP-API von WordPress werden über `replace_http_mock()`
oder den Filter `pre_http_request` beantwortet.

### Plugins anderer Entwickler

Simuliere das Plugin als aktiv über den Filter `option_active_plugins`, registriere bei Bedarf seine Taxonomien oder
Funktionen und rufe dann `init()` der Integration auf. Siehe `tests/Unit/ThirdParty/ActivatedIntegrations.php`.
