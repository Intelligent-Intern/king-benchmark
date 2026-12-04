# Gleichzeitige IIBIN-WebSocket-Verbindungen

Ein nativer `King\WebSocket\Server` läuft auf Loopback in einem PHP-Prozess. Der Client verwendet Node 22 mit der WebSocket-API und dem für Browser geeigneten Paket `@intelligentintern/iibin@2.0.0-alpha.2`. Beide Seiten verwenden dasselbe Schema. Jeder Client meldet sich mit einer binären Nachricht an. Sobald alle Peers offen sind, sendet King 20 nummerierte Nachrichten an alle. Jeder Client dekodiert jede Nachricht, prüft die lückenlose Reihenfolge und bestätigt am Schluss seinen Stand. Ein erfolgreicher Lauf verlangt alle Bestätigungen und einen regulären Server-Exit.

```bash
export PHP=php8.4
export KING_MODULE=/pfad/zur/festen/kopie/king.so
export KING_LSQUIC_LIBRARY=/pfad/zur/liblsquic.so
export IIBIN_MODULE=/pfad/zum/iibin-js/dist/index.js
KING_CPU=8 taskset -c 2,4,6,12 node tests/websocket/fanout.mjs 1000 20
KING_CPU=8 taskset -c 2,4,6,12 node tests/websocket/fanout.mjs 5000 20
```

Eine separate Kopie des Moduls verwenden, wenn gleichzeitig am King-Build gearbeitet wird. CPU-IDs und das Betriebssystemlimit für offene Dateien müssen zur Maschine passen. Der Test verwendet lokale unverschlüsselte WebSockets über HTTP/1.1. Es gibt keine Datenbank, keinen HTTP/3-Fallback und keine Browserdarstellung. Jede Nachricht enthält eine kleine Sequenznummer. Das ist ein Test gleichzeitiger offener Verbindungen und einer kurzen Sendespitze. Langsam lesende Clients, TLS, Dauerlast, Reconnects, größere Inhalte und mehrere Server erfordern separate Kapazitätsmessungen.

Der PostgreSQL-basierte Bucket-Watch-Adapter hat ein anderes Ressourcenmodell. Sein Aufruf von `watch()` bleibt je Abonnement in der Schleife, die Journal und Socket bedient. Eine Installation mit acht Watch-Workern und genug freien PostgreSQL-Verbindungen kann damit acht Abonnements bedienen. Der Test oben verwendet die Verbindungsregistrierung des nativen Servers und verteilt eine bereits kodierte Nachricht an alle Peers.

## Awaitables und langsame Empfänger

Im untersuchten Feature-Stand ruft der native HTTP/2-Client seinen I/O-Treiber über `Awaitable.native_poll` auf. Die WebSocket-Methoden `sendBinaryAsync()` und `receiveAsync()` erzeugen hingegen einen verzögerten Methodenaufruf. Beim Ausführen übernimmt die synchrone Methode. `broadcastBinary()` iteriert direkt über die registrierten Verbindungen. Der hier gemessene Ablauf nutzt diesen Broadcast. Ein Client, der nicht liest, kann den Sender ausbremsen. Für eine große öffentliche Echtzeit-Demo sind schreibbereite Sockets, ein begrenzter Sendepuffer pro Verbindung und ein definierter Umgang mit Rückstand wichtiger als die Zahl der geöffneten Sockets allein.

## Gemessen am 4. Dezember 2026

Intel Core i9-13900HX, Server auf logischer CPU 8, PHP 8.4.19, Node 22.14.0 auf CPUs 2, 4, 6 und 12. Jede Tabellenzeile ist ein Lauf. Der Speicherwert ist der RSS-Schnappschuss vor dem Broadcast. „Bestätigt nach“ beginnt beim ersten Broadcast und endet nach der letzten geprüften Bestätigung. Er umfasst 20 Updates pro Client. Der gesamte Test schließt den Aufbau und den regulären Server-Shutdown ein.

| Gleichzeitige Clients | Geprüfte Zustellungen | Bestätigt nach | RSS vor Versand | Gesamter Test |
|---:|---:|---:|---:|---:|
| 1.000 | 20.000 | 75 ms | 29,8 MiB | 0,58 s |
| 5.000 | 100.000 | 352 ms | 74,4 MiB | 2,22 s |
| 10.000 | 200.000 | 836 ms | 130,4 MiB | 4,57 s |
| 20.000 | 400.000 | 1.996 ms | 242,1 MiB | 15,11 s |

Diese Läufe verwenden einen Schreibvorgang für den Header und die Nutzdaten kurzer Server-Frames. Beim Ausgangsstand mit zwei Schreibvorgängen brauchte der 5.000er-Lauf 459 ms bis zur letzten Bestätigung und 156,08 s insgesamt. Der Hauptunterschied lag beim anschließenden sequenziellen Schließen. Der Vergleich verwendet unveränderte Modulkopien pro Lauf. Ein vorausgegangener Lauf stürzte beim Shutdown zeitgleich mit dem Austausch seiner geladenen Moduldatei ab. Ein weiterer erreichte das frühere Zeitlimit von 120 Sekunden beim Shutdown. Beide sind aus der Tabelle ausgeschlossen.

Ab 10.000 Clients wurde `KING_PHP_MEMORY_LIMIT=512M` verwendet. Bei 128 MiB scheiterte der dokumentierte 10.000er-Test beim Aufbauen der vollständigen Metadatenliste durch `getConnections()`. Der 20.000er-Lauf hatte beim Schnappschuss 20.007 offene Deskriptoren. Der Test bestimmt eine nachgewiesene gleichzeitige Clientzahl für dieses Profil. Ein Lastlimit für den produktiven Bucket-Watch-Adapter oder eine maximale Zuschauerzahl lässt sich daraus nicht ableiten.

In einem gesonderten Smoke-Test importierte ein isolierter Headless-Chrome 148 das JavaScript-Modul, sendete die binäre Anmeldung und bestätigte alle 20 von King gesendeten IIBIN-Nachrichten. Die Lastmessung oben verwendete Node als Client. [Einzelmessungen und Modulprüfsummen](../server-bench/results/2026-12-04-ws.json).

[20.000 WebSockets mit langsamen Lesern und Bucket-Watch-Replay](../../docs/websocket-slow-readers.md)
