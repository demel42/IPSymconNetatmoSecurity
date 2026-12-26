# Versions-Historie

- 2.2.2 @ 26.12.2026 14:45
  - Neu: Hinweis im Formular, wenn der WebHook nicht registriert oder einer anderen Instanz zugeordnet ist
  - Änderung: Konfigurator: Schaltflächen _Modul-Informationen_ und _Ressourcenverbrauch_ im neuen Panel „Protokollierung und Debug“ statt im Experten-Bereich; Liste 5 bis 20 Zeilen hoch
  - Änderung: Kamera: Liste 5 bis 20 Zeilen hoch
  - Fix: Übersetzungen (Statustexte „kein Produkt“/„Produkt ist unbekannt“, Rauchmelder stummgeschaltet, Schaltflächen zum Leeren des Caches, Client ID/Secret, Meldung zum Verbindungstyp)
  - interne Änderungen
    - `curl_close()` entfernt (ohne Wirkung seit PHP 8.0)
    - Antwort-Header über `http_get_last_response_headers()` mit Weiche über die PHP-Version
    - Übersetzungsdateien: eindeutige Gliederungs-Marker (gültiges JSON)
  - update submodule CommonStubs
    - Zuordnung des WebHooks prüfbar, Listen im Formular (Referenzen, Ressourcenverbrauch) 5 bis 20 Zeilen hoch

- 2.2.1 @ 23.12.2026 14:46
  - Fix: Größe der Daten im Netatmo-Webhook begrenzt

- 2.2 @ 22.12.2026 10:39
  - Neu: Kamera – Zugangsschlüssel für den WebHook; ist er gesetzt, sind Aufrufe von außerhalb des lokalen Netzes (z. B. über Connect) nur mit Parameter _key_ möglich; vom Modul erzeugte URLs enthalten ihn automatisch
    - ohne Zugangsschlüssel arbeitet der WebHook wie bisher, das Konfigurationsformular weist oben darauf hin
    - Hinweis: nach dem Setzen des Schlüssels müssen eigene URLs (iframe in der Visualisierung, Scripte wie _docs/buildTimeline.php_) um _&key=…_ ergänzt werden
  - Fix: Kamera – WebHook liefert nur noch die Symbole (_imgs/_) als Dateien aus; ungültige Auflösung wird abgewiesen
  - Fix: Kamera – WebHook-Kommando _face_ (Bild eines Gesichts) wurde nicht ausgewertet
  - Fix: IO – WebHook liefert keine Dateien des Modulordners mehr aus
  - Fix: IO – ein Aufruf der OAuth-Rückmeldung ohne oder mit ungültigem Code verwirft eine bestehende Anmeldung nicht mehr
  - Fix: Muster-Script _docs/processStreamURL.php_ übernimmt für _height_, _width_ und _refreshRate_ nur noch Zahlen
  - Änderung: Muster-Script _docs/buildTimeline.php_ ergänzt den Zugangsschlüssel
  - Änderung: Muster-Scripte in _docs/_ schreiben nicht mehr ins Log (Ausgaben nur noch auskommentiert zur Fehlersuche)
  - interne Änderungen: Altcode der früheren Anmeldung per Benutzername/Passwort entfernt

- 2.1 @ 21.12.2026 10:55
  - Änderung: Konfigurationsformular
    - Client-Secret (und ggf. Passwort) verdeckt, mit Schaltfläche _einblenden_/_ausblenden_ lesbar
    - Felder für Zugangsdaten einheitlich breit
    - ohne Symcon Connect wird statt des Refresh-Tokens nur noch angezeigt, ob einer vorhanden ist
    - „Modul-Informationen“ und „Ressourcenverbrauch“ jetzt im Panel „Protokollierung und Debug“
  - Änderung: „IP-Symcon Connect“ heißt jetzt „Symcon Connect“
  - update submodule CommonStubs
    - Formular: verdecktes Feld mit _einblenden_/_ausblenden_
    - Formular: Modul-Informationen und Ressourcenverbrauch im Panel „Protokollierung und Debug“
    - Formular: Beschriftung „Geheimnisse wieder ausblenden“

