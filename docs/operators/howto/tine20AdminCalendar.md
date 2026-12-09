# Tine Admin HowTo: Kalender

Versionen: Egon 2016.11 + Caroline 2017.11

Konfiguration und Problemlösungen im Kalender-Modul von Tine 2.0

## Problem: Termin ist verschwunden

1. Sammeln von Daten

In der Datenbank (und evtl in den Logs) schauen, wer (bzw. welcher Client) das war und wann es passiert ist.

Finden des Termins im Kalender:

    > SELECT * FROM tine20_cal_events where summary LIKE '%TERMINTHEMA%';

Teilnehmer des Termins:

    > SELECT * FROM tine20_cal_attendee where cal_event_id = 'EVENTID';

Adressbucheintrag des TN (wenn es ein Kontakt ist):

    > SELECT * FROM tine20_addressbook where id = 'ATTENDEE_USERID';

Änderungshistorie des Termins (CALENDARAPPID ist wichtig für den Index, damit die Suche schnell geht):

    > SELECT * FROM timemachine_modlog where application_id = 'CALENDARAPPID' and record_id = 'EVENTID';

## Frage: Was passiert mit Terminen eines gelöschten Benutzers?

Es gibt in der aktuellen Version 2017.11 folgende Einstellmöglichkeiten für den "Account Löschen"-Event:

/**
* possible values:
*
* _deletePersonalContainers => delete personal containers
* _keepAsContact => keep "account" as contact in the addressbook
* _keepOrganizerEvents => keep accounts organizer events as external events in the calendar
* _keepAsContact => keep accounts calender event attendee as external attendee
*/

Gesetzt wird das dann so (config.inc.php):

'accountDeletionEventConfiguration' => array(
  '_deletePersonalContainers' => true,
  '_keepAsContact' => true,
  // ...
),

Wenn die Einstellung nicht gesetzt ist, werden die Daten des Nutzers nicht gelöscht. Der Kontakt wird allerdings aus dem Adressbuch entfernt und ist damit auch nicht mehr als Teilnehmer oder Organizer sichtbar. Die Termine bleiben aber erhalten.


## Frage: Wie exportiere ich alle Termine (auch private)?

Zum Beispiel für die Migration in eine andere Software. Jeder Export (Web-Oberfläche: "Termine exportieren", CLI:
`Calendar.exportVCalendar`) läuft mit den Berechtigungen des Benutzers, der exportiert - auch für Administratoren.

Ein Termin ist im Export enthalten, wenn der Benutzer auf dem Kalender die Berechtigung "Export" (oder "Admin") hat.
Ein als "Privat" markierter Termin zusätzlich nur, wenn der Benutzer

* Organisator oder Teilnehmer des Termins ist, oder
* auf dem Kalender die Berechtigung "Privat" hat.

Sonst fehlt der private Termin ohne Hinweis im Export. Die Berechtigung "Admin" auf einem Kalender schließt "Privat"
nicht ein, und auch der Besitzer eines persönlichen Kalenders hat "Privat" nicht automatisch. Seine eigenen privaten
Termine exportiert er trotzdem, weil er dort Organisator oder Teilnehmer ist.

Alle Termine exportieren:

1. Jeder Benutzer exportiert seine Kalender selbst
2. ein eigener Migrations-Benutzer bekommt auf allen Kalendern die Berechtigungen "Lesen", "Export" und "Privat":
   durch die Besitzer (Rechtsklick auf den Kalender, "Kalender Berechtigungen verwalten") oder durch einen
   Administrator unter Admin / Container. `Calendar.setContainerGrants` auf der CLI ändert nur Kalender, die der
   ausführende Benutzer lesen kann (siehe [All Applications CLI](../cli/allAppsCLI.md#setcontainergrants)).

### Export via UI 

- Kalender auswählen
- "Termine exportieren"
- "Exportieren als..."
- Auswahl "VCalendar Report"
- Auswählen der zu exportierenden Kalender (Multi-Selektion möglich)
- Auswähl des Zielortes (Dateimanager oder Download)

### Export via CLI

Danach exportiert der Migrations-Benutzer alle Kalender als ICS-Dateien, eine pro Kalender (siehe
[Calendar CLI](../cli/calendarCLI.md#exportvcalendar)):

    php tine20.php --username migration --method Calendar.exportVCalendar -- type=personal path=/export
    php tine20.php --username migration --method Calendar.exportVCalendar -- type=shared path=/export

### Abschlussarbeiten

Der Migrations-Benutzer kann damit alle privaten Termine lesen - entfernen Sie ihn bzw. seine Berechtigungen nach
der Migration wieder.

Prüfen Sie danach stichprobenartig, ob die Anzahl der Termine stimmt. Im ICS bleibt die Markierung erhalten
(`CLASS:PRIVATE`, zusätzlich `X-CALENDARSERVER-ACCESS:CONFIDENTIAL`).

## Problem: Link fehlt in Termin-Erinnerungs-Mail

Um den richtigen Link in die Erinnerungs-E-Mail zu bekommen, muss folgender Eintrag in die Konfiguration geschrieben werden:

    'tine20URL' => 'https://my.tine.domain'

Einen Hinweis auf das Fehlen der Konfiguration gibt auch diese Meldung aus dem Log (z.b. des cronusers):

    WARN (4): Tinebase_Core::getUrl::2052 neither SERVER_NAME nor HTTP_HOST are set and tine20URL config is not set too!

