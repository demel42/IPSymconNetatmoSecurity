# IPSymconNetatmoSecurity

[![IPS-Version](https://img.shields.io/badge/Symcon_Version-8.2+-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
![Code](https://img.shields.io/badge/Code-PHP-blue.svg)
[![License](https://img.shields.io/badge/License-CC%20BY--NC--SA%204.0-green.svg)](https://creativecommons.org/licenses/by-nc-sa/4.0/)

## Dokumentation

**Inhaltsverzeichnis**

1. [Funktionsumfang](#1-funktionsumfang)
2. [Voraussetzungen](#2-voraussetzungen)
3. [Installation](#3-installation)
4. [Funktionsreferenz](#4-funktionsreferenz)
5. [Konfiguration](#5-konfiguration)
6. [Anhang](#6-anhang)
7. [Versions-Historie](#7-versions-historie)

## 1. Funktionsumfang

Anschluss der Geräte, die von Netatmo unter dem Beriff _Security_ zusammengefasst sind:
- Aussenkamera (_Outdoor_ bzw. _Presence_)
- Innenkamera (_Indoor_ bzw. _Welcome_)
- Videotürklingel
- Rauchmelder
- Kohlenmonoxid-Melder
- Fenster- und Türsensoren (_Tags_)
Hinweis: für den Rauchmelder sowiet die Sensoren gibt es mangels eigener Testmöglichkeit noch keine Implementierung.

Je nach Produktyp umfasst das Modul folgende Funktionen:
- Abruf des Status
- Speicherung der Ereignisse für eine definierbaren Zeitraum
- Empfang von Mitteilungen via WebHook
- Ermittlung der URL's zu Abruf von Videos und Snapshots (Live und historisch)
- Einbindung der optional von Netatmo per _FTP_ übertragenen Videos
- Steuerung (Kamera aus/ein, Licht ...)
- Verwaltung der identifizierten Personen sowie Steuerung (_kommt_, _geht_)

## 2. Voraussetzungen

 - Symcon ab Version 8.2
 - ein Netatmo Security-Modul (also Kamera oder Rauchmelder)
 - den "normalen" Benutzer-Account, der bei der Anmeldung der Geräte bei Netatmo erzeugt wird (https://my.netatmo.com)
 - Symcon Connect<br>
   **oder**<br>
 - einen Account sowie eine "App" bei Netatmo Connect, um die Werte abrufen zu können (https://dev.netatmo.com)<br>
   Achtung: diese App ist nur für den Zugriff auf Netatmo-Security-Produkte gedacht; das Modul benutzt die Scopes _read_presence access_presence read_camera write_camera access_camera read_smokedetector_.<br>
   Eine gleichzeitige Benutzung der gleichen Netatmo-App für andere Bereiche (z.B. Weather) stört sich gegenseitig.<br>
   Die Angabe des WebHook in der App-Definition ist nicht erforderlich, das führt das IO-Modul selbst durch.

Hinweis: Die Statusvariablen werden ausschließlich vom Modul beschrieben; ein `SetValue()` aus eigenen Skripten auf diese Variablen ist nicht möglich (ab Version 2.0).

## 3. Installation

### a. Installation des Moduls

Im [Module Store](https://www.symcon.de/service/dokumentation/komponenten/verwaltungskonsole/module-store/) ist das Modul unter dem Suchbegriff *NetatmoSecurity* zu finden.<br>
Alternativ kann das Modul über [Module Control](https://www.symcon.de/service/dokumentation/modulreferenz/module-control/) unter Angabe der URL `https://github.com/demel42/IPSymconNetatmoSecurity` installiert werden.

### b. Einrichtung in IPS

#### NetatmoSecurityIO

In IP-Symcon nun unterhalb von _I/O Instanzen_ die Funktion _Instanz hinzufügen_ auswählen, als Hersteller _Netatmo_ und als Gerät _NetatmoSecurity I/O_ auswählen.
Num muss man im I/O-Modul den Verbindungstyp auswählen

#### über Symcon Connect
_bei Netatmo anmelden_ auswählen und auf der Netatmo Login-Seite Benutzernamen und Passwort eingeben.
Anmerkung: auch wenn hier alle möglichen Netamo-Produkte aufgelistet sind, bezieht sich das Login nur auf die Produkte dieses Moduls.

#### mit eigenem Entwicklerschlüssel
In dem Konfigurationsdialog die Netatmo-Zugangsdaten eintragen.

#### NetatmoSecurityConfig

Dann unter _Konfigurator Instanzen_ analog den Konfigurator _NetatmoSecurity Konfigurator_ hinzufügen.

Hier werden alle Security-Produkte, die mit dem, in der I/O-Instanz angegebenen, Netatmo-Konto verknüpft sind, angeboten; aus denen wählt man ein Produkt aus.

Mit den Schaltflächen _Erstellen_ bzw. _Alle erstellen_ werden das/die gewählte Produkt anlegt.

Zur Zeit werden die folgende Produkttypen unterstützt:

| Produkt-Typ | Bezeichnung               | Modul |
| :---------- | :------------------------ | :---- | 
| NOC         | Outdoor Camera (Presence) | NetatmoSecurityCamera |
| NACamera    | Indoor Camera (Welcome)   | NetatmoSecurityCamera |

Der Aufruf des Konfigurators kann jederzeit wiederholt werden.

Die Produkte werden aufgrund der _Produkt-ID_ sowie der _Heim-ID_ identifiziert.

Zu den Geräte-Instanzen werden im Rahmen der Konfiguration Produkttyp-abhängig Variablen angelegt. Zusätzlich kann man in dem Modultyp-spezifischen Konfigurationsdialog weitere Variablen aktivieren.

Die Instanzen können dann in gewohnter Weise im Objektbaum frei positioniert werden.

## 4. Funktionsreferenz

### NetatmoSecurityIO

`NetatmoSecurity_UpdateData(int $InstanzID)`<br>
ruft die Daten der Netatmo-Security-Produkte ab. Wird automatisch zyklisch durch die Instanz durchgeführt im Abstand wie in der Konfiguration angegeben.

### NetatmoSecurityCamera

#### _Outdoor_ und _Indoor_

`NetatmoSecurity_GetVpnUrl(int $InstanzID)`<br>
liefert die externe URL der Kamera zurück

`NetatmoSecurity_GetLocalUrl(int $InstanzID)`<br>
liefert die interne URL der Kamera zurück oder _false_, wenn nicht vorhanden

`NetatmoSecurity_GetLiveVideoUrl(int $InstanzID, string $resolution, bool $preferLocal)`
liefert die (interne oder externe) URL des Live-Videos der Kamera zurück oder _false_, wenn nicht vorhanden.
_resolution_ hat die Ausprägungen: _poor_, _low_, _medium_, _high_.
_preferLocal_ besagt, ob die lokale oder die öffentliche IP der Kamera benutzt werden soll

`NetatmoSecurity_GetLiveSnapshotUrl(int $InstanzID, bool $preferLocal)`<br>
liefert die (interne oder externe) URL des Live-Snapshots der Kamera zurück oder _false_, wenn nicht vorhanden
_preferLocal_ besagt, ob die lokale oder die öffentliche IP der Kamera benutzt werden soll

`NetatmoSecurity_GetVideoUrl(int $InstanzID, string $video_id, string $resolution, bool $preferLocal)`<br>
liefert die (interne oder externe) URL eines gespeicherten Videos zurück oder _false_, wenn nicht vorhanden.
_resolution_ hat die Ausprägungen: _poor_, _low_, _medium_, _high_.
_preferLocal_ besagt, ob die lokale oder die öffentliche IP der Kamera benutzt werden soll

`NetatmoSecurity_GetPictureUrl(int $InstanzID, string $id, string $key)`<br>
liefert die URL eines gespeicherten Bildes (_Snapshot_ oder _Vignette_) zurück oder _false_, wenn nicht vorhanden
**Achtung: Funktionalität wird von der Netatmo-API nicht mehr unterstützt!**


`NetatmoSecurity_GetSnapshotFilename4Event(int $InstanzID, string $event_id)`<br>
liefert den Dateiname eines Snapschusses eines Events zurück oder _false_, wenn nicht vorhanden.

`NetatmoSecurity_GetVignetteFilename4Event(int $InstanzID, string $event_id)`<br>
liefert den Dateiname einer Vignette eines Events zurück oder _false_, wenn nicht vorhanden.

`NetatmoSecurity_GetSnapshotFilename4Subevent(int $InstanzID, string $subevent_id)`<br>
liefert den Dateiname eines Snapschusses eines Sub-Events zurück oder _false_, wenn nicht vorhanden.

`NetatmoSecurity_GetVignetteFilename4Subevent(int $InstanzID, string $subevent_id)`<br>
liefert den Dateiname einer Vignette eines Sub-Events zurück oder _false_, wenn nicht vorhanden.

`NetatmoSecurity_GetSnapshotFilename4Notification(int $InstanzID, string $notification_id)`<br>
liefert den Dateiname eines Snapschusses einer Benachrichtigungen zurück oder _false_, wenn nicht vorhanden.

`NetatmoSecurity_GetVignetteFilename4Notification(int $InstanzID, string $notification_id)`<br>
liefert den Dateiname einer Vignette einer Benachrichtigungen zurück oder _false_, wenn nicht vorhanden.


`NetatmoSecurity_GetVideoFilename(int $InstanzID, string $video_id, int $tstamp)`<br>
liefert den Dateiname eines gespeicherten Videos zurück oder _false_, wenn nicht vorhanden (setzt die Übertragung der Videos per FTP voraus)

`NetatmoSecurity_CleanupVideoPath(int $InstanzID)`<br>
bereinigt das Verzeichnis der (per FTP übertragenen) Videos


`NetatmoSecurity_GetEvents(int $InstanzID)`<br>
liefert alle gespeicherten Ereignisse der Kamera; Datentyp siehe _Events_.
Die Liste ist json-kodiert und zeitlich aufsteigend sortiert.

`NetatmoSecurity_SearchEvent(int $InstanzID, string $event_id)`<br>
Sucht einen Event in den gespeicherten Events

`NetatmoSecurity_SearchSubEvent(int $InstanzID, string $subevent_id)`<br>
Sucht einen Sub-Event in den gespeicherten Events

`NetatmoSecurity_DeleteEvent(int $InstanzID, string $event_id)`<br>
löscht den angegeben Event.
Damit kann man z.B. unerwünscht Ereignisse automatisch löschen. Achtung: das geht leider **nicht** im _Script bei Benachrichtigungen_, da hier die Ereignisse bei netatmo noch nicht vorliegen.
Beispiel siehe [docs/processEventsCleanup.php](docs/processEventsCleanup.php).

`NetatmoSecurity_GetVideoUrl4Event(int $InstanzID, string $event_id, string $resolution, bool $preferLocal)`<br>
Liefert die URL des Videos zu einem bestimmten Event
_resolution_ hat die Ausprägungen: _poor_, _low_, _medium_, _high_.
_preferLocal_ besagt, ob die lokale oder die öffentliche IP der Kamera benutzt werden soll

`NetatmoSecurity_GetSnapshotUrl4Event(int $InstanzID, string $event_in, bool $preferLocal)`<br>
Liefert die URL des Snapshot zu einem bestimmten Event.
_preferLocal_ besagt, ob die lokale oder die öffentliche IP der Kamera benutzt werden soll

`NetatmoSecurity_GetVignetteUrl4Event(int $InstanzID, string $event_in, bool $preferLocal)`<br>
Liefert die URL der Vignette zu einem bestimmten Event.
_preferLocal_ besagt, ob die lokale oder die öffentliche IP der Kamera benutzt werden soll

`NetatmoSecurity_GetSnapshotUrl4Subevent(int $InstanzID, string $subevent_id, bool $preferLocal)`<br>
Liefert die URL des Snapshot zu einem bestimmten Sub-Event.
_preferLocal_ besagt, ob die lokale oder die öffentliche IP der Kamera benutzt werden soll
Anmerkung: als Snapshot bezeichnet Netatmo in diesem Zusammenhang das Bild, das zum Erzeugen eines Ereingnisses geführt hat

`NetatmoSecurity_GetVignetteUrl4Subevent(int $InstanzID, string $subevent_id, bool $preferLocal)`<br>
Liefert die URL der Vignette zu einem bestimmten Sub-Event.
_preferLocal_ besagt, ob die lokale oder die öffentliche IP der Kamera benutzt werden soll
Anmerkung: als Vignette bezeichnet Netatmo in diesem Zusammenhang den Bildausschnitt, das zum Erzeugen eines Ereingnisses geführt hat


`NetatmoSecurity_GetNotifications(int $InstanzID)`<br>
liefert alle gespeicherten Benachrichtigungen der Kamera; Datentyp siehe _Notifications_.
Die Liste ist json-kodiert und zeitlich aufsteigend sortiert.

`NetatmoSecurity_SearchNotification(int $InstanzID, string $notification_id)`<br>
Sucht eine Notification in den gespeicherten Notifications. Achtung: nicht alle Benachrichtigungen haben eine _id_.

`NetatmoSecurity_GetSnapshotUrl4Notification(int $InstanzID, string $notification_id, bool $preferLocal)`<br>
Liefert die URL des Snapshot zu einer bestimmten Notification.
_preferLocal_ besagt, ob die lokale oder die öffentliche IP der Kamera benutzt werden soll

`NetatmoSecurity_GetVignetteUrl4Notification(int $InstanzID, string $notification_id, bool $preferLocal)`<br>
Liefert die URL der Vignette zu einer bestimmten Notification.
_preferLocal_ besagt, ob die lokale oder die öffentliche IP der Kamera benutzt werden soll


`NetatmoSecurity_GetPersonUrl(int $InstanzID, string $person_id, bool $preferLocal)`<br>
Liefert die URL zum Portait einer _Person_.
_preferLocal_ besagt, ob die lokale oder die öffentliche IP der Kamera benutzt werden soll

`NetatmoSecurity_GetFaceUrl(int $InstanzID, string $face_id, bool $preferLocal)`<br>
Liefert die URL zum Abbild eines (unbekannten) Gesichts (der Innenkamera).
_preferLocal_ besagt, ob die lokale oder die öffentliche IP der Kamera benutzt werden soll


`NetatmoSecurity_EventType2Icon(int $InstanzID, string $event_type, bool $asPath)`<br>
liefert das zu einem Ereignistyp passende Icon; mit _asPath_ steuert man, ob der Datenname ist oder der korrekte Pfad geliefert wird.
Beispiel siehe [docs/buildTimeline.php](docs/buildTimeline.php).

`NetatmoSecurity_EventType2Text(int $InstanzID, string $event_type)`<br>
liefert den zu einem Ereignistyp passende Text.


`NetatmoSecurity_WifiStrength2Icon(int $InstanzID, string $event_type, bool $asPath)`<br>
liefert das Icon zur Wifi-Signalstärke

`NetatmoSecurity_WifiStrength2Text(int $InstanzID, string $event_type)`<br>
liefert den zur Wifi-Signalstärke passende Text.


`NetatmoSecurity_GetTimeline(int $InstanzID, bool $withDeleted)`<br>
Zusammenfassung aus den Ereignissen und Benachrichtigungen. Es umfasst alle Ereignisse, von den Benachrichtigungen aber nur die, die
a) bisher noch nicht zu einem Ereignis wurden
b) die Benachrichtigungen, die nie zu einem Ereignis werden (z.N. Kameraüberwachung ein/aus).
Die Liste ist json-kodiert und zeitlich aufsteigend sortiert.
Der Paranmeter _withDeleted_ sterut, ob Ereignisse, die in der App gelöscht wurden, enthalten sind.

`NetatmoSecurity_MergeTimeline(int $InstanzID, string $total_timeline, string $add_timeline, string $tag)`<br>
Fügt _add_timeline_ der _total_timeline_ hinzu und versieht alle neuen Einträge mit dem Element _tag_.
Die Liste ist json-kodiert und zeitlich aufsteigend sortiert.
Beispiel siehe [docs/mergeTimelines.php](docs/mergeTimelines.php).


`NetatmoSecurity_SwitchCamera(int $InstanzID, int $mode)`<br>
schaltet die Kamera (0=aus, 1=ein)

`NetatmoSecurity_SwitchSiren(int $InstanzID, int $mode)`<br>
schaltet die Sirene (0=aus, 1=ein)


`NetatmoSecurity_GetServerUrl(int $InstanzID)`<br>
liefert die öffentliche (_ipmagic_) oder die lokale URL des Servers

#### _Outdoor_

`NetatmoSecurity_SwitchLight(int $InstanzID, int $mode)`<br>
schaltet das Licht (0=aus, 1=ein, 2=auto)

`NetatmoSecurity_DimLight(int $InstanzID, int $intensity)`<br>
stellt die Intensität das Lichtes ein (0..100%). <br>


`NetatmoSecurity_LoadTimelapse(int $InstanzID)`<br>
Fordert an und lädt die Netatmo-Zeitraffer-Darstellung für die zurückliegenden 24h.
Als Bezugszeitpunkt (für die Suche danach) gilt immer der Tag, ab dem die 24h beginnen.
D.h. das Video wird immer unter dem Datum des Vortags gespeichert.

`NetatmoSecurity_GetTimelapseFilename(int $InstanzID, int $refdate = 0)`<br>
Ermittlung der Datei mit der Zeitrafferdarstellung des angegebenen Referenzdatums

`NetatmoSecurity_GetTimelapseUrl(int $InstanzID, int $refdate = 0, bool $preferLocal)`<br>
Ermittlung der URL zu der Zeitrafferdarstellung des angegebenen Referenzdatums

`NetatmoSecurity_CleanupTimelapsePath(int $InstanzID)`<br>
bereinigt das Verzeichnis der Zeitraffer-Darstellungen


### NetatmoSecurityPerson

`NetatmoSecurity_SetPersonHome(int $InstanzID)`<br>
markiert die Person dieser Instanz als _anwesend_

`NetatmoSecurity_SetPersonAway(int $InstanzID)`<br>
markiert die Person dieser Instanz als _abwesend_

`NetatmoSecurity_SetPersonAllAway(int $InstanzID)`<br>
markiert die Personen der _Heim-ID_ dieser Instalz als _abwesend_

`NetatmoSecurity_GetPersonFaceUrl(int $InstanzID)`<br>
gibt die Url zu dem Bild der Person zurück.

#### WebHook

Das Modul stellt ein WebHook zur Verfügung, mit dem auf die Videos und Bilder zurückgegriffen werden kann (siehe Konfigurationsdialog).

**Zugangsschlüssel**: Ist in der Instanz ein _Zugangsschlüssel_ eingetragen (Schaltfläche _Neuen Zugangsschlüssel erzeugen_), beantwortet der WebHook Aufrufe von außerhalb des lokalen Netzes (z. B. über die Connect-Adresse) nur, wenn der Parameter _key=\<Zugangsschlüssel\>_ angegeben ist; sonst mit _403_. Aufrufe aus dem lokalen Netz (private Adressbereiche sowie die _lokalen CIDR's_) benötigen ihn nicht, ebenso die Symbole unter _imgs/_. Die vom Modul erzeugten URLs (z. B. _GetSnapshotUrl4Event()_, _GetPersonUrl()_) enthalten den Schlüssel automatisch; in eigenen URLs (z. B. im _iframe_ der Visualisierung oder in Scripten wie [docs/buildTimeline.php](docs/buildTimeline.php)) muss er ergänzt werden.
Ohne Zugangsschlüssel ist der WebHook für jeden erreichbar, der die Adresse kennt; das Konfigurationsformular weist dann oben darauf hin. Bestehende Installationen arbeiten so zunächst unverändert weiter, bis der Schlüssel gesetzt und in den eigenen URLs ergänzt ist.
Ist der WebHook der Kamera bzw. des IO nicht registriert oder einer anderen Instanz zugeordnet, weist ein Hinweis oben im Formular darauf hin.
Hinweis: Als lokal gilt allein die Absenderadresse der Verbindung. Aufrufe über die Connect-Adresse (_https://…ipmagic.de/hook/…_) kommen als lokale Verbindung von Symcon Connect an und benötigen den Schlüssel daher immer – auch aus dem eigenen WLAN, z. B. wenn ein _iframe_ in der Visualisierung die Connect-Adresse enthält. Steht ein Reverse-Proxy im lokalen Netz vor Symcon, erscheinen auch Aufrufe von außen mit dessen (lokaler) Adresse; dann sollte der Proxy den Zugriff selbst absichern.

| Kommando                                     | Bedeutung |
| :------------------------------------------- | :-------- |
| video?live                                   | liefert die (interne oder externe) URL zu dem Live-Video |
| video?event_id=\<event-id\>                  | liefert die URL der lokal gespeicherten MP4-Videodatei oder die (interne oder externe) URL zu dem Video |
|                                              | |
| snapshot?live                                | liefert die (interne oder externe) URL zu dem Live-Snapshot |
| snapshot?event_id=\<event-id\>               | liefert die (interne oder externe) URL zu dem Snapshot eines Events |
| snapshot?subevent_id=\<subevent-id\>         | liefert die (interne oder externe) URL zu dem Snapshot eines Sub-Events |
| snapshot?notification_id=\<notification-id\> | liefert die (interne oder externe) URL zu dem Snapshot einer Notification |
|                                              | |
| vignette?event_id=\<event-id\>               | liefert die (interne oder externe) URL zu der Vignette eines Events |
| vignette?subevent_id=\<subevent-id\>         | liefert die (interne oder externe) URL zu der Vignette eines Sub-Events |
| vignette?notification_id=\<notification-id\> | liefert die (interne oder externe) URL zu der Vignette einer Notification |
|                                              | |
| timelapse                                    | liefert die (interne oder externe) URL zu der Zeitrafferdarstellung |
|                                              | |
| person?person_id=\<person-id\>&content       | liefert das Bild einer Person |
| face?face_id=\<face-id\>&content             | liefert das Bild eines Gesichts |

Das _Kommando_ wird an den angegenegen WebHook angehängt; bei gesetztem Zugangsschlüssel (s. o.) und Aufruf von außerhalb des lokalen Netzes zusätzlich _key=\<Zugangsschlüssel\>_.

Bei allen Kommandos vom Typ _video_ kann die Option _resolution=\<resolution\>_ hinzugefügt werden; mögliche Werte sind  _poor_, _low_, _medium_, _high_, Standardwert ist _high_.

Bei allen Kommandos kann Option _result_ angfügt werden

| Option | Beschreibung |
| :----- | :------------| 
| html   | Standardwert, liefert einen kleine HMTL-Code, der per _iframe_ eigebunden werden kann |
| url    | es wird die reine URL, ansonsten ein einbettbarer HTML-Code geliefert |
| custom | es wird das in der Konfiguration angegebene Script aufgerufen. |

Hinweis zu dem _custom_-Script:
Dem Script wird übergeben:
- die _InstanceID_
- die ermittelte _url_ sowie bei dem Aruf des Live-Videos die URL des Live-Snapshots als _alternate_url_
- *_SERVER* als json-kodierter String, benutzen mit
```
$SERVER = json_decode($_IPS['_SERVER'], true);
```
Somit kann z.B.anhand von _$SERVER['HTTP_USER_AGENT']_ Browserspezifische Einstellungen vorgenommen werden
- *_GET* als json-kodierter String, benutzen mit
```
$GET = json_decode($_IPS['_GET'], true);
```
so können diesem Script beliebige Zusatzinformationen übergeben werden.

Das Ergebnis des Scriptes muss mit _echo_ ausgegeben werden und wird als Ergebnis des Webhook ausgegeben.

Ein Muster eines solchen Scriptes finden sich in [docs/processStreamURL.php](docs/processStreamURL.php); das wurde von [Coding Lizard](https://www.symcon.de/forum/members/11676-Coding-Lizard) entwickelt und zur Verfügung gestellt

Hinweis zu dem Video: die lokalen Kopien der Videos werden als MP4 von Netatmo geliefert. Das Abspielen von MP4-Dateien funktioniert nur bei IPS >= 5.2 oder mit dem Firefox-Browser und daher wird unter diesen Umständen die lokale Datei ignoriert.

Dem Kommando vom Type _timelapse_ kann die Option _date=\<refdate\>_ angehängt werden; das Format ist gemäß [strtotime()](https://www.php.net/manual/de/function.strtotime.php). Ohne diese Option wird gestrige Datum angenommen. Die Zeitrafferdarstellung wird als MP4 von Netatmo geliefert; die Einschränkungen der Darstellung gelten wie zuvor beschrieben.


## 5. Konfiguration

### NetatmoSecurityIO

#### Properties

| Eigenschaft                    | Typ     | Standardwert | Beschreibung |
| :----------------------------- | :------ | :----------- | :----------- |
| Verbindungstyp                 | integer | 0            | _Netatmo über Symcon Connect_ oder _Netatmo Entwickler-Schlüssel_ |
|                                |         |              | |
| Netatmo-Zugangsdaten           | string  |              | Client-ID und -Secret von https://dev.netatmo.com; das Client-Secret wird verdeckt angezeigt und lässt sich mit _einblenden_ lesen |
|                                |         |              | |
| Aktualisiere Daten ...         | integer | 5            | Aktualisierungsintervall, Angabe in Minuten |
|                                |         |              | |
| Anzahl Ereignisse ...          | integer | 30           | Anzahl der Ereignisse die bei einem Update abgerufen werden _[1]_ |
|                                |         |              | |
| Webbook registrieren           | boolean | Nein         | Webhook zur Übernahme der Benachrichtigungen von Netatmo |
| Basis-URL                      | string  |              | URL, unter der IPS erreichbar ist; wird nichts angegeben, wird die IPS-Connect-URL verwendet|
|                                |         |              | |
| Aktualisiere Daten ...         | integer | 5            | Aktualisierungsintervall, Angabe in Minuten |
|                                |         |              | |
|                                |         |              | Behandlung von Kommunikationsfehlern _[2]_ |
| Timeout eines Abrufs           | integer | 15           | - Timeout eines HTTP-Aufrufs in Sekunden |
| Anzahl der Versuche            | integer | 3            | - Anzahl der Versuche nach Kommunikationsfehler |
| Verzögerung zwischen Versuchen | float   | 1            | - Verzögerung zwischen den Versuchen in Sekunden |
|                                |         |              | |
| API-Aufrufe sammeln            | boolean | true         | Daten zu den API-Aufrufen in einem Medienobjekt sammeln (Panel _Protokollierung und Debug_, dort auch die Schaltflächen zur API-Aufruf-Statistik) |

_[1]_: Hinweise zu _Anzahl Ereignisse_: Ereignisse, die nachträglich vom Benutzer in der Netatmo-App gelöscht werden, werden in IPS als gelöscht markiert. Um gelöschte Ereignisse erkennen zu können, muss eine ausreichende Menge an Ereignisse abgerufen werden; wie viele, hängt davon ab, wieviele Ereignisse stattfinden. Die Standardanzahl vom *30* reicht im Regelfall aus und sollte nur vorsichtig erhöht werden.

_[2]_: als Kommunikationsfehler werden die Abrufe definiert, bei der es keine qualifizierte Reaktion der Gegenseite gibt (also einen HTTP-Code).<br>
Achtung: die maximale Wartezeit in Sekunden berechnet sich wie folgt: ((*Timeout* + *Verzögerung*) * *Anzahl*) + 1 => solange ist der Thread der Instanz maximal blockiert!

#### Schaltflächen

| Bezeichnung                  | Beschreibung |
| :--------------------------- | :----------- |
| bei Netatmo anmelden         | durch Anmeldung bei Netatmo via Symcon Connect |
| Aktualisiere Daten           | führt eine sofortige Aktualisierung durch |
| Webhook registrieren         | registriert den WebHook erneut bei Netatmo |
| Webhook löschen              | löscht den WebHook bei Netatmo |
| Registrierte Webhooks anzeigen | zeigt die bei Netatmo registrierten WebHooks und die zuletzt empfangenen Daten |
| Modul-Informationen, Ressourcenverbrauch | Panel _Protokollierung und Debug_: Angaben zum Modul bzw. zum Ressourcenverbrauch der Instanz (als Dialog) |

Im Panel _Protokollierung und Debug_ lassen sich Geheimnisse (Token, Passwörter, Schlüssel), die im Debug normalerweise maskiert erscheinen, für eine einstellbare Zeit im Klartext anzeigen; der Experten-Bereich enthält Modul-Informationen und Ressourcenverbrauch.

### NetatmoSecurityConfig

#### Properties

| Eigenschaft               | Typ     | Standardwert | Beschreibung |
| :------------------------ | :------ | :----------- | :----------- |
| Kategorie                 | integer | 0            | Kategorie im Objektbaum, unter dem die Instanzen angelegt werden _[1]_ |
| Produkte                  | list    |              | Liste der verfügbaren Produkte |

_[1]_: nur bis IPS-Version 7 vorhanden, danach ist eine Einstellmöglichkeit Bestandteil des Standard-Konfigurators

Im Panel _Protokollierung und Debug_ stehen die Schaltflächen _Modul-Informationen_ und _Ressourcenverbrauch_.

### NetatmoSecurityCamera

#### Properties

werden vom Konfigurator beim Anlegen der Instanz gesetzt.

| Eigenschaft                | Typ     | Standardwert | Beschreibung |
| :------------------------- | :------ | :----------- | :----------- |
| Produkt-Typ                | string  |              | Identifikation, z.Zt _NACamera_, _NOC_ |
| Produkt-ID                 | string  |              | ID des Produktes |
| Heim-ID                    | string  |              | ID des "Heims" |
|                            |         |              | |
| letzte Kommunikation       | boolean | Nein         | letzte Kommunikation mit dem Netatmo-Server |
| letztes Ereignis           | boolean | Nein         | Zeitpunkt der letzten Änderung an Ereignissen durch Ereignis-Abruf |
| letzte Benachrichtigung    | boolean | Nein         | Zeitpunkt der letzten Benachrichtigung von Netatmo |
| Sirene                     | boolean | Nein         | Status/AKtion der Sirene, **nur bei OutdoorCamera** |
| Stärke des Wifi-Signals    | boolean | Nein         | Ausgabe des Signal in den Abstufungen: _schlecht_, _mittel_, _gut_, _hoch_|
| Bewegungsmelder            | boolean | Nein         | Variable mit dem Ergebnis des Kamera-Bewegungsmelders |
| Darstellungen verwenden    | boolean | (s. Text)    | Darstellungen statt Variablenprofilen verwenden (ab Symcon 9.0), siehe _Variablenprofile_ |
|                            |         |              | |
| Webhook                    | string  |              | Webhook, um Daten dieser Kamera abzufragen |
|  ... Zugangsschlüssel      | string  |              | Schlüssel für Aufrufe von außerhalb des lokalen Netzes (Parameter _key_), verdeckt, mit _einblenden_ lesbar; _Neuen Zugangsschlüssel erzeugen_ setzt einen zufälligen Wert (Übernehmen nicht vergessen) |
|  ... IPS IP-Adresse        | string  |              | DynDNS-Name oder IP des IPS-Servers |
|  ... IPS Portnummer        | integer | 3777         | Portnummer des IPS-Servers |
|  ... externe IP-Adresse    | string  |              | DynDNS-Name oder IP der externen Adresse des Internet-Anschlusses |
|  ... lokale CIDR's         | string  |              | durch Semikolon getrennte Liste der lokalen CIDR's (Netzwerke) |
|  ... lokale URL bevorzugen | boolean | Ja           | bevorzugt lokale Kamera-URL verwenden zum Abruf von Videos/Bildern |
|  ... Script                | integer |              | Script, das dem Aufruf des WebHook aufgerufen werden kann (siehe Aufbau des WebHook) |
|                            |         |              | |
| Ereignisse                 |         |              | |
|  ... max. Alter            | integer | 14           | automatisches Löschen nach Überschreitung des Alters (in Tagen) |
|  ... Script                | integer |              | Script, das beim Empfang neuer Ereignisse aufgerufen wird |
|                            |         |              | |
| Benachrichtigung           |         |              | |
|  ... max. Alter            | integer | 2            | automatisches Löschen nach Überschreitung des Alters (in Tagen) |
|  ... Script                | integer |              | Script, das beim Empfang einer Benachrichtigung aufgerufen wird |
|                            |         |              | |
| FTP-Verzeichnis            |         |              | |
|  ... Verzeichnis           | string  |              | Pfad relativ zum IPS-Userverzeichnis |
|  ... max. Alter            | integer | 14           | automatisches Löschen nach Überschreitung des Alters (in Tagen), **0** deaktiviert das Löschen |
|                            |         |              | |
| Zeitraffer-Darstellung     |         |              | **nur bei OutdoorCamera** |
|  ... Verzeichnis           | string  |              | Pfad relativ zum IPS-Userverzeichnis |
|  ... Startzeit             | integer | 0            | Tageszeit, wann das holen gestartet werden soll, **-1** deaktiviert die Funktion |
|  ... max. Alter            | integer | 7            | automatisches Löschen nach Überschreitung des Alters (in Tagen), **0** deaktiviert das Löschen |
|                            |         |              | |
| geänderte VPN-URL          |         |              | |
|  ... Script                | integer |              | Script, das bei Änderung der VPN-URL aufgerufen wird |
|                            |         |              | |
| Personen                   |         |              | **nur bei IndoorCamera** |
| Kategorie                  | integer | 0            | Kategorie im Objektbaum, unter dem die Instanzen angelegt werden _[1]_ |
| Personen                   | list    |              | Liste der verfügbaren Personen zu diesem Heim |

- Hinweis: damit die Videos abgerufen werden können, müssen diesen unterhalb von _webfront/user_ (ab IPS-Version unterhalb von _user:) liegen (zumindestens ist mir keine andere Möglichkeit bekannt). Wenn die Daten auf einem anderen Server (z.B. einem NAS) gespeichert werden, so kann das Verzeichnis ja passend gemountet werden.<br>
Das ist an sich unproblatisch, aber die Standard-Sicherung von IPS sichert das Webhook-Verzeichnis natprlich mit und damit wird die Sicherung deutlich größer.

- Warum gibt es die Möglichkeit die per FTP übertragenen Videos einzubinden? Der Zugriff ist schneller und die Darstellung besser, da die Daten nicht von der SD-Karte der Kamera geholt werden müssen.

- Erklärung zu _CIDR_: das ist die Angabe der Adresse und der Maske eines Netzwerks. EIne typische lokalen Netwerk wäre _192.168.178.0/24_ oder _192.168.178.0/255.255.255.0_. Siehe auch https://de.m.wikipedia.org/wiki/Classless_Inter-Domain_Routing.<br>
Die Angabe der externen IP und der lokalen CIDR's dienen zur Ermittlung, ob sich der Client im lokalen Netzwerk befindet und daher auf die lokalen Adresse der Kamera zugreifen kann oder die VPN-URL's von Netatmo verwendet werden muss. Ist nichts angegeben, wird angenommen, das ein Aufruf über die _http.://xxx.ipmagic.de_ immer von extern kommt.<br>
Wird die Seite per https aufgerufen (z. B. über _https://xxx.ipmagic.de_), wird immer die VPN-URL verwendet, weil der Browser die lokale http-Adresse der Kamera in einer https-Seite nicht nachlädt.

- Script bei Benachrichtigungen: das Script wird aufgerufen, wenn eine Benachrichtigung eingetroffen ist und verarbeitet wurde.<br>
Es dient dazu, bei einer Benachrichtigung direkt eine Meldung, z.B. ein _WFC_SendNotification()_ aufzurufen.
Dem Script wird neben der _InstanceID_ auch die neuen Benachrichtigungen als json-kodierte String in _new_notifications_ übergeben.<br>
Ein passendes Code-Fragment für ein Script zur Erstellung einer HTML-Box mit den Benachrichtigungen siehe _docs/processNotification.php_
Wichtig: die Laufzeit dieses Scriptes sollte so kurz wiel möglich sein.
Nachdem eine Benachrichtigung empfangen wurde, wird automatisch nach 5 Sekunden ein Datenabgleich angefordert und damit die Ereignisliste zeitnah vervollständigt.

- Script bei neuen Ereignissen: das Script wird aufgerufen, wenn bei dem zyklischen Abruf von Daten festgestellt wurde, das entweder neue Ereignisse eingetroffen sind oder ein vorhandenes Ereignis verändert oder gelöscht wurde.<br>
Dem Script wird neben der _InstanceID_ auch die neuen Benachrichtigungen als json-kodierte String in _new_events_ übergeben.<br>
Es dient dazu, z.B. eine Tabelle der Ereignisse zu erstelln und in einer HTML-Box abzulegen.

- Script bei geänderter VPN-URL: das Script wird aufgerufen, wenn die VPN-URL bei einem Datenabruf festgestellt wird, das sich die VPN-URL geändert hat (kann jederzeit erfolgen).
Rumpfscript siehe [docs/processUrlChanged.php](docs/processUrlChanged.php).

- Bewegungsmelder
wird gesetzt aufgrund der Ereignisse der Kamera, mögliche Werte:

_[1]_: nur bis IPS-Version 7 vorhanden, danach ist eine Einstellmöglichkeit Bestandteil des Standard-Konfigurators

| Wert | Bedeutung |
| :--- | :-------- |
| 0    | keine Bewegung |
| 1    | Bewegung erkannt |
| 2    | Person erkannt |
| 3    | bekannte Person erkannt (nur bei Innenkamera) |
| 4    | Tier erkannt |
| 5    | Fahrzeug erkannt (nur AUssenkamera) |

Wert wird nach 30 Sekunden auf *keine Bewegung* zurück gesetzt

### NetatmoSecurityPersons

#### Properties

| Eigenschaft               | Typ      | Standardwert | Beschreibung |
| :------------------------ | :------  | :----------- | :----------- |
| Personen-ID               | string   |              | ID der Person |
| Heim-ID                   | string   |              | ID des "Heim" |
| Pseudonym                 | string   |              | |
| Darstellungen verwenden   | boolean  | (s. Text)    | Darstellungen statt Variablenprofilen verwenden (ab Symcon 9.0), siehe _Variablenprofile_ |

### Variablenprofile

Es werden folgende Variablenprofile angelegt:
* Boolean<br>
NetatmoSecurity.Presence,
NetatmoSecurity.YesNo

* Integer<br>
NetatmoSecurity.CameraAction,
NetatmoSecurity.CameraStatus,
NetatmoSecurity.Doorbell,
NetatmoSecurity.LightAction,
NetatmoSecurity.LightIntensity,
NetatmoSecurity.LightModeStatus,
NetatmoSecurity.MotionType,
NetatmoSecurity.PowerStatus
NetatmoSecurity.SDCardStatus,
NetatmoSecurity.SirenAction,
NetatmoSecurity.SirenStatus,

Darstellungen statt Variablenprofilen (ab Symcon 9.0): in den Instanzen _NetatmoSecurityCamera_, _NetatmoSecurityDetector_ und _NetatmoSecurityPerson_ wählbar mit der Einstellung _Darstellungen statt Variablenprofilen verwenden_ (`use_presentation`). Die Variablen mit eigenen Variablenprofilen (`NetatmoSecurity.*`) erhalten dann eine Darstellung (_Wertanzeige_ mit den Texten und Hintergrundfarben wie im Profil, bei bedienbaren Variablen _Aufzählung_ bzw. _Schieberegler_), ebenso die Variablen mit Standardprofilen (`~UnixTimestamp` als _Datum/Uhrzeit_, `~Alert`/`~Alert.Reversed` als _Wertanzeige_). Bei Darstellungen legt das Modul keine Variablenprofile an; vorhandene bleiben erhalten und lassen sich im Experten-Bereich mit „Nicht mehr benutzte Variablenprofile löschen“ entfernen (nur Profile, die keine Variable mehr verwendet; Verwendung z. B. in Skripten wird nicht geprüft). Voreinstellung: bei einer neu angelegten Instanz Darstellungen, bei bestehenden Instanzen weiterhin Variablenprofile. Unter Symcon < 9.0 ist die Einstellung nicht sichtbar.

In _NetatmoSecurityCamera_, _NetatmoSecurityDetector_ und _NetatmoSecurityPerson_ stehen die Einstellung _Meldung erzeugen, wenn das Gateway inaktiv ist_ (`log_no_parent`) sowie das befristete unmaskierte Anzeigen von Geheimnissen sowie Modul-Informationen und Ressourcenverbrauch im Panel _Protokollierung und Debug_; der Konfigurator hat Modul-Informationen und Ressourcenverbrauch im Experten-Bereich.

### Datenstrukturen

#### Ereignisse (Events)

| Variable          | Datentyp       | optional | Bedeutung |
| :---------------- | :------------- | :------- | :-------- |
| id                | string         | nein     | ID de Ereignisses |
| tstamp            | UNIX-Timestamp | nein     | Zeitpunkt des Ereignisses |
| message           | string         | nein     | Nachrichtentext |
| deleted           | boolean        | ja       | das Ereignis wurde nachträglich (durch den Benutzer) gelöscht |
| video_id          | string         | ja       | |
| video_status      | string         | ja       | Ausprägungen: recording, available, deleted |
| person_id         | string         | ja       | |
| is_arrival        | boolean        | ja       | |
| module_id         | string         | ja       | ID eines zugeordneten Moduls (z.B. DoorTag) |
| subevents         | Objekt-Liste   | ja       | Liste der Einzel-Ereignisse |
|                   |                |          | |
| event_type        | String-Array   | ja       | Zusammnefassung der _event_typ_ der Sub-Events (nur bei _GetTimeline()_) |

#### Einzel-Ereignisse (Sub-Events)

| Variable          | Datentyp       | optional | Bedeutung |
| :---------------- | :------------- | :------- | :-------- |
| id                | string         | ja       | ID des Einzel-Erignisses (siehe Events) |
| tstamp            | UNIX-Timestamp | nein     | Zeitpunkt des Ereignisses |
| event_type        | string         | nein     | Type des Ereignisses |
| message           | string         | nein     | Nachrichtentext |
|                   |                |          | |
| snapshot.id       | string         | ja       | es gibt entweder _id_ + _key_ oder _filename_ |
| snapshot.key      | string         | ja       | |
| snapshot.filename | string         | ja       | |
| vignette.id       | string         | ja       | es gibt entweder _id_ + _key_ oder _filename_ |
| vignette.key      | string         | ja       | |
| vignette.filename | string         | ja       | |

- _event_type_: _human_, _animal_, _vehicle_, _movement_

#### Benachrichtigungen (Notifications)

| Variable          | Datentyp       | optional | Bedeutung |
| :---------------- | :------------- | :------- | :-------- |
| id                | string         | nein     | ID der Benachrichtigung |
| tstamp            | UNIX-Timestamp | nein     | Zeitpunkt der Benachrichtigung |
| push_type         | string         | nein     | Art der Benachrichtigung |
| event_type        | string         | nein     | Art des Ereignisses |
| message           | string         | nein     | Nachrichtentext |
| subevent_id       | string         | ja       | ID des Einzel-Erignisses (siehe _Sub-Events_) |
| snapshot.id       | string         | ja       | siehe _Sub-Events_ |
| snapshot.key      | string         | ja       | siehe _Sub-Events_ |
| vignette.id       | string         | ja       | siehe _Sub-Events_ |
| vignette.key      | string         | ja       | siehe _Sub-Events_ |
| module_id         | string         | ja       | ID eines zugeordneten Moduls (z.B. DoorTag) |
| persons           | Objekt-Liste   | ja       | Liste der Personen |

#### Person

| Variable          | Datentyp       | optional | Bedeutung |
| :---------------- | :------------- | :------- | :-------- |
| person_id         | string         | nein     | ID der Person |
| is_known          | boolean        | ja       | Person ist bekannt |
| face_url          | string         | ja       | URL zu dem Abbild der Person |

- _push_type_:
  - Benachrichtigung mit _Event_ oder _Sub-Event_<br>
	NACamera-movement, NOC-movement,<br>
	NACamera-human, NOC-human, NACamera-person,<br>
	NACamera-animal, NOC-animal,<br>
	NOC-vehicle,<br>
  - sonstige Benachrichtigung:<br>
    connection, NACamera-connection, NOC-connection,<br>
    disconnection, NACamera-disconnection, NOC-disconnection,<br>
    on, NACamera-on, NOC-on,<br>
    off, NACamera-off, NOC-off,<br>
    NOC-light_mode,<br>
    NOC-ftp, ftp-ok, ftp-nok,<br>
    NACamera-alarm_started<br>
    NACamera-tag_big_move, NACamera-tag_small_move,<br>
  - ignorierte Benachrichtigung:<br>
    daily_summary, topology_changed, webhook_activation<br>

## 6. Anhang

GUIDs
- Modul: `{99D79F62-B7C8-4A59-9A67-65456C6EE9BB}`
- Instanzen:
  - NetatmoSecurityIO: `{DB1D3629-EF42-4E5E-92E3-696F3AAB0740}`
  - NetatmoSecurityConfig: `{C4834515-843B-4B91-A998-6EA29FD9E7A8}`
  - NetatmoSecurityCamera: `{06D589CF-7789-44B1-A0EC-6F51428352E6}`
  - NetatmoSecurityPerson: `{7FAAE2B1-D5E8-4E51-9161-85F82EEE79DC}`
  - NetatmoSecurityDetector: `{1E90911D-AB28-5EA7-9134-CCEAF7F48C78}`
- Nachrichten:
  - `{2EEA0F59-D05C-4C50-B228-4B9AE8FC23D5}`: an NetatmoSecurityIO
  - `{5F947426-53FB-4DD9-A725-F95590CBD97C}`: an NetatmoSecurityConfig, NetatmoSecurityCamera, NetatmoSecurityPerson, NetatmoSecurityDetector

## 7. Versions-Historie

Die Versions-Historie ist im [Changelog](CHANGELOG.md) dokumentiert.