- 2.0 @ 20.12.2026 13:33
  - Änderung: Umstellung auf die Basisklasse `IPSModuleStrict`
    - die Statusvariablen sind schreibgeschützt, `SetValue()` aus eigenen Skripten ist nicht mehr möglich
    - WebHook und OAuth werden direkt bei Symcon registriert; die bisherigen Einträge in der WebHook- bzw. OAuth-Control werden automatisch entfernt
    - die übergeordnete Instanz wird beim Anlegen über die Konsole vorgeschlagen
  - Änderung: Mindestversion Symcon 8.2
  - interne Änderungen
  - update submodule CommonStubs
    - Unterstützung von `IPSModuleStrict`
    - Hilfsfunktionen für den Datenfluss (HEX-Kodierung bei `IPSModuleStrict`)

- 1.57 @ 18.12.2026 11:16
  - Änderung: Konfigurationsformular: Panel „Protokollierung und Debug“ (Meldung bei inaktivem Gateway, API-Aufrufe sammeln, Geheimnisse im Debug anzeigen), Modul-Informationen und Ressourcenverbrauch im Experten-Bereich, Version in der Kopfzeile
  - Änderung: Mindestversion Symcon 8.0
  - update submodule CommonStubs
    - Formular: Panel „Protokollierung und Debug“, Modul-Informationen als Dialog und auch im Debug
    - Darstellungen: negative Werte in roter Schrift, Wertanzeige mit Abstufung der Einheit, Dauer, Datenrate
    - AdjustAction() stellt die Darstellung passend zur Aktion um
    - CheckVarProfile4Value(): Texte auch ohne angelegtes Variablenprofil (Darstellungen)
    - bestehende Instanzen behalten beim Update die Variablenprofile (über `Migrate()`)

- 1.56.1 @ 15.12.2026 14:34
  - Änderung: bei gewählten Darstellungen werden keine Variablenprofile mehr angelegt (auch nicht von IO/Konfigurator); vorhandene Profile bleiben erhalten
  - Neu: bei Darstellungen im Experten-Bereich „Nicht mehr benutzte Variablenprofile löschen“ (mit Rückfrage) statt „Variablenprofile erneut einrichten“
  - update submodule CommonStubs
    - Schaltfläche „Variablenprofile erneut einrichten“ bzw. „nicht mehr benutzte löschen“ (`DeleteVarProfiles()`)
    - fehlendes Profil beim Rückfall auf Variablenprofile nachlegen

- 1.56 @ 15.12.2026 12:45
  - Neu (NetatmoSecurityCamera, NetatmoSecurityDetector, NetatmoSecurityPerson): Darstellungen statt Variablenprofilen (ab Symcon 9.0), wählbar per Instanz-Eigenschaft; Voreinstellung bei neuen Instanzen Darstellungen, bestehende Instanzen behalten die Variablenprofile; betrifft die Variablen mit eigenen Variablenprofilen und mit Standardprofilen
  - Fix: Schreibfehler in der Übersetzung „letztes Ereignis“ (Kamera, Melder)
  - update submodule CommonStubs
    - Darstellungen statt Variablenprofilen: `CommonMaintainVariable()`, `VarProfile2Presentation()`, `IsNewInstance()` u. a.
    - Zuordnung der Standardprofile zu Darstellungen (`StandardProfile2Presentation()`)
    - Farben als Hintergrundfarbe wie im Profil
    - `ApiCallCollect()`: wechselnde Zahlen im Fehlertext von curl vereinheitlicht

- 1.55.2 @ 07.12.2026 13:29
  - Fix: nach einem Neustart konnte die Anmeldung bei Netatmo parallel erneuert werden (Datenabruf und Webhook-Registrierung gleichzeitig); dadurch wurde der zuerst geholte Access-Token ungültig und Abruf bzw. Webhook-Registrierung schlugen mit „http-code 403 (forbidden)“ fehl
  - Fix: Beispielscript _docs/processUrlChanged.php_ protokolliert die VPN-URL nicht mehr, sondern nur noch die Änderung
  - interne Änderungen
    - Erneuerung des Access-Token per Semaphore abgesichert
    - Webhook wird nach dem Neustart nur noch über den ersten Datenabruf registriert, nicht mehr zusätzlich über eine parallele Aktion
    - erfolgreiche Registrierung des Webhooks wird protokolliert (wie NetatmoWeather)

