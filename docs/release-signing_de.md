# Signierte Erweiterungen

Unsere eigenen Erweiterungen liegen auf GitHub. Jedes Release enthält neben der ZIP-Datei eine Signatur (`.zip.sig`). External Files in Media Library installiert und aktualisiert sie ab Version 7.0.0 nur, wenn diese Signatur gültig ist. So kann niemand eine veränderte Datei unterschieben.

Diese Seite richtet sich an die Entwickler dieser Erweiterungen und an alle, die eine eigene schreiben.

## Eigene Erweiterungen anderer Entwickler

Eigene Erweiterungen brauchen **keine** Signatur, auch wenn sie auf GitHub liegen. Geprüft werden nur diese Repositorys von `threadi`:

* `external-files-from-aws-s3`
* `external-files-from-google-cloud-storage`
* `external-files-from-google-drive`
* `external-files-from-webdav`

Auch eine angepasste Kopie (Fork) einer dieser Erweiterungen wird nicht geprüft, wenn ihr Header `Update URI` auf das eigene Repository zeigt.

## Was geprüft wird

* **Installation** über den Schnellstart und die Liste der Dienste.
* **Updates** im Backend, automatische Updates und Updates per WP CLI, solange External Files in Media Library aktiv ist. Ein Update muss außerdem aus dem Repository der Erweiterung stammen.

Nicht geprüft wird eine ZIP-Datei, die von Hand unter Plugins → Installieren → Plugin hochladen installiert wird.

Signiert (Ed25519) wird dieser Text: Name der Erweiterung, Version (der Tag auf GitHub) und die SHA-256-Prüfsumme der ZIP-Datei, jeweils in einer eigenen Zeile nach der Zeile `efml-extension-v1`. Dadurch lässt sich ein altes Release nicht als neue Version ausgeben. Die Prüfung steht in `app/Plugin/Signatures.php`, dort sind auch die öffentlichen Schlüssel eingetragen. Sie kommen über wordpress.org auf die Websites und damit unabhängig von GitHub.

## Einrichtung

### 1. Schlüssel erzeugen

Führe diesen Befehl zweimal auf deinem eigenen Rechner aus: für den genutzten Schlüssel und einen zur Reserve.

`php -r '$k = sodium_crypto_sign_keypair(); echo "Private: ", base64_encode(sodium_crypto_sign_secretkey($k)), "\nPublic: ", base64_encode(sodium_crypto_sign_publickey($k)), "\n";'`

* **Private Schlüssel** (88 Zeichen): nur in deinem Passwortmanager speichern, nie in einem Repository, einer E-Mail oder einem Chat.
* **Öffentliche Schlüssel** (44 Zeichen): beide eintragen in
  * `Signatures::PUBLIC_KEYS` in `app/Plugin/Signatures.php` dieses Plugins
  * `EFML_SIGN_PUBLIC_KEYS` in `bin/sign-release.php` jeder Erweiterung

### 2. Schlüssel in GitHub hinterlegen

In jedem Repository der Erweiterungen:

1. „Settings“ → „Environments“ → „New environment“ mit dem Namen `release`.
2. „Required reviewers“ aktivieren und dich selbst eintragen. „Prevent self-review“ bleibt aus, sonst kannst du deine eigenen Releases nicht freigeben.
3. „Deployment branches and tags“ → „Selected branches and tags“ → Regel für Tags hinzufügen: `*.*.*`.
4. „Environment secrets“ → `EFML_SIGNING_KEY` mit dem **genutzten** privaten Schlüssel. Der Reserveschlüssel kommt nicht zu GitHub.

Aktiviere für dein GitHub-Konto die Zwei-Faktor-Authentifizierung: Wer das Konto übernimmt, kann auch signieren.

### 3. Release veröffentlichen

1. Tag mit der Versionsnummer anlegen, z. B. `2.2.0`.
2. Unter „Actions“ wartet der Job „Sign and publish the release“ auf deine Freigabe. Gib ihn nur frei, wenn du dieses Release selbst angestoßen hast.
3. Im Release liegen danach die ZIP-Datei und ihre Signatur `.zip.sig`.

Ändere die Dateien eines Releases danach nicht mehr und benenne den Tag nicht um, sonst ist die Signatur ungültig.

## Schlüssel wechseln

Es sind immer zwei öffentliche Schlüssel eingetragen, daher geht der Wechsel ohne Wartezeit:

1. Den Reserveschlüssel in allen Repositorys als `EFML_SIGNING_KEY` hinterlegen. Neue Releases sind sofort für alle Websites gültig.
2. Einen neuen Reserveschlüssel erzeugen.
3. Von allen Erweiterungen ein neues Release veröffentlichen, damit ihr neuestes Release mit dem neuen Schlüssel signiert ist.
4. Den alten öffentlichen Schlüssel durch den neuen Reserveschlüssel ersetzen, in diesem Plugin und in allen Erweiterungen, und ein neues Release dieses Plugins veröffentlichen.

**Wurde der private Schlüssel gestohlen?** Dieselben Schritte sofort ausführen und vorher prüfen, ob es Releases gibt, die nicht von dir stammen. Der alte Schlüssel ist auf einer Website erst gesperrt, wenn sie das neue Release dieses Plugins installiert hat.

**Sind beide Schlüssel verloren?** Zwei neue erzeugen und zuerst ein Release dieses Plugins mit ihnen veröffentlichen. Websites mit einer älteren Version lehnen neue Releases der Erweiterungen bis zu ihrem Update ab.

## Fehlermeldungen

Der Grund steht auch im Protokoll des Plugins.

| Meldung | Ursache |
|---|---|
| Dieses Release ist nicht signiert | die Datei `.zip.sig` fehlt im Release |
| Die Signatur dieses Releases ist nicht gültig | Datei geändert, Tag umbenannt oder mit einem unbekannten Schlüssel signiert |
| Die Signatur konnte nicht von GitHub geladen werden | GitHub ist nicht erreichbar oder begrenzt die Anfragen |
| Das Update stammt nicht aus dem GitHub-Repository dieser Erweiterung | ein anderes Plugin hat die Quelle des Updates geändert |
