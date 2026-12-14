# RRZE RSVP

Platzbuchungssystem der FAU.
Das Plugin ermöglicht das Reservieren, Einbuchen und Ausbuchen von Plätzen in Räumen oder anderen Orten.

## Download

GitHub-Repo: https://github.com/RRZE-Webteam/rrze-rsvp

## Autor

RRZE-Webteam , http://www.rrze.fau.de

## Copyright

GNU General Public License (GPL) Version 3

## Zweck

Mit Hilfe des (Sitz-)Platzbuchungs- und Reservierungsssystems (RSVP, „Réservez S’il Vous Plaît“) ist es Raumverantwortlichen möglich,
auf ihren jeweiligen Webauftritten eine Buchungsmöglichkeit für Plätze in Seminarräumen, Hörsälen und anderen Räumen anzubieten.
Personen, die einen Platz buchen wollen, können sich vor Ort zu einem Platz ein- und abbuchen.
Zusätzlich soll auch optional eine Reservierungsmöglichkeit angeboten werden.

SEIT 30.07.2022 IST DIE KONTAKTVERFOLGUNG DEAKTIVIERT (CORONA_MODE == false):
In Bezug auf die notwendigen Maßnahmen zur Eindämmung der Corona-Pandemie eignet sich das System auch für eine Kontaktverfolgung.

Das System eignet sich auch für die Verwaltung von Sprechstundenterminen.

## Dokumentation

Der [Rollout-Leitfaden für 3.0.0](docs/rollout.md) beschreibt die Prüfung des Updates von 2.11.8, den Pilotbetrieb und den Rückwechsel mit bestehenden Kursbuchungen.

Eine vollständige Dokumentation mit vielen Anwendungsbeispielen findet sich auf der Seite:
https://www.wordpress.rrze.fau.de/plugins/fau-und-rrze-plugins/rsvp/

## Verwendung der SSO-Option (Raum Einstellungen)

Das Plugin unterstützt die Anmeldung für zentral-vergebene Kennungen von Studierenden und Beschäftigten der Universität Erlangen-Nürnberg. Mit dieser Option ist es möglich, den Zugriff auf die Reservierungsseite nur für Personen zu autorisieren, die eine IdM-Kennung haben.

Damit die SSO-Option funktioniert, muss zuerst das RRZE-SSO-Plugin installiert und aktiviert werden.
Vgl. https://github.com/RRZE-Webteam/rrze-sso

Folgen Sie dann den Anweisungen unter folgendem Link:
https://github.com/RRZE-Webteam/rrze-sso/blob/master/README.md

Nachdem Sie den korrekten Betrieb des RRZE-SSO-Plugins überprüft haben, können Sie die SSO-Option des RSVP-Plugins verwenden.

## Verwendung der LDAP-Option (Raum Einstellungen)

Das Plugin unterstützt auch die Anmeldung über LDAP. Mit dieser Option ist es möglich, den Zugriff auf die Reservierungsseite nur für Personen zu autorisieren, die einen Zugang zu Ihrem Active Directory haben.

## Buchungsberechtigungen für Räume

Unter **Einstellungen → RRZE RSVP → Allgemeine Einstellungen** können Administratoren
die Verwaltung der Buchungsberechtigungen aktivieren. Im neuen Reiter lassen sich
erlaubte E-Mail-Adressen pro Raum hinterlegen. Eingeschränkte Räume setzen SSO oder
LDAP voraus; Räume ohne Liste bleiben nach ihren bisherigen Regeln buchbar.
Optional kann jeder Adresse eine Abteilung aus dem Website-Katalog zugewiesen
werden. Neue öffentliche Raumbuchungen behalten die Abteilung zum Buchungszeitpunkt
als verschlüsselten historischen Stand für spätere Auswertungen.

Einrichtung, Verschlüsselung und Schlüsselwechsel beschreibt
[Buchungsberechtigungen](docs/room-access.md).

## CSV-Export von Raumbuchungen

Unter **RSVP → Export** lassen sich vorhandene Raumbuchungen nach Raum, Zeitraum
und Status als CSV herunterladen. Namen und E-Mail-Adressen sind optional;
Abteilungen werden bei aktivierter Berechtigungsverwaltung bedingt ergänzt und
geben den gespeicherten Stand bei der Buchung wieder. Die automatische Löschung
nach vier Wochen bleibt unverändert. Filter, Rechte und Dateiformat beschreibt
der [Buchungsexport](docs/booking-export.md).

## Kontaktverfolgung

SEIT 30.07.2022 IST DIE KONTAKTVERFOLGUNG DEAKTIVIERT (CORONA_MODE == false und das Plugin rrze-rsvp-network ist deaktiviert):

Das Plugin bietet auch die Möglichkeit, alle Personen zu ermitteln, die sich mit einer gesuchten Person zeitgleich in denselben Räumen befanden.
Das Suchformular hierfür wird über "Werkzeuge" -> "RSVP Kontaktverfolgung" aufgerufen.
Falls der Zugriff nur für SuperAdmins möglich sein soll, muss das Plugin rrze-rsvp-network ( https://github.com/RRZE-Webteam/rrze-rsvp-network ) installiert und aktiviert werden.
Damit kann das Suchformular nur im Dashboard der Netzwerkverwaltung über "RSVP Kontaktverfolgung" aufgerufen werden und Administratoren erhalten einen Hinweis anstelle des Formulars.
Alle persönlichen Daten der Kontaktverfolgung werden verschlüsselt gespeichert und automatisch nach 4 Wochen gelöscht. Nur im Fall eines Suchtreffers werden sie entschlüsselt und in einem CSV bereitgestellt.

## Mail development

Room and course notifications share a Maizzle-generated layout. See
[mail/README.md](mail/README.md) for build commands, preview generation and mail checks.