- 1.55.1 @ 07.12.2026 12:47
  - Fix: Schreibfehler in der Dokumentation
  - interne Änderungen
    - Bezeichner mit falschem Zeichen korrigiert

- 1.55 @ 06.12.2026 12:45
  - Neu: I/O: Schaltfläche „Registrierte Webhooks anzeigen“ (bei Netatmo registrierte WebHooks und die zuletzt empfangenen Daten)
  - Neu: Client-Secret, Token, Codes sowie die Zugangsschlüssel in den Kamera-URLs (vpn_url/local_url) und die Schlüssel der Bilder werden im Debug maskiert; Schalter „Geheimnisse im Debug anzeigen“ unter „Information“ (I/O, Kamera, Rauchmelder, Person)
  - Fix: Kamera: wird der WebHook per https aufgerufen (z. B. über IP-Symcon Connect), werden Videos/Bilder immer über die VPN-URL von Netatmo geliefert – die lokale http-URL der Kamera blockiert der Browser in einer https-Seite (Videos aus der Zeitleiste wurden nicht angezeigt)
  - Fix: ist der Refresh-Token ungültig (abgelaufen bzw. widerrufen), wird die Instanz auf „nicht angemeldet“ gesetzt statt den Abruf endlos zu wiederholen; Meldung im Log
  - Fix: keine Warnung im Log mehr, wenn der Login-Callback doppelt kommt (Code bereits eingelöst)
  - Fix: Mindestversion im README auf 6.2 korrigiert (wie in library.json)
  - Fix: Kamera: Erkennung des lokalen Netzes robuster (ungültige oder nicht auflösbare Adressen gelten nicht als lokal, Liste in X-Forwarded-For)
  - Fix: Kamera/Rauchmelder: Rücksetz-Timer (Bewegung, Klingel, Stummschaltung) werden bei deaktivierter Instanz gestoppt
  - Fix: Kamera: leerer Zeitraffer-Download wird verworfen
  - Fix: Kamera-WebHook: Abweisung ungültiger Aufrufe (`/person` ohne ID, unbekannter `result`-Modus)
  - Fix: I/O: Antworten der Webhook-API werden abgesichert ausgewertet
  - interne Änderungen
    - HTTP-Fehler enthalten die Fehlerangabe von Netatmo
  - update submodule CommonStubs
    - Neu: MaskSecrets() zum Ausblenden von Geheimnissen im Debug
    - Fix: UnregisterHook(); Tippfehler im Funktionsnamen UnregisterOAuth()

- 1.54.2 @ 01.12.2026 14:23
  - Fix: Login (Developer-Key): der `state` des OAuth-Callbacks wird geprüft (max. 1 h gültig, nach erfolgreichem Login verbraucht; eine offene Instanz-Konfiguration wird danach neu geladen, damit der Login-Button wieder gültig ist); ein erneut geladener alter Callback wird abgewiesen und ändert den Instanz-Status nicht mehr; ein fehlgeschlagener Login ändert den Status nicht, solange noch ein gültiger Access-Token vorhanden ist
  - update submodule CommonStubs
    - Neu: _GetOAuthState()_, _CheckOAuthState()_, _ClearOAuthState()_ zur Prüfung des `state` beim OAuth-Login

- 1.54.1 @ 29.11.2026 17:43
  - interne Änderungen
    - GitHub-Action (Style-Check) entfernt
  - update submodule CommonStubs
    - Fix: _GetArrayElem()_ liefert den Default, wenn die Daten kein Array sind
    - GitHub-Action und Submodul .style entfernt

