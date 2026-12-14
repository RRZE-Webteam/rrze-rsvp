# RRZE RSVP von 2.11.8 auf 3.0.0 aktualisieren

Die Freigabe erfolgt zuerst für ein isoliertes Testsystem, danach für einen Pilotbetrieb. Bei gemeinsamem Plugin-Verzeichnis betrifft ein Dateiaustausch **alle Sites** mit aktivem RSVP. Eine einzelne Site lässt sich dann nur mit einem getrennten Deployment vorab testen.

## Vor dem Wechsel

1. Für jede aktive Site WordPress ab 6.7, PHP 8.2 bis 8.5, Zeitzone, aktive Funktionen und abweichende Rollenrechte erfassen. Das Kursmodul braucht InnoDB für die jeweilige Posts- und Postmeta-Tabelle und Lesezugriff auf deren Engine. Die Raumbuchung braucht MySQL-Verbindungssperren. Bei Datenbank-Proxys die Zuordnung zur gleichen Verbindung prüfen.
2. Datenbank, Plugin-Dateien und Konfiguration zusammen sichern. Eine Wiederherstellung in einer abgeschotteten Kopie erproben. `AUTH_KEY` und `AUTH_SALT` unverändert lassen, da Gastdaten und bestehende Aktionslinks davon abhängen. Keine Personendaten oder vollständigen Aktionslinks ins Prüfprotokoll übernehmen.
3. Die Integrations- und Wechseltests unten in einem Wegwerfnetz mit blockiertem Mailversand ausführen. Für den folgenden Test mit realen Anmeldediensten eigene Testkonten und ein kontrolliertes Testpostfach verwenden.
4. Vor dem Austausch Schreibzugriffe sperren, laufende Aufträge beenden und Cron auf allen beteiligten Knoten pausieren. Die Pakete vollständig austauschen, alte Worker und OPcache erneuern und Seiten-Caches leeren. Das Plugin bleibt aktiviert. Gemischte Versionsstände können dieselbe Buchung unterschiedlich behandeln.

## Pakete erstellen

Im vollständigen Git-Checkout mit installierten Build-Abhängigkeiten arbeiten. Der Build übernimmt die im Arbeitsverzeichnis vorhandenen Inhalte der von Git erfassten Laufzeitdateien. Neue Laufzeitdateien vorher in Git aufnehmen. Änderungen und Build-Ausgaben vor der Freigabe prüfen.

```sh
set -e
composer test
npm run build
npm test
git diff --check
out=$(mktemp -d)
bash tools/build-release.sh "$out/release"
bash tools/build-rollback.sh "$out/rollback"
(cd "$out" && shasum -a 256 release/*.zip rollback/*.zip > SHA256SUMS && shasum -a 256 -c SHA256SUMS)
```

Jedes ZIP enthält den Plugin-Ordner `rrze-rsvp/`. Das Rückfallpaket basiert auf `origin/main` bei `d18599e` und enthält ausschließlich die fünf Ausschlüsse von Kursbuchungen in `includes/Schedule.php` aus `95e2466` als Änderung. Die Versionsanzeige bleibt 2.11.8. Paketname und Prüfsumme unterscheiden es vom Original.

## Wechselprobe im Wegwerfnetz

Die Probe erzeugt und verändert synthetische Buchungen und ruft die echte Bereinigung auf. Ausschließlich ein separates lokales Multisite-Netz mit eigener Datenbank, leerer Testsite und abgefangenem Mailversand verwenden. Im Testsystem `WP_ENVIRONMENT_TYPE` auf `local` setzen, `RRZE_RSVP_ROLLOUT_TEST` und `DISABLE_WP_CRON` auf `true`. Keine dieser Testeinstellungen in die Produktion übernehmen.

Das unveränderte 2.11.8 auf der Testsite aktivieren. Im Checkout die Variablen `WP`, `SITE` und `ADMIN` auf den Pfad der Testinstallation, die Test-URL und die ID des Testadministrators setzen. Jeden Befehl erst mit der im Kommentar genannten Version ausführen. Zwischen den Phasen nur die Plugin-Dateien wechseln. Datenbank und Schlüssel bleiben unverändert.

```sh
# 2.11.8 aus main
wp --path="$WP" --url="$SITE" --user="$ADMIN" eval-file --use-include tests/release-upgrade.php legacy
# 3.0.0
wp --path="$WP" --url="$SITE" --user="$ADMIN" eval-file --use-include tests/release-upgrade.php roles
wp --path="$WP" --url="$SITE" --user="$ADMIN" eval-file --use-include tests/release-upgrade.php upgrade
# 2.11.8 aus dem Rückfallpaket
wp --path="$WP" --url="$SITE" --user="$ADMIN" eval-file --use-include tests/release-upgrade.php rollback
# Wieder 3.0.0
wp --path="$WP" --url="$SITE" --user="$ADMIN" eval-file --use-include tests/release-upgrade.php restore
```

