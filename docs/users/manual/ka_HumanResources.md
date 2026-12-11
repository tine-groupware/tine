# HumanResources { data-ctx="/HumanResources" }
<!--Personalkonten-->
<!--Mitarbeitende-->
<!--Arbeitszeit-->

Die Anwendung HumanResources verwaltet die Daten der Mitarbeitenden für die Personalabteilung: Verträge, Urlaub, Krankheit und andere Abwesenheiten, Personalkonten und – mit der Arbeitszeiterfassung – tägliche und monatliche Arbeitszeitberichte bis zur Abrechnung. Sie ist kein vollständiges Personalmanagementsystem, deckt im Rahmen der Groupware aber Personalverwaltung und Zeitwirtschaft weitgehend ab.

Da die Anwendung vertrauliche Daten enthält, legen Sie die Rechte sorgfältig fest: über die Anwendungsrechte in der [Administration](oa_Admin.md/#rollen) und über die [Zugriffsrechte der Abteilungen](#abteilungen).

## Module und Favoriten { data-ctx="/HumanResources/MainScreen/ModulPicker" }

Starten Sie die Anwendung über das Anwendungsmenü, indem Sie dort HumanResources anklicken. Links unter Module finden Sie:

<!-- SCREENSHOT -->
![Abbildung: Module unter HumanResources]({{ img_url_desktop }}HumanResources/1_humanresources_module_light.png#only-light){.desktop-img}
![Abbildung: Module unter HumanResources]({{ img_url_desktop }}HumanResources/1_humanresources_module_dark.png#only-dark){.desktop-img}
![Abbildung: Module unter HumanResources]({{ img_url_tablet }}HumanResources/1_humanresources_module_light.png#only-light){.tablet-img}
![Abbildung: Module unter HumanResources]({{ img_url_tablet }}HumanResources/1_humanresources_module_dark.png#only-dark){.tablet-img}
![Abbildung: Module unter HumanResources]({{ img_url_mobile }}HumanResources/1_humanresources_module_light.png#only-light){.mobile-img}
![Abbildung: Module unter HumanResources]({{ img_url_mobile }}HumanResources/1_humanresources_module_dark.png#only-dark){.mobile-img}

- [Abteilungen](#abteilungen) – Abteilungen mit ihren Zugriffsrechten
- [Mitarbeitende](#mitarbeitende) – die Mitarbeitenden mit Verträgen, Urlaub und Krankheit
- [Personalkonten](#personalkonten) – ein Konto je Mitarbeitende und Jahr
- [Tägliche Arbeitszeitberichte](#tagliche-arbeitszeitberichte) und [Monatliche Arbeitszeitberichte](#monatliche-arbeitszeitberichte)
- [Abwesenheiten](#abwesenheiten) – alle Abwesenheiten als Liste
- [Abwesenheitsplanung](#abwesenheitsplanung) – Abwesenheiten als Matrix
- [Qualifikationen](#qualifikationen) – Katalog der Qualifikationen und Nachweise der Personen

Welche Module Sie sehen, hängt von Ihren Rechten und den aktivierten Funktionen ab (siehe [Administration – HumanResources](oa_Admin.md/#humanresources)). Die Abwesenheitsplanung gibt es nur mit der Funktion Arbeitszeiterfassung. Die Qualifikationen gibt es nur mit der gleichnamigen Funktion. Ist die Funktion Umsatzanalyse aktiviert, kommt das Modul [Umsatzanalyse](#umsatzanalyse) hinzu.

<a id="ctx:HumanResources.MainScreen.Employee.FavoritesPicker"></a>
Die Favoriten wechseln je nach Modul. Unter Mitarbeitende zeigt Alle Angestellten alle Mitarbeitenden, auch die bereits ausgeschiedenen, Zur Zeit angestellt nur die mit einem aktuell laufenden Vertrag. Weitere Favoriten gibt es z. B. für Personalkonten (Alle Konten), Abteilungen (Alle Abteilungen), Abwesenheiten (Alle Abwesenheiten, Alle Abwesenheiten dieses Jahr, Alle Abwesenheiten nächstes Jahr) und für offene Anträge auf Arbeitszeitkorrektur in den Arbeitszeitberichten.

## Stammdaten

Die Grunddaten der Anwendung – Lohnarten, Abwesenheitsgründe, Arbeitszeitschemata und Erfassungsgeräte – pflegen Sie in der Anwendung [Stammdaten](ma_Coredata.md) unter Applikationsdaten → HumanResources. Lohnarten, Abwesenheitsgründe und Erfassungsgeräte gibt es dort nur mit der Funktion Arbeitszeiterfassung. Feiertagskalender und Auswertungsdimensionen finden Sie dort unter Allgemeine Daten. So können Sie diese Daten pflegen lassen, ohne der Person Zugriff auf die Daten der Mitarbeitenden zu geben.

### Lohnarten

Lohnarten steuern in der Lohn- und Gehaltsabrechnung, wie abzurechnende Vorgänge behandelt werden. Einige gängige und für die Berechnung notwendige Lohnarten (z. B. Gehalt, Urlaub, Krankheit) werden bei der Installation angelegt. Abkürzung und Name können Sie an Ihr Lohnbuchhaltungssystem anpassen und weitere Lohnarten anlegen.

<!-- SCREENSHOT -->
![Abbildung: Lohnarten]({{ img_url_desktop }}HumanResources/2_humanresources_stammdaten_lohnarten_light.png#only-light){.desktop-img}
![Abbildung: Lohnarten]({{ img_url_desktop }}HumanResources/2_humanresources_stammdaten_lohnarten_dark.png#only-dark){.desktop-img}
![Abbildung: Lohnarten]({{ img_url_tablet }}HumanResources/2_humanresources_stammdaten_lohnarten_light.png#only-light){.tablet-img}
![Abbildung: Lohnarten]({{ img_url_tablet }}HumanResources/2_humanresources_stammdaten_lohnarten_dark.png#only-dark){.tablet-img}
![Abbildung: Lohnarten]({{ img_url_mobile }}HumanResources/2_humanresources_stammdaten_lohnarten_light.png#only-light){.mobile-img}
![Abbildung: Lohnarten]({{ img_url_mobile }}HumanResources/2_humanresources_stammdaten_lohnarten_dark.png#only-dark){.mobile-img}

- System kennzeichnet Lohnarten, die die automatische Berechnung benötigt. Sie können nicht gelöscht werden.
- Faktor (%) gibt an, mit welchem Prozentsatz die Zeiten bewertet werden.
- Zusatzlohn kennzeichnet einen zusätzlichen Lohn- bzw. Gehaltsanteil.

### Abwesenheitsgründe

Für die Abwesenheitsverwaltung benötigen Sie Abwesenheitsgründe wie Urlaub, Krankheit, Dienstreise oder Schulung. Eine Reihe davon wird bei der Installation angelegt; Urlaub und Krankheit sind Systemgründe, mit denen die Anwendung rechnet (Urlaubsanspruch, Krankheitstage).

<!-- SCREENSHOT -->
![Abbildung: Abwesenheitsgründe]({{ img_url_desktop }}HumanResources/3_humanresources_stammdaten_abwesenheitsarten_light.png#only-light){.desktop-img}
![Abbildung: Abwesenheitsgründe]({{ img_url_desktop }}HumanResources/3_humanresources_stammdaten_abwesenheitsarten_dark.png#only-dark){.desktop-img}
![Abbildung: Abwesenheitsgründe]({{ img_url_tablet }}HumanResources/3_humanresources_stammdaten_abwesenheitsarten_light.png#only-light){.tablet-img}
![Abbildung: Abwesenheitsgründe]({{ img_url_tablet }}HumanResources/3_humanresources_stammdaten_abwesenheitsarten_dark.png#only-dark){.tablet-img}
![Abbildung: Abwesenheitsgründe]({{ img_url_mobile }}HumanResources/3_humanresources_stammdaten_abwesenheitsarten_light.png#only-light){.mobile-img}
![Abbildung: Abwesenheitsgründe]({{ img_url_mobile }}HumanResources/3_humanresources_stammdaten_abwesenheitsarten_dark.png#only-dark){.mobile-img}

- Abkürzung: das Kürzel für die Schnellerfassung in der [Abwesenheitsplanung](#abwesenheitsplanung). Am Kürzel erkennen Sie in der Matrix auch den Grund.
- Name, Beschreibung und Farbe: die Farbe wird in der Abwesenheitsplanung verwendet.
- Lohnart: steuert die Abrechnung des Grundes, z. B. bezahlter oder unbezahlter Urlaub.
- System: für die Berechnung notwendiger Grund.
- Buchung erlauben: Mitarbeitende dürfen diesen Grund selbst buchen, z. B. über die [Stempeluhr](#stempeluhr) oder ein Terminal.
- Planung erlauben: der Grund steht in der Abwesenheitsplanung und im Abwesenheitsdialog zur Auswahl.
- Abwesenheitszeiterfassung aktivieren: nach dem Beginn einer solchen Abwesenheit (z. B. Pause, Arztbesuch) muss das Ende erfasst werden, z. B. durch erneutes Einstempeln.
- Zeitkonto: die mit diesem Grund erfassten Zeiten werden auf dieses Zeitkonto gebucht (siehe [Zeiterfassung – Zeitkonten hinzufügen](la_Timetracker.md/#zeitkonten-hinzufugen)).
- Arbeitszeit Berechnungsstrategie: mit Zum Tagesziel auffüllen wird ein Tag mit dieser Abwesenheit bis zur Soll-Arbeitszeit aufgefüllt, z. B. bei einer Dienstreise.

!!! note "Anmerkung"
    Für die Arbeitszeiterfassung ist ein Zeitkonto für die Arbeitszeit in der Konfiguration der Anwendung hinterlegt. Fehlt es, legt das System ein Standard-Zeitkonto an und setzt die Verweise automatisch. Jede Abteilung kann ein eigenes Zeitkonto haben (siehe [Abteilungen](#abteilungen)).

### Arbeitszeitschemata { #arbeitszeitschemata data-ctx="/HumanResources/EditDialog/WorkingTimeScheme" }

Ein Arbeitszeitschema legt fest, wie viele Stunden an welchem Wochentag zu arbeiten sind und nach welchen Regeln die Arbeitszeit berechnet wird. Es gibt drei Typen:

- Vorlage: Wird eine Vorlage einem Vertrag zugeordnet, wird sie kopiert. Der Vertrag erhält ein eigenes Schema vom Typ Individuell, spätere Änderungen an der Vorlage wirken sich nicht auf den Vertrag aus.
- Gemeinsam: Das Schema wird von mehreren Verträgen gemeinsam genutzt. Änderungen wirken sich auf alle Verträge mit diesem Schema aus. Nur gemeinsame Schemata haben [Versionen](#versionen-gemeinsamer-arbeitszeitschemata).
- Individuell: Das Schema eines einzelnen Vertrags. Es wird vom System angelegt (siehe Vorlage) und im Vertrag bearbeitet.

<!-- SCREENSHOT -->
![Abbildung: Arbeitszeitschemata]({{ img_url_desktop }}HumanResources/4_humanresources_stammdaten_arbeitsschemata_liste_light.png#only-light){.desktop-img}
![Abbildung: Arbeitszeitschemata]({{ img_url_desktop }}HumanResources/4_humanresources_stammdaten_arbeitsschemata_liste_dark.png#only-dark){.desktop-img}
![Abbildung: Arbeitszeitschemata]({{ img_url_tablet }}HumanResources/4_humanresources_stammdaten_arbeitsschemata_liste_light.png#only-light){.tablet-img}
![Abbildung: Arbeitszeitschemata]({{ img_url_tablet }}HumanResources/4_humanresources_stammdaten_arbeitsschemata_liste_dark.png#only-dark){.tablet-img}
![Abbildung: Arbeitszeitschemata]({{ img_url_mobile }}HumanResources/4_humanresources_stammdaten_arbeitsschemata_liste_light.png#only-light){.mobile-img}
![Abbildung: Arbeitszeitschemata]({{ img_url_mobile }}HumanResources/4_humanresources_stammdaten_arbeitsschemata_liste_dark.png#only-dark){.mobile-img}

Klicken Sie auf Arbeitszeitschema hinzufügen, um ein neues Schema anzulegen.

<!-- SCREENSHOT -->
![Abbildung: Arbeitszeitschema hinzufügen]({{ img_url_desktop }}HumanResources/5_humanresources_stammdaten_arbeitsschemata_dialog_light.png#only-light){.desktop-img}
![Abbildung: Arbeitszeitschema hinzufügen]({{ img_url_desktop }}HumanResources/5_humanresources_stammdaten_arbeitsschemata_dialog_dark.png#only-dark){.desktop-img}
![Abbildung: Arbeitszeitschema hinzufügen]({{ img_url_tablet }}HumanResources/5_humanresources_stammdaten_arbeitsschemata_dialog_light.png#only-light){.tablet-img}
![Abbildung: Arbeitszeitschema hinzufügen]({{ img_url_tablet }}HumanResources/5_humanresources_stammdaten_arbeitsschemata_dialog_dark.png#only-dark){.tablet-img}
![Abbildung: Arbeitszeitschema hinzufügen]({{ img_url_mobile }}HumanResources/5_humanresources_stammdaten_arbeitsschemata_dialog_light.png#only-light){.mobile-img}
![Abbildung: Arbeitszeitschema hinzufügen]({{ img_url_mobile }}HumanResources/5_humanresources_stammdaten_arbeitsschemata_dialog_dark.png#only-dark){.mobile-img}

Wählen Sie den Typ (Vorlage oder Gemeinsam) und vergeben Sie einen Titel. In den Feldern der Wochentage (Mo. bis So.) tragen Sie die Arbeitszeit des Tages ein, die Arbeitsstunden pro Woche werden daraus berechnet.

Unter Arbeitszeit Regeln hinterlegen Sie Regeln für die Berechnung. Wählen Sie dazu den Typ der Regel:

- Pausenzeit: Arbeitszeit, nach der eine Pause abgezogen wird, und die Dauer der Pause (Pausenzeit). Sie können mehrere Pausenregeln anlegen, z. B. 30 Minuten nach 6 Stunden und weitere 15 Minuten nach 9 Stunden.
- Arbeitszeitlimitierung: Startzeit und Endzeit des Zeitraums, in dem Arbeitszeit angerechnet wird, sowie optional eine Maximalzeit pro Tag. Nur Zeiten innerhalb dieses Rahmens werden als Arbeitszeit angerechnet.

Die Regel erscheint in der Liste mit ihrer Konfiguration. Speichern Sie das Schema mit OK.

#### Versionen gemeinsamer Arbeitszeitschemata

Ändert sich die Arbeitszeit eines gemeinsamen Schemas ab einem bestimmten Monat, legen Sie eine neue Version an, statt das Schema zu überschreiben. So bleiben bereits berechnete und abgerechnete Monate unverändert.

<!-- SCREENSHOT -->
![Abbildung: Versionen eines gemeinsamen Arbeitszeitschemas]({{ img_url_desktop }}HumanResources/24_humanresources_arbeitsschema_versionen_light.png#only-light){.desktop-img}
![Abbildung: Versionen eines gemeinsamen Arbeitszeitschemas]({{ img_url_desktop }}HumanResources/24_humanresources_arbeitsschema_versionen_dark.png#only-dark){.desktop-img}
![Abbildung: Versionen eines gemeinsamen Arbeitszeitschemas]({{ img_url_tablet }}HumanResources/24_humanresources_arbeitsschema_versionen_light.png#only-light){.tablet-img}
![Abbildung: Versionen eines gemeinsamen Arbeitszeitschemas]({{ img_url_tablet }}HumanResources/24_humanresources_arbeitsschema_versionen_dark.png#only-dark){.tablet-img}
![Abbildung: Versionen eines gemeinsamen Arbeitszeitschemas]({{ img_url_mobile }}HumanResources/24_humanresources_arbeitsschema_versionen_light.png#only-light){.mobile-img}
![Abbildung: Versionen eines gemeinsamen Arbeitszeitschemas]({{ img_url_mobile }}HumanResources/24_humanresources_arbeitsschema_versionen_dark.png#only-dark){.mobile-img}

- Unter Gültig ab oberhalb der Wochentage wählen Sie die Version: die Grundversion („bis …“, also bis zum Beginn der ersten Version) und die Versionen („ab …“). Beim Öffnen wird die aktuell gültige Version angezeigt und mit (aktuell) gekennzeichnet. Mit den Pfeilen daneben blättern Sie zur vorherigen oder nächsten Version.
- Mit Neue Version … wählen Sie den Monat, ab dem die neue Version gilt. Versionen gelten immer ab dem Ersten eines Monats. Die neue Version übernimmt die Werte der vorherigen, die Sie dann ändern.
- Eine Version löschen Sie mit dem Löschen-Button neben der Auswahl.

Gibt es für Verträge mit diesem Schema bereits abgerechnete Monate (siehe [Monatliche Arbeitszeitberichte](#monatliche-arbeitszeitberichte)), sind diese Monate gesperrt: Die betroffenen Versionen und die Grundversion können nicht mehr geändert werden, und eine neue Version ist erst ab dem ersten Monat nach dem letzten abgerechneten Monat möglich.

Vorlagen und individuelle Schemata haben keine Versionen. Ändert sich die Arbeitszeit eines einzelnen Vertrags nach einem abgerechneten Monat, legen Sie einen [neuen Vertrag](#neuer-vertrag-ab) an.

### Erfassungsgeräte

Erfassungsgeräte legen fest, wie Arbeits- und Projektzeiten erfasst werden. Bei der Installation werden die Geräte der Oberfläche angelegt, die die [Stempeluhr](#stempeluhr) verwendet: für die Arbeitszeit, für die Projektzeit und für eine eigenständige Projektzeit. Für ein Gerät legen Sie u. a. fest, ob es in der Oberfläche angezeigt wird, ob ein mehrfacher Start und Pausen erlaubt sind und wie aus den Stempelzeiten Stundenzettel werden (Zeitkonto, Rundung). Welches Gerät eine Person nutzt, legen Sie im Dialog der Mitarbeitenden fest.

### Feiertagskalender

Die Feiertage, die bei Urlaub, Krankheit und der Soll-Arbeitszeit berücksichtigt werden, kommen aus den Feiertagskalendern der Stammdaten (Allgemeine Daten → Feiertagskalender). Jeder Vertrag hat einen Feiertagskalender; einen Standard-Feiertagskalender für neue Verträge legen Sie in der [Administration](oa_Admin.md/#humanresources) fest.

Die gesetzlichen Feiertage können automatisch importiert werden: Bei der Installation werden in der Administration unter Aufgabenplanung Aufgaben „HR Bank Holiday Import …“ angelegt, die die Feiertage eines Landes bzw. Bundeslandes regelmäßig in einen Feiertagskalender übernehmen.

### Auswertungsdimensionen

Auswertungsdimensionen, z. B. Kostenstellen, pflegen Sie in den Stammdaten unter Allgemeine Daten → Auswertungsdimensionen. Im Dialog der Mitarbeitenden ordnen Sie diese zu (siehe [Auswertungsdimensionen der Mitarbeitenden](#auswertungsdimensionen-der-mitarbeitenden)).

## Abteilungen { data-ctx="/HumanResources/MainScreen/Division" }

Jede Mitarbeitende gehört zu einer Abteilung. Über die Abteilung wird festgelegt, wer die Daten der Mitarbeitenden sehen und bearbeiten darf. Abteilungen anlegen dürfen nur Benutzer*innen mit dem Recht Abteilungen hinzufügen.

<a id="ctx:HumanResources.EditDialog.Division"></a>
Im Dialog einer Abteilung legen Sie fest:

- Titel der Abteilung.
- Zeitkonto für die Arbeitszeiterfassung dieser Abteilung: Ist es gesetzt, werden die Arbeitszeiten der Mitarbeitenden dieser Abteilung auf dieses Zeitkonto gebucht statt auf das allgemeine Zeitkonto.
- Abwesenheitskalender: In diesen Kalender werden die Abwesenheiten der Mitarbeitenden als Termine eingetragen – akzeptierte als zugesagt, alle anderen als vorläufig. So sehen z. B. Kolleg*innen im Kalender, wer abwesend ist, ohne Zugriff auf HumanResources zu haben.

### Zugriffsrechte der Abteilung { data-ctx="/HumanResources/EditDialog/Division/GrantsGrid" }

Unter dem Reiter Zugriffsrechte vergeben Sie Rechte an Benutzer*innen, Gruppen oder Rollen. Die Rechte gelten für alle Mitarbeitenden der Abteilung:

<!-- SCREENSHOT -->
![Abbildung: Zugriffsrechte einer Abteilung]({{ img_url_desktop }}HumanResources/25_humanresources_abteilung_rechte_light.png#only-light){.desktop-img}
![Abbildung: Zugriffsrechte einer Abteilung]({{ img_url_desktop }}HumanResources/25_humanresources_abteilung_rechte_dark.png#only-dark){.desktop-img}
![Abbildung: Zugriffsrechte einer Abteilung]({{ img_url_tablet }}HumanResources/25_humanresources_abteilung_rechte_light.png#only-light){.tablet-img}
![Abbildung: Zugriffsrechte einer Abteilung]({{ img_url_tablet }}HumanResources/25_humanresources_abteilung_rechte_dark.png#only-dark){.tablet-img}
![Abbildung: Zugriffsrechte einer Abteilung]({{ img_url_mobile }}HumanResources/25_humanresources_abteilung_rechte_light.png#only-light){.mobile-img}
![Abbildung: Zugriffsrechte einer Abteilung]({{ img_url_mobile }}HumanResources/25_humanresources_abteilung_rechte_dark.png#only-dark){.mobile-img}

| Recht | Bedeutung |
|---|---|
| Eigene Daten sehen | die eigenen Basisdaten, Personalkonten, Abwesenheiten und Arbeitszeitberichte sehen |
| Basisdaten von Mitarbeitenden sehen | die Basisdaten aller Mitarbeitenden der Abteilung sehen |
| Mitarbeitende sehen | alle Daten der Mitarbeitenden einschließlich Verträgen, Personalkonten und Abwesenheiten sehen |
| Mitarbeitende bearbeiten | alle Daten der Mitarbeitenden einschließlich Verträgen, Personalkonten und Abwesenheiten bearbeiten |
| Arbeitszeiten lesen | die Arbeitszeitberichte der Mitarbeitenden sehen |
| Arbeitszeiten bearbeiten | die Arbeitszeitberichte der Mitarbeitenden bearbeiten |
| Änderungsanträge für eigene Daten stellen | für die eigenen Abwesenheiten und Arbeitszeitberichte Anträge stellen |
| Änderungsanträge sehen | Abwesenheiten und Anträge auf Arbeitszeitkorrektur aller Mitarbeitenden der Abteilung sehen |
| Änderungsanträge erstellen | Abwesenheiten und Anträge auf Arbeitszeitkorrektur für alle Mitarbeitenden der Abteilung stellen (schließt das Sehen der Basisdaten, Verträge und Personalkonten ein) |
| Änderungsanträge bearbeiten | Abwesenheiten und Anträge der Mitarbeitenden der Abteilung bearbeiten, also z. B. akzeptieren oder abweisen |
| Administration | alle Rechte für die Abteilung |

!!! note "Anmerkung"
    Mit den Anwendungsrechten Alle Mitarbeitenden verwalten bzw. Arbeitszeiten verwalten gelten die Rechte unabhängig von den Abteilungen für alle Mitarbeitenden (siehe [Administration – Rollen](oa_Admin.md/#rollen)).

## Mitarbeitende { data-ctx="/HumanResources/MainScreen/Employee" }

Unter Mitarbeitende sehen Sie in der Tabelle zeilenweise die Mitarbeitenden. Über das Tabellenkopf-Symbol ganz rechts blenden Sie weitere Spalten ein. Über die Filterleiste suchen Sie z. B. nach Abteilung oder Beschäftigungszeitraum.

### Mitarbeitende hinzufügen { data-ctx="/HumanResources/EditDialog/Employee" }

Klicken Sie im Bearbeitungsmenü auf Mitarbeitende hinzufügen.

<!-- SCREENSHOT -->
![Abbildung: Neue Mitarbeitende anlegen]({{ img_url_desktop }}HumanResources/6_humanresources_mitarbeiter_dialog_light.png#only-light){.desktop-img}
![Abbildung: Neue Mitarbeitende anlegen]({{ img_url_desktop }}HumanResources/6_humanresources_mitarbeiter_dialog_dark.png#only-dark){.desktop-img}
![Abbildung: Neue Mitarbeitende anlegen]({{ img_url_tablet }}HumanResources/6_humanresources_mitarbeiter_dialog_light.png#only-light){.tablet-img}
![Abbildung: Neue Mitarbeitende anlegen]({{ img_url_tablet }}HumanResources/6_humanresources_mitarbeiter_dialog_dark.png#only-dark){.tablet-img}
![Abbildung: Neue Mitarbeitende anlegen]({{ img_url_mobile }}HumanResources/6_humanresources_mitarbeiter_dialog_light.png#only-light){.mobile-img}
![Abbildung: Neue Mitarbeitende anlegen]({{ img_url_mobile }}HumanResources/6_humanresources_mitarbeiter_dialog_dark.png#only-dark){.mobile-img}

Pflichtfelder sind Pers.-Nr., Abteilung und Angestellt von.

Wählen Sie unter Benutzer*innenkonto das Konto der Person in {{ branding.title }} aus. Das Konto ist nötig, damit die Person ihre eigenen Daten sehen, Abwesenheiten beantragen und ihre Arbeitszeit erfassen kann. Mit dem Zauberstab rechts neben dem Feld übernehmen Sie Name, Anschrift und weitere Kontaktdaten des Kontos in den Datensatz.

<!-- SCREENSHOT -->
![Abbildung: Mit dem Zauberstab Daten übernehmen]({{ img_url_desktop }}HumanResources/7_humanresources_mitarbeiter_kontaktdaten_zauberstab_light.png#only-light){.desktop-img}
![Abbildung: Mit dem Zauberstab Daten übernehmen]({{ img_url_desktop }}HumanResources/7_humanresources_mitarbeiter_kontaktdaten_zauberstab_dark.png#only-dark){.desktop-img}
![Abbildung: Mit dem Zauberstab Daten übernehmen]({{ img_url_tablet }}HumanResources/7_humanresources_mitarbeiter_kontaktdaten_zauberstab_light.png#only-light){.tablet-img}
![Abbildung: Mit dem Zauberstab Daten übernehmen]({{ img_url_tablet }}HumanResources/7_humanresources_mitarbeiter_kontaktdaten_zauberstab_dark.png#only-dark){.tablet-img}
![Abbildung: Mit dem Zauberstab Daten übernehmen]({{ img_url_mobile }}HumanResources/7_humanresources_mitarbeiter_kontaktdaten_zauberstab_light.png#only-light){.mobile-img}
![Abbildung: Mit dem Zauberstab Daten übernehmen]({{ img_url_mobile }}HumanResources/7_humanresources_mitarbeiter_kontaktdaten_zauberstab_dark.png#only-dark){.mobile-img}

Im Block Mitarbeitende legen Sie außerdem fest, womit die Person ihre Zeit erfasst:

- Arbeitszeiterfassung mit / Projektzeiterfassung mit: das Erfassungsgerät für Arbeitszeit bzw. Projektzeit, z. B. die [Stempeluhr](#stempeluhr) der Oberfläche oder ein Terminal. Ohne Gerät ist die Stempeluhr für die Person nicht nutzbar. Die Standardgeräte für neue Mitarbeitende werden in der Administration eingestellt.
- Transponder: die Nummer des Transponders bzw. Ausweises für ein Terminal (siehe [DFCom](xa_DFCom.md)).

Im Block Persönliche Informationen hinterlegen Sie Anschrift, E-Mail, Telefonnummern und Geburtstag. Beachten Sie dabei den Datenschutz.

Im Block Interne Informationen wählen Sie unter Vorgesetzte*r eine Person aus den Mitarbeitenden aus, die [Abteilung](#abteilungen), die Krankenkasse, Beruf und Position. Angestellt von ist das Datum des Beschäftigungsbeginns, Angestellt bis das des Endes.

Im Block Bankverbindung sind alle Angaben optional. Rechts können Sie eine Beschreibung und Tags hinterlegen.

### Auswertungsdimensionen der Mitarbeitenden

Im Block bzw. Reiter Auswertungsdimensionen ordnen Sie die Person z. B. einer Kostenstelle zu – jeweils mit dem Datum, ab dem die Zuordnung gilt. So können die Personalkosten über eine Schnittstelle der richtigen Kostenstelle in der Buchhaltung zugeordnet werden.

<!-- SCREENSHOT -->
![Abbildung: Auswertungsdimensionen]({{ img_url_desktop }}HumanResources/8_humanresources_mitarbeiter_kostenstellen_light.png#only-light){.desktop-img}
![Abbildung: Auswertungsdimensionen]({{ img_url_desktop }}HumanResources/8_humanresources_mitarbeiter_kostenstellen_dark.png#only-dark){.desktop-img}
![Abbildung: Auswertungsdimensionen]({{ img_url_tablet }}HumanResources/8_humanresources_mitarbeiter_kostenstellen_light.png#only-light){.tablet-img}
![Abbildung: Auswertungsdimensionen]({{ img_url_tablet }}HumanResources/8_humanresources_mitarbeiter_kostenstellen_dark.png#only-dark){.tablet-img}
![Abbildung: Auswertungsdimensionen]({{ img_url_mobile }}HumanResources/8_humanresources_mitarbeiter_kostenstellen_light.png#only-light){.mobile-img}
![Abbildung: Auswertungsdimensionen]({{ img_url_mobile }}HumanResources/8_humanresources_mitarbeiter_kostenstellen_dark.png#only-dark){.mobile-img}

!!! note "Anmerkung"
    Welche Kostenstellen es gibt, legt Ihr Unternehmen fest. Sie werden in den Stammdaten als Auswertungsdimension gepflegt.

Ist die Anwendung Inventarisierung aktiv, zeigt der Reiter Inventar die Inventargegenstände, die der Person zugeordnet sind.

Mit der Funktion Qualifikationen zeigt der Reiter Qualifikationen die Qualifikationen, Zertifikate und Schulungen der Person (siehe [Qualifikationen](#qualifikationen-der-mitarbeitenden-und-kontakte)).

<!--Arbeitsverträge-->
### Verträge { data-ctx="/HumanResources/EditDialog/Employee/Contract" }

Verträge legen Sie unter dem Reiter Verträge an. Klicken Sie unterhalb der Tabelle auf Vertrag hinzufügen.

<!-- SCREENSHOT -->
![Abbildung: Verträge der Mitarbeitenden]({{ img_url_desktop }}HumanResources/9_humanresources_mitarbeiter_vertraege_light.png#only-light){.desktop-img}
![Abbildung: Verträge der Mitarbeitenden]({{ img_url_desktop }}HumanResources/9_humanresources_mitarbeiter_vertraege_dark.png#only-dark){.desktop-img}
![Abbildung: Verträge der Mitarbeitenden]({{ img_url_tablet }}HumanResources/9_humanresources_mitarbeiter_vertraege_light.png#only-light){.tablet-img}
![Abbildung: Verträge der Mitarbeitenden]({{ img_url_tablet }}HumanResources/9_humanresources_mitarbeiter_vertraege_dark.png#only-dark){.tablet-img}
![Abbildung: Verträge der Mitarbeitenden]({{ img_url_mobile }}HumanResources/9_humanresources_mitarbeiter_vertraege_light.png#only-light){.mobile-img}
![Abbildung: Verträge der Mitarbeitenden]({{ img_url_mobile }}HumanResources/9_humanresources_mitarbeiter_vertraege_dark.png#only-dark){.mobile-img}

<a id="ctx:HumanResources.EditDialog.Contract"></a>

<!-- SCREENSHOT -->
![Abbildung: Vertrag bearbeiten]({{ img_url_desktop }}HumanResources/10_humanresources_mitarbeiter_vertragsdialog_light.png#only-light){.desktop-img}
![Abbildung: Vertrag bearbeiten]({{ img_url_desktop }}HumanResources/10_humanresources_mitarbeiter_vertragsdialog_dark.png#only-dark){.desktop-img}
![Abbildung: Vertrag bearbeiten]({{ img_url_tablet }}HumanResources/10_humanresources_mitarbeiter_vertragsdialog_light.png#only-light){.tablet-img}
![Abbildung: Vertrag bearbeiten]({{ img_url_tablet }}HumanResources/10_humanresources_mitarbeiter_vertragsdialog_dark.png#only-dark){.tablet-img}
![Abbildung: Vertrag bearbeiten]({{ img_url_mobile }}HumanResources/10_humanresources_mitarbeiter_vertragsdialog_light.png#only-light){.mobile-img}
![Abbildung: Vertrag bearbeiten]({{ img_url_mobile }}HumanResources/10_humanresources_mitarbeiter_vertragsdialog_dark.png#only-dark){.mobile-img}

- Anfang und Ende: der Zeitraum des Vertrags; Anfang ist Pflicht. Ein Vertrag ohne Ende gilt unbefristet. Verträge einer Person dürfen sich nicht überschneiden. Legen Sie einen Vertrag an, während der vorherige noch kein Ende hat, wird der vorherige automatisch am Vortag beendet.
- Feiertagskalender (Pflicht): der [Feiertagskalender](#feiertagskalender) für diese Person. Ist ein Standard-Feiertagskalender eingestellt, ist er vorausgewählt.
- Urlaubstage bei 5-Tage-Woche (Pflicht): der vertraglich vereinbarte Jahresurlaub, bezogen auf eine Woche mit 5 Arbeitstagen.
- Urlaubsanspruch: Wöchentliche Arbeitstage: die Wochentage mit Arbeitszeit im Arbeitszeitschema, bei einem gemeinsamen Schema mit Versionen die Version, die zum Anfang des Vertrags gilt. Wird automatisch ermittelt.
- Urlaubstage eines Kalenderjahrs: wird berechnet – Urlaubstage bei 5-Tage-Woche × wöchentliche Arbeitstage ÷ 5, auf ganze Tage gerundet (ab einem halben Tag aufgerundet). Beispiel: 30 Tage bei 3 Arbeitstagen pro Woche ergeben 18 Urlaubstage. Wie viele Stunden an einem Tag gearbeitet wird, spielt keine Rolle. Beginnt oder endet der Vertrag im Laufe des Jahres, wird der Anspruch anteilig berechnet.
- Jährliches Umsatzziel: nur mit der Funktion [Umsatzanalyse](#umsatzanalyse).
- Arbeitszeit: Wählen Sie unter Arbeitszeitschema eine Vorlage oder ein gemeinsames Schema (siehe [Arbeitszeitschemata](#arbeitszeitschemata)). Bei einer Vorlage übernimmt der Vertrag die Wochentage und Regeln als eigenes, individuelles Schema, das Sie hier anpassen können. Ein gemeinsames Schema wird nur angezeigt und in den Stammdaten geändert.

Haben Sie einen Vertrag angelegt, sind auch die Reiter Urlaub und Krankheit nutzbar. Einen Vertrag löschen Sie mit Vertrag löschen – das geht nur, solange für den Vertragszeitraum keine Abwesenheiten oder Arbeitszeitberichte gebucht sind.

Die Änderungen an Verträgen werden erst gespeichert, wenn Sie den Dialog der Mitarbeitenden mit OK speichern.

#### Verträge mit abgerechneten Monaten

Sobald im Zeitraum eines Vertrags ein Monat abgerechnet ist (siehe [Monatliche Arbeitszeitberichte](#monatliche-arbeitszeitberichte)), ist die Arbeitszeit des Vertrags gesperrt, damit abgerechnete Monate unverändert bleiben:

<!-- SCREENSHOT -->
![Abbildung: Vertrag mit abgerechneten Monaten]({{ img_url_desktop }}HumanResources/26_humanresources_vertragsdialog_gesperrt_light.png#only-light){.desktop-img}
![Abbildung: Vertrag mit abgerechneten Monaten]({{ img_url_desktop }}HumanResources/26_humanresources_vertragsdialog_gesperrt_dark.png#only-dark){.desktop-img}
![Abbildung: Vertrag mit abgerechneten Monaten]({{ img_url_tablet }}HumanResources/26_humanresources_vertragsdialog_gesperrt_light.png#only-light){.tablet-img}
![Abbildung: Vertrag mit abgerechneten Monaten]({{ img_url_tablet }}HumanResources/26_humanresources_vertragsdialog_gesperrt_dark.png#only-dark){.tablet-img}
![Abbildung: Vertrag mit abgerechneten Monaten]({{ img_url_mobile }}HumanResources/26_humanresources_vertragsdialog_gesperrt_light.png#only-light){.mobile-img}
![Abbildung: Vertrag mit abgerechneten Monaten]({{ img_url_mobile }}HumanResources/26_humanresources_vertragsdialog_gesperrt_dark.png#only-dark){.mobile-img}

- Feiertagskalender, Arbeitszeitschema, Wochentage und Regeln können nicht mehr geändert werden. Der Dialog zeigt einen Hinweis, ab wann eine Änderung möglich ist.
- Anfang und Ende können nicht so verschoben werden, dass abgerechnete Tage außerhalb des Vertrags liegen. Ein Ende vor dem letzten abgerechneten Tag markiert der Dialog als ungültig.
- Die Urlaubstage können weiterhin erhöht werden. Verringern lassen sie sich nur, solange der bereits beantragte und genommene Urlaub in den verringerten Anspruch passt.

#### Neuer Vertrag ab …

Ändert sich die Arbeitszeit, nachdem bereits Monate abgerechnet sind, ist das ein neuer Vertrag. Markieren Sie den bisherigen Vertrag und klicken Sie auf Neuer Vertrag ab … – unterhalb der Vertragstabelle oder im Vertragsdialog neben dem Hinweis. Änderungen, die Sie im Vertragsdialog schon gemacht haben (z. B. an den Urlaubstagen), werden dabei in den bisherigen Vertrag übernommen.

<!-- SCREENSHOT -->
![Abbildung: Neuer Vertrag ab …]({{ img_url_desktop }}HumanResources/27_humanresources_neuer_vertrag_light.png#only-light){.desktop-img}
![Abbildung: Neuer Vertrag ab …]({{ img_url_desktop }}HumanResources/27_humanresources_neuer_vertrag_dark.png#only-dark){.desktop-img}
![Abbildung: Neuer Vertrag ab …]({{ img_url_tablet }}HumanResources/27_humanresources_neuer_vertrag_light.png#only-light){.tablet-img}
![Abbildung: Neuer Vertrag ab …]({{ img_url_tablet }}HumanResources/27_humanresources_neuer_vertrag_dark.png#only-dark){.tablet-img}
![Abbildung: Neuer Vertrag ab …]({{ img_url_mobile }}HumanResources/27_humanresources_neuer_vertrag_light.png#only-light){.mobile-img}
![Abbildung: Neuer Vertrag ab …]({{ img_url_mobile }}HumanResources/27_humanresources_neuer_vertrag_dark.png#only-dark){.mobile-img}

Wählen Sie das Datum, ab dem der neue Vertrag gilt. Vorgeschlagen wird der erste Monat nach dem letzten abgerechneten Monat; frühere Tage sind nicht wählbar. Der neue Vertrag übernimmt die Daten des bisherigen – Feiertagskalender, Urlaubstage und Arbeitszeit, ein individuelles Schema als eigene Kopie. Ändern Sie im Vertragsdialog, was sich ändert, und bestätigen Sie mit OK. Erst dann endet der bisherige Vertrag am Tag vor dem neuen; brechen Sie ab, bleibt alles unverändert.

<!--Urlaubstage-->
### Urlaub – Krankheit { data-ctx="/HumanResources/EditDialog/Employee/FreeTime" }

Unter den Reitern Urlaub und Krankheit finden Sie die Urlaubs- bzw. Krankheitstage der Person. Mit Urlaubstage hinzufügen bzw. Krankheitstage hinzufügen öffnen Sie den [Abwesenheitsdialog](#abwesenheit-erfassen), in dem der Abwesenheitsgrund bereits vorausgewählt ist.

<!-- SCREENSHOT -->
![Abbildung: Urlaubstage hinzufügen]({{ img_url_desktop }}HumanResources/12_humanresources_mitarbeiter_urlaub_light.png#only-light){.desktop-img}
![Abbildung: Urlaubstage hinzufügen]({{ img_url_desktop }}HumanResources/12_humanresources_mitarbeiter_urlaub_dark.png#only-dark){.desktop-img}
![Abbildung: Urlaubstage hinzufügen]({{ img_url_tablet }}HumanResources/12_humanresources_mitarbeiter_urlaub_light.png#only-light){.tablet-img}
![Abbildung: Urlaubstage hinzufügen]({{ img_url_tablet }}HumanResources/12_humanresources_mitarbeiter_urlaub_dark.png#only-dark){.tablet-img}
![Abbildung: Urlaubstage hinzufügen]({{ img_url_mobile }}HumanResources/12_humanresources_mitarbeiter_urlaub_light.png#only-light){.mobile-img}
![Abbildung: Urlaubstage hinzufügen]({{ img_url_mobile }}HumanResources/12_humanresources_mitarbeiter_urlaub_dark.png#only-dark){.mobile-img}

<!--Krankheitstage-->

<!-- SCREENSHOT -->
![Abbildung: Krankheitstage hinzufügen]({{ img_url_desktop }}HumanResources/13_humanresources_mitarbeiter_krankheit_light.png#only-light){.desktop-img}
![Abbildung: Krankheitstage hinzufügen]({{ img_url_desktop }}HumanResources/13_humanresources_mitarbeiter_krankheit_dark.png#only-dark){.desktop-img}
![Abbildung: Krankheitstage hinzufügen]({{ img_url_tablet }}HumanResources/13_humanresources_mitarbeiter_krankheit_light.png#only-light){.tablet-img}
![Abbildung: Krankheitstage hinzufügen]({{ img_url_tablet }}HumanResources/13_humanresources_mitarbeiter_krankheit_dark.png#only-dark){.tablet-img}
![Abbildung: Krankheitstage hinzufügen]({{ img_url_mobile }}HumanResources/13_humanresources_mitarbeiter_krankheit_light.png#only-light){.mobile-img}
![Abbildung: Krankheitstage hinzufügen]({{ img_url_mobile }}HumanResources/13_humanresources_mitarbeiter_krankheit_dark.png#only-dark){.mobile-img}

Unentschuldigte Krankheitstage können Sie über das Kontextmenü der Tabellenzeile (rechte Maustaste) mit Als Urlaub buchen in Urlaub umwandeln, sofern genügend Urlaubstage übrig sind.

## Weitere Funktionen des Bearbeitungsmenüs { data-ctx="/HumanResources/MainScreen/Employee/ActionToolbar" }

- Mitarbeitende bearbeiten: öffnet die markierte Person im selben Dialog wie Mitarbeitende hinzufügen.
- Mitarbeitende löschen: löscht die markierte Person nach einer Sicherheitsabfrage.
- Drucke Seite: druckt die Tabelle mit den eingeblendeten Spalten.
- Mitarbeitende exportieren: exportiert die Mitarbeitenden, z. B. als ODS-Tabelle (Open-/LibreOffice) oder CSV-Datei.
- Einträge importieren: importiert Mitarbeitende aus einer CSV-Datei – analog zum Import im Adressbuch (vgl. [Adressverwaltung – Kontakte importieren](ba_Addressbook.md/#kontakte-importieren)).

## Abwesenheiten { data-ctx="/HumanResources/MainScreen/FreeTime" }

Das Modul Abwesenheiten zeigt alle Abwesenheiten – Urlaub, Krankheit und alle anderen Abwesenheitsgründe – der Mitarbeitenden, die Sie sehen dürfen. Über die Favoriten und die Filterleiste schränken Sie z. B. auf ein Jahr, eine Abteilung, einen Grund oder einen Prozessstatus ein.

<!-- SCREENSHOT -->
![Abbildung: Abwesenheiten]({{ img_url_desktop }}HumanResources/28_humanresources_abwesenheiten_liste_light.png#only-light){.desktop-img}
![Abbildung: Abwesenheiten]({{ img_url_desktop }}HumanResources/28_humanresources_abwesenheiten_liste_dark.png#only-dark){.desktop-img}
![Abbildung: Abwesenheiten]({{ img_url_tablet }}HumanResources/28_humanresources_abwesenheiten_liste_light.png#only-light){.tablet-img}
![Abbildung: Abwesenheiten]({{ img_url_tablet }}HumanResources/28_humanresources_abwesenheiten_liste_dark.png#only-dark){.tablet-img}
![Abbildung: Abwesenheiten]({{ img_url_mobile }}HumanResources/28_humanresources_abwesenheiten_liste_light.png#only-light){.mobile-img}
![Abbildung: Abwesenheiten]({{ img_url_mobile }}HumanResources/28_humanresources_abwesenheiten_liste_dark.png#only-dark){.mobile-img}

### Abwesenheit erfassen { data-ctx="/HumanResources/EditDialog/FreeTime" }
<a id="ctx:HumanResources.EditDialog.FreeTime"></a>

Mit Abwesenheit hinzufügen öffnen Sie den Abwesenheitsdialog.

<!-- SCREENSHOT -->
![Abbildung: Abwesenheit erfassen]({{ img_url_desktop }}HumanResources/23_humanresources_free_time_planning_dialog_light.png#only-light){.desktop-img}
![Abbildung: Abwesenheit erfassen]({{ img_url_desktop }}HumanResources/23_humanresources_free_time_planning_dialog_dark.png#only-dark){.desktop-img}
![Abbildung: Abwesenheit erfassen]({{ img_url_tablet }}HumanResources/23_humanresources_free_time_planning_dialog_light.png#only-light){.tablet-img}
![Abbildung: Abwesenheit erfassen]({{ img_url_tablet }}HumanResources/23_humanresources_free_time_planning_dialog_dark.png#only-dark){.tablet-img}
![Abbildung: Abwesenheit erfassen]({{ img_url_mobile }}HumanResources/23_humanresources_free_time_planning_dialog_light.png#only-light){.mobile-img}
![Abbildung: Abwesenheit erfassen]({{ img_url_mobile }}HumanResources/23_humanresources_free_time_planning_dialog_dark.png#only-dark){.mobile-img}

- Mitarbeitende und Abwesenheitsgrund: Zur Auswahl stehen die Gründe, für die Planung erlauben gesetzt ist.
- Prozessstatus: Angefragt, Akzeptiert oder Abgewiesen. Nur akzeptierter Urlaub wird vom Urlaubsanspruch abgezogen; angefragter Urlaub wird bei den übrigen Tagen schon berücksichtigt.
- Status (typabhängig): bei Krankheit Entschuldigt oder Unentschuldigt.
- Bei Urlaub wählen Sie zusätzlich das Personalkonto (das Jahr) und sehen Anspruch, Angefragt, Akzeptiert und Übrig. Wählen Sie mehr Tage, als übrig sind, erhalten Sie einen Hinweis.
- Unter Tage wählen Sie im Kalender die einzelnen Tage aus. Ein Klick wählt einen Tag aus, ein weiterer Klick nimmt ihn wieder heraus. Feiertage und arbeitsfreie Tage laut Vertrag werden nicht mitgezählt.

Speichern Sie mit OK. Ist für die Abteilung ein Abwesenheitskalender eingestellt, erscheint die Abwesenheit dort als Termin.

## Abwesenheitsplanung { data-ctx="/HumanResources/MainScreen/FreeTimePlanning" }

Die Abwesenheitsplanung zeigt die An- und Abwesenheiten der Mitarbeitenden als Matrix: je Zeile eine Person, je Spalte ein Tag. Mit den Filtern wählen Sie z. B. Abteilungen und den Zeitraum, mit dem Blättern wechseln Sie den Monat. Abwesenheiten erscheinen in der Farbe und mit dem Kürzel ihres Grundes, die Spalte Resturlaub zeigt den übrigen Urlaub.

<!-- SCREENSHOT -->
![Abbildung: Abwesenheitsplanung]({{ img_url_desktop }}HumanResources/22_humanresources_free_time_planning_matrix_light.png#only-light){.desktop-img}
![Abbildung: Abwesenheitsplanung]({{ img_url_desktop }}HumanResources/22_humanresources_free_time_planning_matrix_dark.png#only-dark){.desktop-img}
![Abbildung: Abwesenheitsplanung]({{ img_url_tablet }}HumanResources/22_humanresources_free_time_planning_matrix_light.png#only-light){.tablet-img}
![Abbildung: Abwesenheitsplanung]({{ img_url_tablet }}HumanResources/22_humanresources_free_time_planning_matrix_dark.png#only-dark){.tablet-img}
![Abbildung: Abwesenheitsplanung]({{ img_url_mobile }}HumanResources/22_humanresources_free_time_planning_matrix_light.png#only-light){.mobile-img}
![Abbildung: Abwesenheitsplanung]({{ img_url_mobile }}HumanResources/22_humanresources_free_time_planning_matrix_dark.png#only-dark){.mobile-img}

Am schnellsten erfassen Sie eine Abwesenheit, indem Sie in die Zelle der Person und des Tages klicken und das Kürzel des Abwesenheitsgrundes eingeben (siehe [Abwesenheitsgründe](#abwesenheitsgrunde)). Es öffnet sich der Abwesenheitsdialog mit Person, Grund, Status, Personalkonto und Tag. Markieren Sie vorher mit gedrückter Umschalttaste mehrere Zellen, ist der ganze Zeitraum im Kalender des Dialogs ausgewählt.

Ein Doppelklick auf eine Zelle öffnet den Dialog ohne Grund; ohne markierte Zeile öffnet sich ein leerer Dialog. Mit Abwesenheit bearbeiten und Abwesenheit löschen ändern bzw. löschen Sie die markierte Abwesenheit.

## Personalkonten { data-ctx="/HumanResources/MainScreen/Account" }

Für jede Person mit Vertrag gibt es je Jahr ein Personalkonto. Die Konten für das laufende und die beiden folgenden Jahre werden automatisch angelegt (nächtliche Aufgabe). Mit Personalkonten anlegen legen Sie die Konten eines Jahres für alle Mitarbeitenden auch selbst an.

<a id="ctx:HumanResources.EditDialog.Account"></a>
Öffnen Sie ein Konto mit Personalkonto bearbeiten oder per Doppelklick.

<!-- SCREENSHOT -->
![Abbildung: Personalkonto bearbeiten]({{ img_url_desktop }}HumanResources/14_humanresources_personalkonten_dialog_light.png#only-light){.desktop-img}
![Abbildung: Personalkonto bearbeiten]({{ img_url_desktop }}HumanResources/14_humanresources_personalkonten_dialog_dark.png#only-dark){.desktop-img}
![Abbildung: Personalkonto bearbeiten]({{ img_url_tablet }}HumanResources/14_humanresources_personalkonten_dialog_light.png#only-light){.tablet-img}
![Abbildung: Personalkonto bearbeiten]({{ img_url_tablet }}HumanResources/14_humanresources_personalkonten_dialog_dark.png#only-dark){.tablet-img}
![Abbildung: Personalkonto bearbeiten]({{ img_url_mobile }}HumanResources/14_humanresources_personalkonten_dialog_light.png#only-light){.mobile-img}
![Abbildung: Personalkonto bearbeiten]({{ img_url_mobile }}HumanResources/14_humanresources_personalkonten_dialog_dark.png#only-dark){.mobile-img}

Unter Zusammenfassung sehen Sie die berechneten Werte des Jahres. Sie ergeben sich aus den Verträgen, Abwesenheiten und Korrekturen und können nicht überschrieben werden:

- Urlaub: Mögliche Urlaubstage (Anspruch aus den Verträgen einschließlich Resturlaub des Vorjahres und Korrekturen), Angefragte, Verbrauchte und Übrige Urlaubstage sowie die Summe der Urlaubs-Korrekturen. Resturlaub aus dem Vorjahr verfällt zu dem in der [Administration](oa_Admin.md/#humanresources) eingestellten Datum.
- Krankheit: Entschuldigte und Unentschuldigte Krankheitstage.
- Arbeitszeit: Anzahl Arbeitstage und zu leistende Stunden laut Vertrag, jeweils auch nach Abzug von Urlaub und Krankheit.

Mit Korrektur erstellen legen Sie eine Urlaubs-Korrektur an, z. B. zusätzliche Urlaubstage für Sonderurlaub oder einen Abzug. Eine Korrektur hat einen Titel, die Anzahl der Tage (negativ für einen Abzug), eine Beschreibung und einen Status. Neue Korrekturen haben den Status Angefragt; nur akzeptierte Korrekturen ändern den Urlaubsanspruch.

## Tägliche Arbeitszeitberichte { data-ctx="/HumanResources/MainScreen/DailyWTReport" }

Im Modul Tägliche Arbeitszeitberichte gibt es für jeden Tag und jede Person einen Bericht mit den Daten, die sich auf die Arbeitszeit auswirken. Ist die Funktion Tägliche Berichte berechnen aktiviert, werden die Berichte jede Nacht berechnet. Mit Berechnen alle Berichte lösen Sie die Berechnung selbst aus – je nach Datenmenge dauert das eine Weile.

In der Liste sehen Sie z. B. Auswertungsstartzeit und -endzeit, Arbeitszeit (Soll), Arbeitszeit (Ist), Gesamt Arbeitszeit und den Arbeitszeit-Saldo.

<!-- SCREENSHOT -->
![Abbildung: Übersicht Tägliche Arbeitszeitberichte]({{ img_url_desktop }}HumanResources/17_humanresources_tagesarbeitszeitberichte_liste_light.png#only-light){.desktop-img}
![Abbildung: Übersicht Tägliche Arbeitszeitberichte]({{ img_url_desktop }}HumanResources/17_humanresources_tagesarbeitszeitberichte_liste_dark.png#only-dark){.desktop-img}
![Abbildung: Übersicht Tägliche Arbeitszeitberichte]({{ img_url_tablet }}HumanResources/17_humanresources_tagesarbeitszeitberichte_liste_light.png#only-light){.tablet-img}
![Abbildung: Übersicht Tägliche Arbeitszeitberichte]({{ img_url_tablet }}HumanResources/17_humanresources_tagesarbeitszeitberichte_liste_dark.png#only-dark){.tablet-img}
![Abbildung: Übersicht Tägliche Arbeitszeitberichte]({{ img_url_mobile }}HumanResources/17_humanresources_tagesarbeitszeitberichte_liste_light.png#only-light){.mobile-img}
![Abbildung: Übersicht Tägliche Arbeitszeitberichte]({{ img_url_mobile }}HumanResources/17_humanresources_tagesarbeitszeitberichte_liste_dark.png#only-dark){.mobile-img}

<a id="ctx:HumanResources.EditDialog.DailyWTReport"></a>
Öffnen Sie einen Bericht mit Täglicher Arbeitszeitbericht bearbeiten oder per Doppelklick.

<!-- SCREENSHOT -->
![Abbildung: Täglicher Arbeitszeitbericht bearbeiten]({{ img_url_desktop }}HumanResources/18_humanresources_tagesarbeitszeitberichte_dialog_light.png#only-light){.desktop-img}
![Abbildung: Täglicher Arbeitszeitbericht bearbeiten]({{ img_url_desktop }}HumanResources/18_humanresources_tagesarbeitszeitberichte_dialog_dark.png#only-dark){.desktop-img}
![Abbildung: Täglicher Arbeitszeitbericht bearbeiten]({{ img_url_tablet }}HumanResources/18_humanresources_tagesarbeitszeitberichte_dialog_light.png#only-light){.tablet-img}
![Abbildung: Täglicher Arbeitszeitbericht bearbeiten]({{ img_url_tablet }}HumanResources/18_humanresources_tagesarbeitszeitberichte_dialog_dark.png#only-dark){.tablet-img}
![Abbildung: Täglicher Arbeitszeitbericht bearbeiten]({{ img_url_mobile }}HumanResources/18_humanresources_tagesarbeitszeitberichte_dialog_light.png#only-light){.mobile-img}
![Abbildung: Täglicher Arbeitszeitbericht bearbeiten]({{ img_url_mobile }}HumanResources/18_humanresources_tagesarbeitszeitberichte_dialog_dark.png#only-dark){.mobile-img}

Berechnete Felder sind schreibgeschützt, die Felder für Korrekturen sind bearbeitbar. So bleiben berechnete Werte und Korrekturen nachvollziehbar.

- Mitarbeitende, Datum und der zugehörige Monatliche Arbeitszeitbericht.
- Auswertungsstartzeit und Auswertungsendzeit kommen aus den Regeln des Arbeitszeitschemas im Vertrag (Arbeitszeitlimitierung). Für diesen Tag ändern Sie den Rahmen mit Korrigierte Auswertungsstartzeit und Korrigierte Auswertungsendzeit.
- Arbeitszeit (Soll) kommt aus dem Vertrag, mit Soll Arbeitszeit Korrektur ändern Sie sie für diesen Tag.
- Pausenzeit (Netto) und Pausenzeit Abzug werden nur berechnet, wenn für den Tag Arbeitszeiten erfasst sind.
- Arbeitszeiten listet die Daten auf, aus denen der Tag berechnet wird: erfasste Arbeitszeiten nach Lohnart, Abwesenheiten und Feiertage.
- Arbeitszeit (Ist) ist die Summe der erfassten Arbeitszeiten nach Abzug der Pausen.
- Anträge auf Arbeitszeitkorrektur: Mit Korrektur erstellen beantragen Sie eine Korrektur der Arbeitszeit, z. B. „+01:45“ für vergessene Arbeitszeit oder „-00:30“. Eine Korrektur hat einen Titel, eine Beschreibung und einen Status (Angefragt, Akzeptiert, Abgewiesen). Wer Anträge stellen und annehmen darf, legen die [Zugriffsrechte der Abteilung](#zugriffsrechte-der-abteilung) fest. Summe Akzeptierte Arbeitszeitkorrekturen zeigt die Summe der akzeptierten Korrekturen.
- Gesamt Arbeitszeit ergibt sich aus Arbeitszeit (Ist) und den akzeptierten Korrekturen.
- Arbeitszeit-Saldo Vortag und Arbeitszeit-Saldo zeigen den laufenden Saldo aus Soll- und Gesamt-Arbeitszeit.
- Anmerkung des Systems enthält Hinweise, z. B. Urlaub oder Krankheit – so ist erkennbar, warum ein Tag ohne Ist-Zeit eine Gesamt Arbeitszeit hat. In Anmerkung halten Sie eigene Hinweise fest.
- Fehler bei der Berechnung ist gesetzt, wenn die Berechnung nicht vollständig möglich war oder Unstimmigkeiten gefunden wurden, z. B. überschneidende Arbeitszeiten. Den Grund finden Sie unter Anmerkung des Systems.
- Ist Abgerechnet zeigt, ob der Monat bereits abgerechnet ist. Dann kann der Bericht nicht mehr geändert werden.

Speichern Sie Ihre Änderungen mit OK; die Gesamt Arbeitszeit wird dabei neu berechnet.

!!! note "Anmerkung"
    Auch ohne erfasste Arbeitszeiten gibt es für jeden Tag einen Bericht. Er enthält dann nur Abwesenheiten, Feiertage und die Soll-Arbeitszeit.

## Monatliche Arbeitszeitberichte { data-ctx="/HumanResources/MainScreen/MonthlyWTReport" }

Im Modul Monatliche Arbeitszeitberichte werden die Tagesberichte je Monat und Person zusammengefasst. Die Berechnung erfolgt mit den Tagesberichten bzw. mit Berechnen alle Berichte.

In der Liste sehen Sie z. B. Vormonats Saldo Arbeitszeit, Arbeitszeit (Ist), Arbeitszeit (Soll), Gesamt Saldo Arbeitszeit und ob der Monat abgerechnet ist.

<!-- SCREENSHOT -->
![Abbildung: Übersicht Monatliche Arbeitszeitberichte]({{ img_url_desktop }}HumanResources/19_humanresources_montasarbeitszeitberichte_liste_light.png#only-light){.desktop-img}
![Abbildung: Übersicht Monatliche Arbeitszeitberichte]({{ img_url_desktop }}HumanResources/19_humanresources_montasarbeitszeitberichte_liste_dark.png#only-dark){.desktop-img}
![Abbildung: Übersicht Monatliche Arbeitszeitberichte]({{ img_url_tablet }}HumanResources/19_humanresources_montasarbeitszeitberichte_liste_light.png#only-light){.tablet-img}
![Abbildung: Übersicht Monatliche Arbeitszeitberichte]({{ img_url_tablet }}HumanResources/19_humanresources_montasarbeitszeitberichte_liste_dark.png#only-dark){.tablet-img}
![Abbildung: Übersicht Monatliche Arbeitszeitberichte]({{ img_url_mobile }}HumanResources/19_humanresources_montasarbeitszeitberichte_liste_light.png#only-light){.mobile-img}
![Abbildung: Übersicht Monatliche Arbeitszeitberichte]({{ img_url_mobile }}HumanResources/19_humanresources_montasarbeitszeitberichte_liste_dark.png#only-dark){.mobile-img}

<a id="ctx:HumanResources.EditDialog.MonthlyWTReport"></a>
Öffnen Sie einen Bericht mit Monatlicher Arbeitszeitbericht bearbeiten oder per Doppelklick.

<!-- SCREENSHOT -->
![Abbildung: Monatlicher Arbeitszeitbericht bearbeiten]({{ img_url_desktop }}HumanResources/20_humanresources_montasarbeitszeitberichte_dialog_light.png#only-light){.desktop-img}
![Abbildung: Monatlicher Arbeitszeitbericht bearbeiten]({{ img_url_desktop }}HumanResources/20_humanresources_montasarbeitszeitberichte_dialog_dark.png#only-dark){.desktop-img}
![Abbildung: Monatlicher Arbeitszeitbericht bearbeiten]({{ img_url_tablet }}HumanResources/20_humanresources_montasarbeitszeitberichte_dialog_light.png#only-light){.tablet-img}
![Abbildung: Monatlicher Arbeitszeitbericht bearbeiten]({{ img_url_tablet }}HumanResources/20_humanresources_montasarbeitszeitberichte_dialog_dark.png#only-dark){.tablet-img}
![Abbildung: Monatlicher Arbeitszeitbericht bearbeiten]({{ img_url_mobile }}HumanResources/20_humanresources_montasarbeitszeitberichte_dialog_light.png#only-light){.mobile-img}
![Abbildung: Monatlicher Arbeitszeitbericht bearbeiten]({{ img_url_mobile }}HumanResources/20_humanresources_montasarbeitszeitberichte_dialog_dark.png#only-dark){.mobile-img}

- Mitarbeitende und Monat.
- Tägliche Arbeitszeitberichte listet die Tagesberichte des Monats auf. Mit Täglicher Arbeitszeitbericht bearbeiten öffnen Sie den markierten Tag.
- Vormonats Saldo Arbeitszeit ist der Gesamt Saldo Arbeitszeit des Vormonats.
- Arbeitszeit (Ist) ist die Summe der Gesamt Arbeitszeit, Arbeitszeit (Soll) die Summe der Soll-Arbeitszeit einschließlich Korrekturen aller Tage des Monats.
- Anträge auf Arbeitszeitkorrektur für den ganzen Monat stellen Sie wie im Tagesbericht mit Korrektur erstellen.
- Gesamt Saldo Arbeitszeit ergibt sich aus Vormonats Saldo, Ist, Soll und den akzeptierten Korrekturen.

Mit Neuberechnung berechnen Sie den Bericht im geöffneten Dialog neu.

### Monat abrechnen

!!! info "Wichtig"
    Setzen Sie Ist Abgerechnet erst, wenn der Monat vollständig bearbeitet ist, z. B. wenn die Daten an die Lohnbuchhaltung gehen.

Mit Ist Abgerechnet und OK schließen Sie den Monat ab:

- Monate werden der Reihe nach abgerechnet: Ein Monat kann nur abgerechnet werden, wenn der Vormonat abgerechnet ist.
- Die Tagesberichte des Monats und der Monatsbericht selbst können danach nicht mehr geändert werden; erfasste Arbeitszeiten werden mit dem Bericht verknüpft.
- Die Arbeitszeit der Verträge in diesem Zeitraum ist gesperrt (siehe [Verträge mit abgerechneten Monaten](#vertrage-mit-abgerechneten-monaten)), ebenso die betroffenen Versionen gemeinsamer Arbeitszeitschemata.

Die Abrechnung lässt sich in umgekehrter Reihenfolge wieder aufheben: Entfernen Sie Ist Abgerechnet, solange der Folgemonat nicht abgerechnet ist.

### Export

Mit Monatlicher Arbeitszeitbericht exportieren erhalten Sie ein Monatsprotokoll der Person als Tabelle (ODS), wahlweise mit den Kommen- und Gehen-Zeiten.

!!! note "Anmerkung"
    In der Spalte Bemerkung des Exports steht der Name der Lohnart (siehe [Lohnarten](#lohnarten)), bei Abwesenheiten also der Name der Lohnart, die dem Abwesenheitsgrund zugeordnet ist (siehe [Abwesenheitsgründe](#abwesenheitsgrunde)). Soll dort der Abwesenheitsgrund stehen, legen Sie eine Lohnart mit diesem Namen an und ordnen sie dem Grund zu – z. B. um Krank, Kind krank oder Sonderurlaub zu unterscheiden.

## Arbeitszeiterfassung

HumanResources kann ohne Arbeitszeiterfassung genutzt werden; die Arbeitszeitberichte bleiben dann ohne Ist-Zeiten. Erfasst werden kann die Arbeitszeit über die Stempeluhr der Oberfläche, über Stundenzettel der Zeiterfassung oder über Terminals.

### Stempeluhr

Haben Sie einen Datensatz als Mitarbeitende mit einem Erfassungsgerät für Arbeitszeit (siehe [Mitarbeitende hinzufügen](#mitarbeitende-hinzufugen)), finden Sie oben in der Menüleiste die Stempeluhr.

<!-- SCREENSHOT -->
![Abbildung: Stempeluhr]({{ img_url_desktop }}HumanResources/29_humanresources_stempeluhr_light.png#only-light){.desktop-img}
![Abbildung: Stempeluhr]({{ img_url_desktop }}HumanResources/29_humanresources_stempeluhr_dark.png#only-dark){.desktop-img}
![Abbildung: Stempeluhr]({{ img_url_tablet }}HumanResources/29_humanresources_stempeluhr_light.png#only-light){.tablet-img}
![Abbildung: Stempeluhr]({{ img_url_tablet }}HumanResources/29_humanresources_stempeluhr_dark.png#only-dark){.tablet-img}
![Abbildung: Stempeluhr]({{ img_url_mobile }}HumanResources/29_humanresources_stempeluhr_light.png#only-light){.mobile-img}
![Abbildung: Stempeluhr]({{ img_url_mobile }}HumanResources/29_humanresources_stempeluhr_dark.png#only-dark){.mobile-img}

- Einstempeln und Ausstempeln beginnen bzw. beenden die Arbeitszeit.
- Mit Abwesenheit stempeln Sie sich mit einem Abwesenheitsgrund aus, für den Buchung erlauben gesetzt ist, z. B. Pause oder Arztbesuch.
- Unter Projektzeit starten, pausieren und beenden Sie Zeiten auf Zeitkonten; daraus entstehen Stundenzettel der Zeiterfassung.
- Info zeigt Ihren aktuellen Status.

Aus den Stempelzeiten werden Stundenzettel auf dem Zeitkonto für die Arbeitszeit erzeugt, die in die Tagesberichte eingehen.

### Arbeitszeiterfassung mit Stundenzetteln

Mitarbeitende können ihre Zeiten auch als Stundenzettel in der Anwendung [Zeiterfassung](la_Timetracker.md) erfassen (siehe [Zeiterfassung – Stundenzettel hinzufügen](la_Timetracker.md/#stundenzettel-hinzufugen)). Für die reine Arbeitszeiterfassung brauchen Sie nur einen Teil der dort beschriebenen Angaben; abrechnungsrelevante Angaben für Projekte können entfallen.

HumanResources übernimmt diese Daten in die [Tägliche Arbeitszeitberichte](#tagliche-arbeitszeitberichte) und [Monatliche Arbeitszeitberichte](#monatliche-arbeitszeitberichte).

### Arbeitszeiterfassung mit DataFox

Die DataFox-Terminals werden über die Anwendung [DFCom](xa_DFCom.md) verschlüsselt über das Internet angebunden. So ist das Ein- und Ausstempeln im Büro am Terminal möglich. Fällt die Internetverbindung aus, arbeiten die Terminals weiter und übertragen die Zeiten, sobald die Verbindung wieder steht. Einen zentralen Controller gibt es nicht, {{ branding.title }} bindet die Terminals über DFCom direkt an – ähnlich wie im Internet of Things (IoT).

- Die Zeitstempel sind nach wenigen Sekunden in {{ branding.title }} sichtbar.
- Das Terminal zeigt Name, Ausweisnummer und Zeit-Saldo der Person.
- {{ branding.title }} zeigt die gestempelten Zeiten übersichtlich in der Zeiterfassung.

## Umsatzanalyse { data-ctx="/HumanResources/MainScreen/RevenueAnalysis" }

Mit der Funktion Umsatzanalyse zeigt das gleichnamige Modul für einen Zeitraum je Person das Umsatzziel (aus dem Jährlichen Umsatzziel des Vertrags), den erfassten und den abgerechneten Umsatz sowie Soll- und erfasste Arbeitszeit, jeweils absolut und in Prozent. Mit Export laden Sie die Daten herunter.

<!--Weiterbildungen-->
<!--Zertifikate-->
<!--Schulungen-->
## Qualifikationen

Mit der Funktion Qualifikationen halten Sie nach, welche Qualifikationen, Zertifikate und Schulungen Mitarbeitende haben und wann sie ablaufen, z. B. Ersthelfer-Ausbildung, Staplerschein oder Präventionsschulung. Die Qualifikationen pflegen Sie in Katalogen, den Personen ordnen Sie sie als Nachweise zu. Läuft ein Nachweis ab, erinnert {{ branding.title }} rechtzeitig per E-Mail.

Ist zusätzlich die Funktion Qualifikationen von Kontakten aktiviert, können Sie Qualifikationen auch Kontakten des Adressbuchs zuordnen, z. B. Freiberufler*innen oder Ehrenamtlichen, die keine Mitarbeitenden sind. Beide Funktionen schaltet der Betrieb Ihrer Installation (siehe [Administration – HumanResources](oa_Admin.md/#humanresources)).

Links unter Module finden Sie den Bereich Qualifikationen mit den Modulen [Katalog](#qualifikationskatalog) und [Nachweise](#nachweise).

### Qualifikationskatalog { data-ctx="/HumanResources/MainScreen/Qualification" }

Die Qualifikationen liegen in Katalogen. Bei der Installation wird der gemeinsame Katalog Qualifications angelegt, weitere Kataloge legen Sie in der Baumansicht links an. Über die Zugriffsrechte eines Katalogs steuern Sie, wer seine Qualifikationen und die Nachweise dazu sehen und bearbeiten darf. So können Sie z. B. die Präventionsschulung in einen Katalog legen, den auch Ehrenamtliche sehen, und andere Qualifikationen in einen Katalog nur für die Personalabteilung.

<a id="ctx:HumanResources.EditDialog.Qualification"></a>
Mit Qualifikation hinzufügen legen Sie eine Qualifikation an:

- Name und Abkürzung der Qualifikation, Beschreibung, URL (z. B. zu Unterlagen oder zum Anbieter) und Aussteller.
- Gültigkeit (Monate): wie lange ein Nachweis gültig ist. Beim Nachweis wird daraus Gültig bis vorbelegt. Leer bedeutet unbefristet.
- Erinnerung (Tage vor Ablauf): wie viele Tage vor dem Ablauf erinnert wird und ab wann ein Nachweis als „läuft bald ab“ gilt. Vorgegeben sind 60 Tage.
- Kontakten zuordenbar: die Qualifikation darf auch Kontakten zugeordnet werden (nur mit der Funktion Qualifikationen von Kontakten).
- Inhaber*in erinnern: die Person, der die Qualifikation zugeordnet ist, wird ebenfalls an den Ablauf erinnert. Schalten Sie das aus, wenn nur die Verantwortlichen erinnert werden sollen.
- Verantwortliche: Benutzer*innen und Gruppen, die an ablaufende Nachweise erinnert werden, z. B. die Themenverantwortlichen für Arbeitssicherheit.

Kategorien wie Pflichtschulung oder Sprachkenntnisse vergeben Sie als Tags. Eine Qualifikation, die noch Personen zugeordnet ist, können Sie nicht löschen.

### Nachweise { data-ctx="/HumanResources/MainScreen/QualificationAssignment" }

Das Modul Nachweise zeigt die Qualifikationen aller Personen, die Sie sehen dürfen. Über die Filterleiste suchen Sie z. B. nach Qualifikation, Status oder Gültigkeit, die Favoriten Bald ablaufende Qualifikationen und Abgelaufene Qualifikationen zeigen, wo Handlungsbedarf besteht. In der Spalte Gültig bis sind abgelaufene Nachweise rot und bald ablaufende orange markiert.

<a id="ctx:HumanResources.EditDialog.QualificationAssignment"></a>
Im Dialog eines Nachweises legen Sie fest:

- Qualifikation aus dem Katalog.
- Art des/der Inhaber*in und Inhaber*in: Mitarbeitende oder – mit der Funktion Qualifikationen von Kontakten – ein Kontakt. Gehört der Kontakt zu Mitarbeitenden, ordnen Sie die Qualifikation den Mitarbeitenden zu.
- Status: Angegeben (von der Person angegeben, noch nicht belegt), Geplant, In Arbeit, Erworben, Abgelöst (durch einen neueren Nachweis) oder Widerrufen.
- Erworben am und Gültig bis: Gültig bis wird aus Erworben am und der Gültigkeit der Qualifikation vorbelegt, Sie können es ändern. Leer bedeutet unbefristet.
- Zertifikatsnummer, Aussteller, Kosten und Stunden der Schulung.
- Vorgänger: der vorherige Nachweis, wenn eine Qualifikation erneuert wurde. Setzen Sie den Status des alten Nachweises auf Abgelöst, damit er nicht mehr als abgelaufen erscheint.

Das Zertifikat selbst legen Sie als Anhang ab.

Die Gültigkeit eines Nachweises ergibt sich aus Gültig bis: gültig, läuft bald ab (innerhalb der Erinnerungstage der Qualifikation) oder abgelaufen. Abgelöste und widerrufene Nachweise zählen nicht.

#### Qualifikationen der Mitarbeitenden und Kontakte { data-ctx="/HumanResources/EditDialog/Employee/QualificationsGrid" }

Im Dialog der Mitarbeitenden zeigt der Reiter Qualifikationen die Nachweise der Person, dort legen Sie auch neue an. Mit der Funktion Qualifikationen von Kontakten gibt es diesen Reiter auch im Kontaktdialog des Adressbuchs.

<a id="ctx:Addressbook.EditDialog.Contact.QualificationsGrid"></a>

#### Zugriffsrechte

Für einen Nachweis brauchen Sie Rechte auf beiden Seiten:

| | Sehen | Bearbeiten |
|---|---|---|
| Katalog der Qualifikation | Lesen | Bearbeiten |
| Mitarbeitende | Basisdaten von Mitarbeitenden sehen (oder Eigene Daten sehen für die eigenen Nachweise) | Mitarbeitende bearbeiten |
| Kontakt | Lesen im Adressbuch des Kontakts | Bearbeiten im Adressbuch des Kontakts |

Die Rechte für Mitarbeitende kommen aus den [Zugriffsrechten der Abteilung](#zugriffsrechte-der-abteilung), das Anwendungsrecht Alle Mitarbeitenden verwalten gilt für alle Mitarbeitenden. Mit dem Recht Eigene Daten sehen haben Mitarbeitende Zugriff auf ihre eigenen Nachweise – aus den Katalogen, die sie lesen dürfen.

#### Erinnerungen

Einmal täglich prüft {{ branding.title }} die Nachweise und erinnert per E-Mail, sobald ein Nachweis bald abläuft – einmal je Ablaufdatum. Erinnert werden:

- die Inhaber*in, wenn Inhaber*in erinnern an der Qualifikation aktiviert ist und die Person ein Benutzerkonto hat,
- die Verantwortlichen der Qualifikation,
- wenn die Qualifikation keine Verantwortlichen hat: bei Mitarbeitenden die Vorgesetzte bzw. der Vorgesetzte, bei Kontakten die Erinnerungsgruppe aus den Einstellungen der Anwendung (siehe [Administration – HumanResources](oa_Admin.md/#humanresources)).

Ändern Sie Gültig bis, z. B. nach einer Verlängerung, wird zum neuen Ablaufdatum wieder erinnert.