- 1.54 @ 29.11.2026 12:53
  - Fix: Login mit Developer-Key: OAuth-Callback wird auch mit Query-String erkannt
  - Fix: nach Login bzw. Setzen des Refresh-Token startet die Datenabfrage wieder
  - Fix: Update-Timer läuft bei ungültiger Konfiguration nicht mehr im Sekundentakt
  - Fix: WebHook-Aufrufe werden bei deaktivierter Instanz abgewiesen
  - Fix: Abfrage-Timeout der Netatmo-API berücksichtigt jetzt die Einstellung „Timeout of an HTTP call“ (Minimum 1 s)
  - Fix: Bild-Download mit Timeout; Antworten, die kein Bild sind, werden nicht mehr gespeichert
  - Fix: robustere Auswertung von API-Antworten (IO, Kamera, Melder, Person, Konfigurator), u. a. bei inaktivem IO
  - Fix: Licht-Intensität (Outdoor-Kamera) wird nur noch gesetzt, wenn der Befehl erfolgreich war
  - Fix: nächtliche Bereinigung bricht nicht mehr ab, wenn das FTP- oder Zeitraffer-Verzeichnis fehlt bzw. nicht gemountet ist
  - Fix: Änderungen an Zeitraffer-Stunde bzw. -Verzeichnis werden sofort übernommen; der Abruf erfolgt bereits heute, wenn die Uhrzeit noch nicht vorbei ist; Zeitumstellung wird berücksichtigt
  - Fix: fehlt die WLAN-Stärke in den Daten, wird die Variable nicht mehr fälschlich auf „hoch“ gesetzt
  - Fix: NetatmoSecurity_WifiStrength2Text() und NetatmoSecurity_EventType2Text() liefern wieder einen Text
  - Fix: Rauch-/CO-Melder: Ereignisse werden bei der regelmäßigen Abfrage wieder ausgewertet (u. a. Soundtest, Verschmutzung, Manipulation, letztes Ereignis)
  - Fix: Rauch-/CO-Melder: Akku-Status „niedrig“ / „sehr niedrig“ war bei der regelmäßigen Abfrage vertauscht
  - Fix: Rauchmelder: „stummgeschaltet“ wird nach einem Neustart von IP-Symcon zum richtigen Zeitpunkt wieder zurückgesetzt
  - interne Änderungen

- 1.53 @ 27.11.2026 14:37
  - Fix: Berücksichtigung einer Modul-Inaktivierung vervollständigt
  - Verbesserung: Änderung der Webhook-API

- 1.52 @ 10.05.2026 11:48
  - Fix: Änderung von deprecated php code
  - Verbesserung: Verbindungstyp "über IP-Symcon" wird als "derzeit nicht funktionsfähig" ausgewiesen
  - Verbesserung: beim Löschen einer Instanz werden die zugehörigen WebHook- und WebOAuth-Einträge ebenfalls gelöscht
  - update submodule CommonStubs

- 1.51 @ 27.03.2026 14:44
  - Fix: Anpassung für IPS 9
  - update submodule CommonStubs

- 1.50 @ 17.12.2025 10:46
  - Verbesserung: Rückmeldung eine WebHook-Aufrufs nun detaillierter; zusätzlich ist der Debug umfangreicherer
  - Verbesserung: Auswerten der PUSH-Nachricht zur Aktualisierung der Variablen "Kamera-Status" und "Licht-Modus"
  - Verbesserung: Setzen der Variablen "Kamera-Status" und "Licht-Modus" nach erfolgreicher Durchführung der jeweiligen Variable-Aktion
  - Verbesserung: HTTP-Aufrufe mit HTTP-Code 429 (too may requests) mehrfach wiederholen (analog zu fehlgeschlagenen HTTP-Aufrufen in v1.47)
  - update submodule CommonStubs

- 1.49.1 @ 03.09.2025 17:01
  - Korrektur: Änderung zu 1.49

- 1.49 @ 22.08.2025 10:40
  - Korrektur: API-Aufrufe an aktuelle Dokumentation angepasst

- 1.48.1 @ 04.08.2025 11:03
  - Fix: alter Hostname "app.netatmo.net" übersehen (Nachtrag zu v1.48)

- 1.48 @ 17.07.2025 11:16
  - Änderung: API-Server wurden geändert (api.netatmo.net -> api.netatmo.com)
  - Verbesserung: Umgang mit der lokalen URL, insbesondere, wenn die Kamera mal keine lokale IP hat

- 1.47 @ 12.04.2025 11:42
  - Verbesserung: ein aufgrund Nichterreichbarkeit des Servers fehlgeschlagener HTTP-Aufruf wird mehrfach wiederholt.
    Der Timeout des Abrufs und die Anzahl der Versuche und die Verzögerung zwischen den Versuchen kann nun eingestellt werden.
    Achtung: Hinweis zu diesen Einstellungen im README.md beachten

