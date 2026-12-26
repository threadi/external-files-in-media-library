# Dateien in deinen Inhalten

In Inhalten stecken oft Dateien, die niemand in die Mediathek aufgenommen hat: ein Bild, das per URL von einer anderen Website eingebunden ist, ein Hintergrundbild in einem Pagebuilder, ein Video in einem Widget. Die Browser deiner Besucher laden sie direkt vom fremden Server und übertragen dabei z. B. ihre IP-Adresse. Wird die Datei dort gelöscht, fehlt sie in deinem Inhalt.

Dieses Plugin findet solche Dateien und liefert sie über deine Mediathek aus. **Deine Inhalte werden dabei nie geändert:** Nur die URLs in der Ausgabe deiner Website werden ersetzt. Entfernst du das Plugin, sind deine Inhalte wie zuvor.

## Dateien finden

Medien → „Externe Dateien hinzufügen“ → „Dateien in Inhalten finden“ → „In Inhalten suchen“ (ab WordPress 7.0, bei älteren Versionen per [WP CLI](cli_de.md)). Auch der Schnellstart bietet das als Ziel „Externe Dateien in deinen Inhalten finden“ an.

* Die Suche liest deine Beiträge, Seiten und alle anderen öffentlichen Inhalte, Templates, Widgets, die Einstellungen deines Themes und die Daten von Pagebuildern. Sie läuft im Hintergrund und ändert nichts.
* Beim ersten Mal startet sie nie von selbst. Danach werden geänderte Inhalte automatisch geprüft.
* Revisionen und Inhalte im Papierkorb werden nicht durchsucht.
* Dateien, die erst per JavaScript oder durch den Code eines Plugins bei der Ausgabe hinzukommen, werden nicht gefunden.

## Je Datei entscheiden

| Ort | Mögliche Aktionen |
|---|---|
| Auf einem anderen Server | „Zur Mediathek hinzufügen“: Die Datei wird importiert und ab dann über deine Mediathek ausgeliefert |
| Auf einem anderen Server, auch in deiner Mediathek | „Über die Mediathek ausliefern“: Die vorhandene Datei wird verwendet |
| Datei deiner Mediathek | „Auslagern“: Die Datei wird zu deiner externen Quelle exportiert, wenn der [Export](features_de.md) aktiv ist |
| Lokale Datei, nicht in deiner Mediathek | „Zur Mediathek hinzufügen“: Die Datei bekommt einen Eintrag in der Mediathek, ihre URL bleibt gleich |
| Bereits eine externe Datei | keine, nur zur Information |

* „Ignorieren“ nimmt eine Datei aus den offenen heraus, z. B. wenn du sie bewusst so einbindest.
* „Nicht mehr über die Mediathek ausliefern“ beendet den Austausch, dein Inhalt nutzt wieder die ursprüngliche URL. Die Datei bleibt in deiner Mediathek.
* Alle Aktionen gibt es auch für mehrere Dateien auf einmal.
* Dateien auf anderen Servern zeigt die Vorschau erst nach einem Klick, weil dein Browser sie von dort lädt.
* „Unbestätigte“ Dateien haben eine URL ohne Dateiendung. Sie werden erst abgerufen, wenn du sie hinzufügst.
* Löschst du eine solche Datei aus der Mediathek, laden deine Inhalte sie wieder vom fremden Server. Davor wirst du gewarnt.

Stelle sicher, dass du diese Dateien verwenden darfst: Deine Website liefert Kopien davon aus.

## Gut zu wissen

* **Dateitypen ohne Proxy:** Ist der Proxy für einen Dateityp nicht aktiv (Einstellungen → „Auslieferung“), lädt der Browser solche Dateien weiterhin vom fremden Server. In der Standardeinstellung betrifft das z. B. PDF-Dateien. Die Liste zeigt bei diesen Dateien einen Hinweis.
* **Editoren:** Sie zeigen und laden weiterhin die ursprüngliche URL, denn so ist sie in deinem Inhalt gespeichert.
* **Stile von Pagebuildern:** Viele speichern Hintergrundbilder in CSS-Dateien. Enthält eine solche Datei eine dieser URLs, wird eine geänderte Kopie verwendet (in `uploads/efml-css`). Die ursprüngliche Datei bleibt unverändert. CSS-Dateien von Plugins und Themes sind davon ausgenommen.
* **Responsive Bilder:** WordPress weiß nicht, dass die URL zu einer Datei deiner Mediathek gehört, und ergänzt für diese Bilder keine weiteren Größen. Vorhandene (`srcset`) werden mit ersetzt, wenn sie über die Mediathek ausgeliefert werden.
* **WordPress 6.2 bis 6.8:** URLs werden in Inhalten, Auszügen, Widgets und Template-Teilen ersetzt. Die ganze Seite und CSS-Dateien sind erst ab WordPress 6.9 abgedeckt.
* **Seiten-Caches:** Seiten mit einer geänderten Datei werden in Comet Cache, LiteSpeed Cache, SiteGround Speed Optimizer, W3 Total Cache, WP Fastest Cache, WP-Optimize, WP Rocket und WP Super Cache geleert. Andere Caches und ein CDN leerst du selbst.

## Hinweise im Backend

Nach der Suche zeigen Werkzeuge → „Website-Zustand“ und das Dashboard-Widget die Anzahl der offenen Dateien auf anderen Servern. Die Details einer Datei in der Mediathek nennen die Inhalte, die sie verwenden.

## Unterstützte Editoren und Pagebuilder

Block-Editor (auch mit zusätzlichen Blöcken wie Kadence Blocks und Greenshift), Classic Editor, Akash Visual Layout Builder, Avada, Beaver Builder, Bold Page Builder, Breakdance, Bricks, Brizy, Divi 4 und 5, Elementor, Enfold, Kubio, Live Composer, Nimble Page Builder, Oxygen, Post and Page Builder, SeedProd, SiteOrigin Page Builder, Themify Builder, Visual Composer, WPBakery Page Builder (auch in Salient), WP Page Builder und Zion Builder.

Ihre Daten werden auch durchsucht, wenn der Pagebuilder gerade nicht aktiv ist.

## Für Entwickler

* WP CLI: `wp eml content_scan` und `wp eml content_files`, siehe [WP-CLI-Kommandos](cli_de.md)
* Abilities: `scan-content`, `list-content-files` und `handle-content-file`, siehe [Abilities](abilities_de.md)
* Eigenen Pagebuilder ergänzen: `ExternalFilesInMediaLibrary\ThirdParty\PageBuilder\Page_Builder_Base` erweitern und den Klassennamen über den Hook `efml_third_party_support` hinzufügen. Alle Methoden haben Standardwerte.

| Hook | Zweck |
|---|---|
| `efml_content_scan_post_types` | Durchsuchte Inhaltstypen ändern |
| `efml_content_files` | In einem Text gefundene Dateien ändern |
| `efml_content_url` | URL ändern, die in der Ausgabe verwendet wird |
| `efml_replace_content_urls` | Austausch verhindern, z. B. auf bestimmten Seiten |
| `efml_content_url_changed` | Läuft, nachdem eine URL aktiviert oder deaktiviert wurde, z. B. um einen Cache zu leeren |
| `efml_content_scan_finished` | Läuft nach der Suche |
