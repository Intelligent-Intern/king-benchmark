# WebSocket-Fan-out mit 1 % langsamen Lesern

Stand 4. Dezember 2026. Gemessen wurden der native King-WebSocket-Server mit 20.000 Verbindungen und der bestehende Bucket-Watch-Adapter mit echtem PostgreSQL. Die beiden Einstiegspunkte haben unterschiedliche Ressourcenmodelle. Ein Laravel-Controller war an diesen Messungen nicht beteiligt.

## Zustelltest

Ein PHP-8.4.19-Prozess auf CPU 8 hält alle Verbindungen. Ein unabhängiger Node-22.14.0-Client auf den CPUs 2, 4, 6 und 12 dekodiert IIBIN, prüft Sequenz und alle 8.192 Nutzbytes jeder Nachricht. Nachdem alle verbunden sind, sendet King einen Startmarker. Im langsamen Profil stoppen 200 gleichmäßig verteilte Clients ihre Socket-Lesevorgänge nach dem Marker und noch einmal nach der Hälfte der Updates. Die übrigen 19.800 lesen durchgehend. Daten, die das Betriebssystem bereits angenommen hat, können im Puffer bleiben. Jeder Client bestätigt seinen letzten Cursor. Ein fehlender oder fehlerhafter Empfang lässt den Lauf scheitern.

Die Zustelllatenz beginnt beim **geplanten** Sendezeitpunkt und endet beim Aufruf des JS-Empfangshandlers. Sie enthält die Verzögerung durch vorangegangene Broadcasts sowie die Last im Client. Beide Prozesse verwenden die monotone Uhr desselben Linux-Hosts. Zusätzlich enthalten die Rohdaten die Latenz ab **tatsächlichem** Sendebeginn und die Dauer jedes Broadcast-Aufrufs. Das p99 wird je Lauf über alle Empfänger der Gruppe und alle Updates nach dem Nearest-Rank-Verfahren bestimmt. Jeder Vergleich hat die Reihenfolge 0 %, 1 %, 1 %, 0 %. Zahlenbereiche geben die beiden einzelnen Läufe wieder. Daraus folgt kein Konfidenzintervall.

Das Hauptprofil verschickt 24 Updates im Abstand von 400 ms mit zwei Lesepausen von je 6,5 s. Zwei Varianten vergleichen Socket-Puffer mit dem Linux-Standard und mit auf 32 KiB begrenzten TCP-Autotuning-Maxima. Ein Vorlauf mit 16 Updates im Abstand von 100 ms und zwei Pausen von 1,2 s erfasst den Fall, dass der Server bereits beim schnellen Referenzpublikum hinter den Zeitplan gerät. Alle Läufe verwenden eigene Netzwerk-Namespaces mit Loopback. Der Host behält seine eigenen TCP-Einstellungen.

| Profil | p99 schnelle Clients, alle lesen | p99 schnelle Clients, 1 % lesen langsam | p99 der langsamen Clients | Höchster Server-RSS |
|---|---:|---:|---:|---:|
| 400 ms, Linux-Standard | 211–217 ms | 205–206 ms | 6915–6930 ms | 130,4 MiB |
| 400 ms, TCP-Maxima 32 KiB | 221–232 ms | 467–486 ms | 7317–7358 ms | 130,5 MiB |
| 100 ms, TCP-Maxima 32 KiB | 1033–1273 ms | 1113–1223 ms | 1962–2033 ms | 130,5 MiB |

Alle 5.120.000 Zustellungen bestanden die Inhalts- und Reihenfolgeprüfung. Unter begrenzten Puffern und 400-ms-Takt stieg das p99 der schnellen Clients in beiden Mischläufen auf etwa das Doppelte. Bei den Linux-Standardpuffern war dieser Anstieg im untersuchten Zeitfenster nicht zu sehen. Im 100-ms-Vorlauf brauchten einzelne Broadcast-Aufrufe schon im Referenzlauf länger als ein Takt.