- 1.46 @ 16.03.2025 09:21
  - Verbesserung: Überprüfung der von Netatmo als lokale Adresse gemeldeten IP der Kamera anhand der angegebenen "lokale CIDR's".
    Hintergrund: bei einem Neustart der Kamera wird in der Netatmo-Cloud manchmal eine lokale IP-Adresse vermerkt (bei mir typischerweise *169.254.190.x*), die aber gar nicht die lokale Adresse der Kamera ist.
    Das führt in Folge dazu, das im Modul versucht wird, Bilder (u.a. für die Timeline) von dieser Adresse zu holen, was mit Timeout fehlschlägt. Das summiert sich dann u.U. zu einem langlaufenden Thread.
	Im Zweifelsfall werden die Bilder dann jetzt über die "vpn_url" geholt.

- 1.45 @ 03.01.2025 14:17
  - update submodule CommonStubs

- 1.44 @ 23.10.2024 17:06
  - Änderung: nach Wegfall des Passwort-basierten Logins (siehe v1.32) ist nun ein Login per OAuth-Login möglich; die manuelle Eingabe des "RefreshToken" entfällt bei aktiven Symcon-Connect.
  - update submodule CommonStubs

- 1.43 @ 01.08.2024 14:28
  - Änderung: nach Wegfall des Passwort-basierten Logins (siehe v1.32) nun die Konfiguration von Benutzerkennung und Passwort bereinigt
  - update submodule CommonStubs

- 1.42.2 @ 21.02.2024 11:07
  - Fix: Absicherung des Zugriffs auf den Inhalt von Medienobjekten
  - Fix: Zugriff auf Medien-Objekt 'Person' nochmals angepasst
  - update submodule CommonStubs

- 1.42.1 @ 16.02.2024 17:34
  - Fix: Zugriff auf Medien-Objekte waren z.T. noch per Name

- 1.42 @ 07.02.2024 17:59
  - Fix: Absicherung von Zugriffen auf andere Instanzen in Konfiguratoren

- 1.41 @ 29.01.2024 11:11
  - Änderung: Medien-Objekte haben zur eindeutigen Identifizierung jetzt ebenfalls ein Ident

- 1.40 @ 25.01.2024 15:23
  - Neu: Schalter, um Daten zu API-Aufrufen zu sammeln
    Die API-Aufruf-Daten stehen nun in einem Medienobjekt zur Verfügung
  - update submodule CommonStubs