Die Probe prüft vorhandene Gastdaten, Buchungsformular, Verfügbarkeit, QR-Ziel und Stornolink. Eine abgelaufene Raumbuchung muss nach der Bereinigung verschwinden. Die bestätigte und die stornierte Kursbuchung müssen erhalten und nach dem Rückwechsel wieder lesbar sein. Bei einem Fehler eine neue leere Testsite verwenden. Bei Netzwerkaktivierung zusätzlich unter 3.0.0 eine neue Site anlegen und dort `roles` ausführen.

Die folgenden Tests nutzen eine weitere leere Testsite. Sie laden die Klassen selbst. Für jede Produktionsversion die CLI mit dem passenden PHP starten und mit `wp --info` überprüfen.

```sh
set -e
for test in occupancy-integration seat-generator-integration booking-export-integration \
    department-integration room-access-integration block-integration room-reservations-race \
    course-core-integration course-integration course-notifications-integration course-notifications-race
do
    wp --path="$WP" --url="$TEST_SITE" --skip-plugins --skip-themes eval-file --use-include "tests/$test.php"
done
```

Für den Paralleltest des letzten Kursplatzes die Modi `setup`, zweimal gleichzeitig `worker` und anschließend `cleanup` aus [course-core-integration.php](../tests/course-core-integration.php) nutzen. Genau eine Buchungs-ID und einmal `course_full` müssen zurückkommen.

## Pilot und Freigabe

- Pro Site die vorgesehenen Rollen für Räume, Plätze, Buchungen und Kurse prüfen. Bei früheren DEV-Installationen mit `rrze_rsvp_courses_version = 1` werden geänderte Rechte beibehalten. Fehlende und absichtlich entzogene Rechte dort einzeln abgleichen.
- Shortcodes und Block mit einem alten Zeitfenster und einer flexiblen Reservierung prüfen. Belegung, Rücksprung zum Buchungstag bei Platzkonflikten und parallele Buchungen kontrollieren. Für Raum und Kurs gelten unabhängige Belegungen.
- SSO und LDAP inklusive Rückkehr zur Buchung, erlaubte und abgewiesene E-Mail-Domains sowie die Zustellung von Bestätigung und Storno im Testpostfach prüfen. An die Kalenderadresse darf je relevantem Statuswechsel genau eine ICS-Kopie gehen. Check-in, Check-out und unverändertes Speichern lösen keine Kopie aus.
- Cron wieder starten und mindestens einen **regulären Tageslauf** auf dem Pilot beobachten. Fünf-Minuten-Ereignis `rrze_rsvp_every5minutes_event` und Tagesereignis `rrze_rsvp_daily_event` je Site kontrollieren. Die Optionen `rrze_rsvp_course_expiry_error` und `rrze_rsvp_course_retention_error` sollen nach erfolgreichem Lauf fehlen. Fehlerprotokoll, Antwortzeiten und Buchungszahlen mit dem Ausgangszustand vergleichen.
- Erst bei bestandenen Prüfungen weitere Installationen schrittweise freigeben. Bei Datenverlust, unlesbaren Buchungen, falschen Berechtigungen, Doppelbuchungen oder Fehlern bei Versand und Bereinigung die Ausweitung stoppen.

## Rückwechsel bei Störungen

1. Zugriffe und Cron erneut anhalten und den Zustand seit dem Wechsel separat sichern. Neue Buchungen vor dem Einspielen eines älteren Backups abgleichen.
2. **Bei Kursbuchungen niemals das unveränderte 2.11.8 mit laufendem Cron verwenden.** Die alte Raumbereinigung kann Kursbuchungen vor Ablauf ihrer Aufbewahrungsfrist löschen. Das geprüfte Rückfallpaket schützt vor diesen fünf Cron-Aufgaben. Es ist ausschließlich für Wartung gedacht. 2.11.8 kennt weder die neuen Zugriffsregeln noch die Kursverwaltung und flexiblen Zeitfenster.
3. Bei gesperrtem Zugriff die korrigierte Version oder die abgestimmte Sicherung einspielen. Gastdaten, Rollen, Links, Buchungszahlen und Fristen prüfen. Erst danach Schreibbetrieb und Cron freigeben.