Die RSS-Angabe ist der vom Kernel gespeicherte Höchststand des Serverprozesses bis zur letzten Bestätigung. Sie erfasst weder TCP-Puffer im Kernel noch den Lastgenerator. Die Ergebnisse gelten für einen lokalen unverschlüsselten HTTP/1.1-WebSocket, diese Nachrichtengröße und diese Leseprofile. Eine lange Folge langsamer Clients, WAN, TLS und Browser-Rendering haben andere Kosten.

## Journal, Berechtigungen und Wiederaufnahme

Der produktionsnahe Integrationstest startet eine wegwerfbare PostgreSQL-16-Instanz mit 100 Verbindungsplätzen und verwendet die vorhandenen King-Endpunkte für Upload und Watch. Vier Berechtigungsbereiche entstehen aus zwei Mandanten und zwei Buckets. Jeder Zuschauer speichert seinen eigenen Cursor nach der ersten Live-Nachricht. Während alle getrennt sind, schreibt der Test drei weitere Ereignisse **je Bereich** über den Upload-Endpunkt. Danach verbindet sich jeder Zuschauer mit seinem Cursor neu. Geprüft werden Cursor-Reihenfolge, Bucket und die exakte Ereignis-ID je erwarteter Zustellung sowie ein anschließendes neues Live-Ereignis. Die vorhandenen Tests prüfen zusätzlich das Ablehnen eines unberechtigten Abos und das Ausbleiben von Ereignissen aus fremden Bereichen.

| Gleichzeitige Abos | Gemessene Watch-Sitzungen in PostgreSQL | Nach Trennung | Verifizierte Replay-Zustellungen | Verifizierte Live-Zustellungen |
|---:|---:|---:|---:|---:|
| 8 | 8 | 0 | 24 | 16 |
| 96 | 96 | 0 | 288 | 192 |

Die Zählung verwendet `pg_stat_activity` mit einem eigenen `application_name` für die Watch-Prozesse. Der native Fan-out-Test greift auf keine Datenbank zu. Beim heutigen Bucket-Watch-Adapter führt jedes Abo seinen eigenen offenen Watch-Aufruf mit einer eigenen PostgreSQL-Verbindung aus. 20.000 gleichzeitige Journal-Abos überschreiten das Limit dieser Datenbank schon vor dem Replay. Die 20.000 Socket-Verbindungen im Zustelltest sind folglich kein Nachweis für 20.000 berechtigte Journal-Replays.

## Wiederholen

Auf dem verwendeten Linux-Host sind unprivilegierte Netzwerk-Namespaces, `ip`, `sysctl`, `taskset`, PHP 8.4, Node 22 und ausreichend freie Dateideskriptoren vorhanden. Pfade und CPU-IDs an den Testrechner anpassen. Aus dem privaten Benchmark-Repository ausführen.

```bash
export KING_MODULE=/pfad/zur/festen/kopie/king.so
export KING_LSQUIC_LIBRARY=/pfad/zur/liblsquic.so
export IIBIN_MODULE=/pfad/zu/iibin-js/dist/index.js
npm install --prefix out/slow-readers-tools --no-audit --no-fund --ignore-scripts --save-exact ws@8.23.1
export WS_MODULE="$PWD/out/slow-readers-tools/node_modules/ws"
export KING_CPU=8 CLIENT_CPUS=2,4,6,12
tests/websocket/run-slow-readers.sh bounded 16 100 1200
tests/websocket/run-slow-readers.sh bounded 24 400 6500
tests/websocket/run-slow-readers.sh default 24 400 6500
```

Der Journal-Test benötigt zusätzlich Docker, PostgreSQL-CLI, PHP mit ext-pgsql und den Python-Peer mit aioquic und websockets. Im King-Feature-Checkout ausführen:

```bash
export KING_TEST_AIOQUIC_PYTHON=/pfad/zum/test-venv/bin/python
KING_TEST_WATCHERS=8 bash tests/realtime/test-bucket-watch.sh
KING_TEST_WATCHERS=96 bash tests/realtime/test-bucket-watch.sh
```

[Einzelmessungen und Prüfsummen](../tests/server-bench/results/2026-12-04-ws-slow-readers.json)