- 1.39 @ 30.12.2023 18:11
  - Fix: bei dem Abruf eines Live-Videos gibt es bei der IPS-Version 7 eine Fehlermeldumg.
    Korrektur muss in dem Custom-Script "ProcessStreamURL.php" erfolgen; Zeile 95 in der Vorlage "docs/processStreamURL.php":
	- alt: if (preg_match('/firefox/i', $SERVER['HTTP_USER_AGENT']) || preg_match('/[5-9]\.[2-9]/', IPS_GetKernelVersion())) {
	- neu: if (preg_match('/firefox/i', $SERVER['HTTP_USER_AGENT']) || (float) IPS_GetKernelVersion() >= 5.2) {

- 1.38 @ 29.12.2023 18:22
  - Neu: Videotürklingel integriert

- 1.37 @ 10.12.2023 10:49
  - Neu: ab IPS-Version 7 ist im Konfigurator die Angabe einer Import-Kategorie integriert, daher entfällt die bisher vorhandene separate Einstellmöglichkeit

- 1.36 @ 23.11.2023 16:39
  - Neu: Kamerainstanz hat neue Option zur Entscheidung, ob bevorzugt die lokale Kamer-URL genommen wird oder die VPN-URL
  - Fix: Konfigurator erkennt nun auch überflüssige Rauch- und CO-Melder
  - Fix: Bug in der Vorlage "processUrlChanged.php"
  - Fix: fehlerhafte "lokale CIDR's" verursachen keinen Absturz mehr
  - Verbesserung: Länge der SelectScript-Properties erhöht
  - update submodule CommonStubs

- 1.35 @ 15.10.2023 15:40
  - Fix: Absicherung von fehlenden Media-Objekten (z.B. frisch eingerichtete Instanz)
  - Fix: die Statistik der ApiCalls wird nicht mehr nach uri sondern nur noch host+cmd differenziert
  - update submodule CommonStubs

- 1.34 @ 26.09.2023 07:40
  - Neu: CO-Melder integriert
  - Neu: Ermittlung von Speicherbedarf und Laufzeit (aktuell und für 31 Tage) und Anzeige im Panel "Information"
  - update submodule CommonStubs

- 1.33 @ 28.07.2023 11:33
  - Vorbereitung auf IPS 7 / PHP 8.2: Änderung der "webfront/user"-Struktur
  - Neu: Schalten von Kamera und Flutlicht über die Netatmo-API
  - Neu: Status der Sirene (natürlich nur bei Aussenkamera mit Sirene)

- 1.32 @ 15.07.2023 15:31
  - Hotfix: Umgehung des Problems, das ein Login mit Entwicklerschlüssel nicht mehr möglich ist
  - Fix: README korrigiert

- 1.31 @ 05.07.2023 11:56
  - Neu: Anpassung an die geänderte Netatmo-API
    Dies betrifft unter anderem und im Besonderen die Bilder - diese müssen nun direkt herunter geladen werden und werden daher in einem Verzeichnis
	".../webfront/user/netatmo-images/" abgelegt.
	Dieser Cache wird in Abhängigkeit von der eingestellten Aufbewahrung der Netatmo-Meldungen automatisch aufgeräumt.
  - Neu: Schalter, um die Meldung eines inaktiven Gateway zu steuern
  - Vorbereitung auf IPS 7 / PHP 8.2
  - update submodule CommonStubs
    - Absicherung bei Zugriff auf Objekte und Inhalte

- 1.30.12 @ 01.05.2023 10:26
  - Fix: buildTimeline.php angepasst (Beispiel-Script für "ProcessEvents") wegen der Einführung von Rauchmeldern

- 1.30.11 @ 20.04.2023 10:39
  - Fix: Variable "WifiStatus" wurde verkehrt ausgewertet

- 1.30.10 @ 16.04.2023 11:35
  - Neu: diverse Variablen in NetatmoSecurityDetector um den Status von PUSH-Nachrichten auszuwerten

- 1.30.9 @ 11.04.2023 09:34
  - Neu: optionale Anzeige, ob die Kamera mit dem lokalen Netzwerk verbunden ist

- 1.30.8 @ 15.03.2023 09:41
  - Neu: die Events zu "NACamDoorTag" (tag_big_move, tag_small_move) werden nun übernommen und stehen damit in den Notifications und Events zur Verfügung

- 1.30.7 @ 13.03.2023 10:50
  - Fix: Umgang mit Events bei mehr als einem "Home" korrigiert
  - Neu: erste Schritte zur Auswertung von "NACamDoorTag"

- 1.30.6 @ 11.03.2023 06:34
  - Fix: NetatmoSecurityDetector (fehlende Variable)

- 1.30.5 @ 06.03.2023 06:33
  - Fix: NetatmoSecurityDetector

- 1.30.4 @ 28.02.2023 18:05
  - Neu: NetatmoSecurityDetector überarbeitet

- 1.30.3 @ 28.02.2023 14:59
  - Neu: NetatmoSecurityDetector überarbeitet

- 1.30.2 @ 28.02.2023 12:05
  - Neu: Prototyp von NetatmoSecurityDetector

- 1.30.1 @ 28.02.2023 10:30
  - Fix: Absturz im Konfigurator bei Rauchmeldern

- 1.30 @ 24.02.2023 17:25
  - Neu: Vorbereitung zur Übernahme der Daten vom Rauch- und Kohlenmonoxidmelder

- 1.29 @ 05.02.2023 09:29
  - Fix: Bug in GetHomeStatus() bei Anmeldung über Symcon-Connect
  - Neu: Führen einer Statistik der API-Calls im IO-Modul, Anzeige als Popup im Experten-Bereich
  - Fix: Schreibfehler in Kommentaren in Beispiel-Scripten
  - update submodule CommonStubs

- 1.28 @ 19.10.2022 17:34
  - Fix: Verbesserung in MessageSink() um VM_UPDATE-Meldungen zu vermeiden

- 1.27.2 @ 19.10.2022 09:16
  - Fix: README
  - update submodule CommonStubs

- 1.27.1 @ 16.10.2022 13:25
  - Fix: Fehler in 1.27

- 1.27 @ 13.10.2022 10:24
  - Fix: Bezeichnung der Event-Typen in der Netatmo-API hat sich teilweise geändert
    (die Netatmo-Dokumentation entspricht nicht der Realität)

- 1.26.2 @ 12.10.2022 14:44
  - Konfigurator betrachtet nun nur noch Geräte, die entweder noch nicht angelegt wurden oder mit dem gleichen I/O verbunden sind
  - update submodule CommonStubs

- 1.26.1 @ 07.10.2022 13:59
  - update submodule CommonStubs
    Fix: Update-Prüfung wieder funktionsfähig

- 1.26 @ 06.09.2022 16:13
  - Erweiterung: optionale Variable "Bewegungsmelder", wird aufgrund der von der Kamera gemeldeten Ereignisse gesetzt und nach 60s wieder zurück gesetzt.

- 1.25.1 @ 16.08.2022 09:50
  - Fix: Fehler in RequestAction() von NetatmoSecurityPerson
  - update submodule CommonStubs
    Fix: in den Konfiguratoren war es nicht möglich, eine Instanz direkt unter dem Wurzelverzeichnis "IP-Symcon" zu erzeugen

- 1.25 @ 17.07.2022 12:00
  - Fix: das FTP-Verzeichnis wurde unter Umständen nicht aufgeräumt

- 1.24 @ 09.07.2022 12:29
  - einige Funktionen (GetFormElements, GetFormActions) waren fehlerhafterweise "protected" und nicht "private"
  - interne Funktionen sind nun private und ggfs nur noch via IPS_RequestAction() erreichbar
  - Fix: Angabe der Kompatibilität auf 6.2 korrigiert
  - Verbesserung: IPS-Status wird nur noch gesetzt, wenn er sich ändert
  - update submodule CommonStubs
    Fix: Ausgabe des nächsten Timer-Zeitpunkts
    Fix: keine korrekte Registrierung für OAuth

- 1.23.8 @ 17.05.2022 15:38
  - update submodule CommonStubs
    Fix: Absicherung gegen fehlende Objekte

- 1.23.7 @ 16.05.2022 11:45
  - verbessertes Verhalten bei einem HTTP-Fehler

- 1.23.6 @ 10.05.2022 15:06
  - update submodule CommonStubs
  - SetLocation() -> GetConfiguratorLocation()
  - weitere Absicherung ungültiger ID's

- 1.23.5 @ 03.05.2022 15:23
  - Ausgabe der URL's im Experten-Bereich 
  - Korrektur des Netatmo-Webhook (Fehler aus 1.23)

- 1.23.4 @ 01.05.2022 12:42
  - Webhook besser prüfen

- 1.23.3 @ 30.04.2022 09:49
  - Überlagerung von Translate und Aufteilung von locale.json in 3 translation.json (Modul, libs und CommonStubs)

- 1.23.2 @ 26.04.2022 12:37
  - Korrektur: self::$IS_DEACTIVATED wieder IS_INACTIVE
  - IPS-Version ist nun minimal 6.0

- 1.23.1 @ 24.04.2022 10:48
  - Übersetzung vervollständigt

- 1.23 @ 20.04.2022 11:47
  - Implememtierung einer Update-Logik
  - diverse interne Änderungen

- 1.22 @ 16.04.2022 11:21
  - Anpassungen an IPS 6.2 (Prüfung auf ungültige ID's)
  - Konfigurator zeigt nun auch Instanzen an, die nicht mehr zu den vorhandenen Geräten passen
  - Anzeige der Referenzen der Instanz incl. Statusvariablen und Instanz-Timer
  - submodule libs/CommonStubs
  - Korrektur: Speicherung der Informationen für snapshot und vignette in notifications

- 1.21 @ 14.09.2021 16:48
  - Fix: Aufräumen des FTP-Verzeichnisses funktionierte nicht (mehr)

- 1.20 @ 14.07.2021 17:24
  - PHP_CS_FIXER_IGNORE_ENV=1 in github/workflows/style.yml eingefügt
  - docs/buildTimeline.php: korrekte Typ-Konversion
  - Schalter "Instanz ist deaktiviert" umbenannt in "Instanz deaktivieren"

- 1.19 @ 12.09.2020 11:48
  - LICENSE.md hinzugefügt
  - Nutzung von HasActiveParent(): Anzeige im Konfigurationsformular sowie entsprechende Absicherung von SendDataToParent()
  - interne Funktionen sind nun "private"
  - library.php in local.php umbenannt
  - Traits des Moduls haben nun Postfix "Lib"
  - define's durch statische Klassen-Variablen ersetzt
  - Erkennung, ob es der Zugriff auf die Kameras lokal ist, verbessert

- 1.18 @ 17.06.2020 18:52
  - fehlertolerantere Verarbeitung von Daten aus Netatmo im Konfigurator

- 1.17 @ 08.04.2020 12:18
  - define's durch statische Klassen-Variablen ersetzt

- 1.16 @ 06.03.2020 20:14
  - Wechsel des Verbindungstyp wird nun automatisch erkannt
  - Verwendung des OAuth-AccessToken korrigiert

- 1.15 @ 16.02.2020 15:40
  - bei IPS_SHUTDOWN wird DropWebhook() aufgerufen; da das Modul die Events von Netatmo nicht mehr abarbeiten kann,
    würde der WebHook ggfs. für 24h gesperrt werden.

- 1.14 @ 14.02.2020 11:37
  - Bugfix zu 1.23: Zugriff auf Licht funktionierte nicht mehr
  - Funktion in der IO-Konfiguration, um die Token zu löschen

- 1.13 @ 03.02.2020 15:35
  - Ergänzung um die Möglichkeit per OAuth anzumelden<br>
    Achtung: in der IO-Instanz den Verbindungstyp nach dem Update auf _Entwickler-Schlüssel_ setzen!
  - Abfangen von HTTP-Error 406, wenn kein WebHook registriert ist
  - Bugfix: die setperson*-API-Aufrufe sind POST, nicht GET

- 1.12 @ 06.01.2020 11:17
  - Nutzung von RegisterReference() für im Modul genutze Objekte (Scripte, Kategorien etc)
  - SetTimerInterval() erst nach KR_READY

- 1.11 @ 01.01.2020 15:47
  - fix wegen 'strict_types=1'
  - Schreibfehler korrigiert

- 1.10 @ 19.12.2019 14:09
  - Anpassungen an IPS 5.3
    - Formular-Elemente: 'label' in 'caption' geändert

- 1.9 @ 09.12.2019 19:29
  - Auswertung der Statis eines Firmware-Updates

- 1.8 @ 01.12.2019 10:18
  - korrektes Erkennen des Status von SD-Karte
  - Bereitstellen der Icons von SD-Karte (ok, nicht ok), FTP (erfolgreich, fehlerhaft), Kamera (gestartet, verbunden, getrennt)
  - Beispiel-Script docs/buildTimeline.php mit optionalem Video-Autoplay

- 1.7 @ 23.11.2019 11:31
  - beim Systemboot werden die Konfiguration eventuell als ungültig markiert.

- 1.6 @ 13.10.2019 13:18
  - Anpassungen an IPS 5.2
    - IPS_SetVariableProfileValues(), IPS_SetVariableProfileDigits() nur bei INTEGER, FLOAT
    - Dokumentation-URL in module.json
  - Umstellung auf strict_types=1
  - Umstellung von StyleCI auf php-cs-fixer

- 1.5 @ 14.08.2019 12:56
  - push_type "alert" ignorieren
  - Ermittlung der Variable "Status" bezieht nun Kamera-, SD-Karten- und Stromversorgungsstatus mit ein

- 1.4 @ 09.08.2019 14:32
  - zusätzlicher Debug bei der Einrichtung des WebHook
  - NACamera-connected & NACamera-disconnected hinzugefügt
  - opt. Ermittlung der Wifi-Signalstärke

- 1.3 @ 04.08.2019 15:40
  - IP-Symcon IP-Adresse und Portnummer als Konfigurationsfeld vorgesehen zur Unterstützung komplexer Netzwerke, z.B. Docker

- 1.2 @ 01.08.2019 18:29
  - AddWebHook() wird nun jedesmal gemacht, wenn der ApiToken abgelaufen ist.
  - buildTimele.php ergänzt (+ 'max_vignettes', 'autoload')
  - processStreamURL.php ergänzt ('mp4' + controls, autoload)

- 1.1 @ 30.07.2019 19:07
  - Absicherung bei fehlerhafter _ImportCategoryID_
  - Anlage ohne gesetzte Import-Kategorie erfolgt in der Kategorie IP-Symcon/IP-Symcon

- 1.0 @ 25.07.2019 11:01
  - Initiale Version
