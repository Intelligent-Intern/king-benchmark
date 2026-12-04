# Wie viele Anfragen schafft King auf einem Kern?

Das hängt schon auf demselben Rechner davon ab, ob der Handler 64 Bytes zurückgibt oder ob er eine Seite mit 50 Beiträgen aus der Datenbank erzeugt. Die Messungen vom 4. Dezember 2026 liefen über Loopback auf einem Intel Core i9-13900HX mit dem lokalen King-Feature-Build auf Basis von `5ccd7ae7`. In den folgenden Messungen teilten sich Listener und sämtliche PHP-Worker **eine logische CPU**. Die Lastgeneratoren liefen separat.

| Anfrage über HTTP/3 | Median korrekter Antworten/s | CPU-Budget der Datenbank |
|---|---:|---|
| 64 Bytes aus dem PHP-Handler, drei Langläufe | 65.114 | entfällt |
| Chirper, PDO/MySQL und JSON | 6.990 | separat |
| Chirper, PDO/PostgreSQL und JSON | 6.820 | separat |
| Chirper, PostgreSQL, IIBIN im King-Worker kodiert | 19.425 | separat |
| Chirper, PostgreSQL, IIBIN in der Datenbank kodiert | 20.490 | separat |
| Letzte Variante mit gemeinsamem CPU-Budget | 8.021 | dieselbe logische CPU wie King |

Für Chirper werden 200 Beiträge von zehn Autoren geladen. 80 % der Abrufe liefern eine Seite, 20 % einen Einzelbeitrag. Die Datenbankseiten sind warm. Der HTTP/3-Client prüft Status und die erwarteten Antwortbytes je URL. PostgreSQL berechnet das Ergebnis bei jedem Abruf. Ein Teil des Vorteils der nativen Varianten stammt aus der geänderten Abfrage, ein Teil aus der Kodierung und der kleineren Antwort. Der Vergleich der beiden nativen Pfade isoliert den Ort der Kodierung besser. Diese Zahlen messen weder einen durchlaufenen Laravel-Kernel noch die Geschwindigkeit der Darstellung in einem Browser.

Die [Transportmessung](server-performance.md) enthält 100 Runden mit Streuung, Latenzen, klassischen und hybriden Handshakes sowie Referenzservern. Beim [Laravel-Rust-Vergleich](chirper-benchmark.md) stehen Datenbank, Abfrage, Antwortprüfung und Unterschiede der Serverimplementierungen. Für PostgreSQL gibt es [Startbefehle und Datenaufbau](../tests/postgres/README.md), [Rohmessungen](../tests/server-bench/results/2026-12-04-postgres.json) und [Auswertung nach CPU-Budget](postgres-iibin.md).

## Was spart die direkte Übergabe der Worker-Antwort?

Der Vergleich ändert die Übergabe vom PHP-Worker zum Netzwerkprozess. Der Ausgangsstand serialisiert ein PHP-Array mit Status, Headern und Body. Der Kandidat übergibt die begrenzten Metadaten und den fertigen Body mit `sendmsg`. Der Netzwerkprozess prüft den Rahmen und erzeugt weiterhin seine eigene Body-Zeichenkette. Der Transport bleibt klassisches TLS 1.3 über QUIC mit denselben Größenlimits.

| Antwort | Ausgangsstand, Median Req/s | Kandidat, Median Req/s | Änderung je Messpaar, Median [Q1 bis Q3] | Schnellere Paare | p99 vorher → nachher |
|---|---:|---:|---|---:|---:|
| 64 Bytes | 57.958 | 59.812 | +2,6 % [+1,2 bis +5,4 %] | 9/12 | 0,88 → 0,85 ms |
| 16 KiB | 22.512 | 22.846 | +3,4 % [+0,5 bis +6,7 %] | 9/12 | 3,69 → 3,40 ms |
| Chirper aus PostgreSQL als IIBIN | 20.598 | 20.822 | −0,2 % [−3,7 bis +5,3 %] | 6/12 | 4,58 → 4,65 ms |

Jedes Paar vergleicht dieselbe Last auf beiden Builds. AB und BA wechseln sich ab, die Reihenfolge der drei Lastprofile rotiert. Vier Clients senden je acht parallele Streams. Pro Build und Runde werden je nach Profil 48.000, 16.000 oder 24.000 Antworten geprüft. Alle 2.112.000 gemessenen Antworten stimmten. Die Prozentwerte sind der Median der zwölf **paarweisen** Änderungen. Das p99 ist der Median des jeweils höchsten Client-p99 pro Lauf. Clientstart, Aushandlung und Aufwärmen fließen in die Laufzeit ein. Rohwerte pro Client, CPU-Zeiten und SHA-256 beider gemessenen Module stehen in den [Messdaten](../tests/server-bench/results/2026-12-04-worker-ab.json).

Die direkte Übergabe ist für statische Antwortkörper auf diesem Host interessant. Für den Datenbankabruf liegt die Änderung innerhalb der beobachteten Streuung. Bevor daraus eine allgemeine Leistungszusage wird, sind längere Läufe bei fester Ankunftsrate mit langsamen Lesern und einem zweiten Host sinnvoll.

### Vergleich wiederholen

Im [PostgreSQL-Testaufbau](../tests/postgres/README.md) die Schritte bis einschließlich `initdb` ausführen. Im frischen Ausgabeverzeichnis liegen dann der Lastclient und beide Chirper-Module. Zwei King-Builds mit gleicher PHP-ABI, gleichem Provider und denselben Compileroptionen verwenden. Ihre PHP-Worker erben die jeweils passende INI-Datei vom Listener.

```bash
python3 tests/postgres/worker_ab.py --baseline /pfad/ausgang/king.so \
  --candidate /pfad/kandidat/king.so --pg-bin "$(pg_config --bindir)" \
  --out "$bench_out" --php php8.4 --cpu 8 --database 14,16,17,18 --clients 2,4,6,12
```

Die [gemessene Quelltextänderung](../tests/postgres/worker-reply.patch) bezieht sich auf den lokalen Feature-Stand mit persistentem Listener und isolierten Workern. Auf einem passenden Ausgangsstand lässt sie sich vor dem Build mit `git apply --check` prüfen. Im Feature-Checkout kam nach der Messung ein explizites POSIX-Header-Include für `struct iovec` hinzu.

Der Lauf schreibt die Einzelmessungen in `$bench_out/results.json`. Ein unabhängiger Wiederholungslauf benötigt ein frisches Datenverzeichnis. Für den hier dokumentierten Vergleich wurden PHP 8.4.28, PostgreSQL 16.15, vier Worker und zwölf Messpaare je Lastprofil verwendet.
