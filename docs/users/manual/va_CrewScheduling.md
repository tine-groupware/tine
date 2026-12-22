# Dienstplanung
## Einleitung { data-ctx="/CrewScheduling" }

Mit der Dienstplanung legen Sie fest, wer bei welchem Termin welchen Dienst übernimmt – zum Beispiel Schichtleitung, Einlass oder Bar bei den Veranstaltungen eines Clubs. Die Dienste heißen in {{ branding.title }} *Dienstplanungsrollen*. Sie ziehen die Teilnehmenden einfach per Drag and Drop in die Rollen der Termine; beim Speichern werden sie mit ihrer Rolle als Teilnehmende in die Termine eingetragen.

Mit *Umfragen* fragen Sie vorher ab, wer an welchen Terminen kann. Die Antworten sehen Sie anschließend direkt bei der Planung.

<!-- SCREENSHOT -->
![Abbildung: Die Dienstplanung]({{ img_url_desktop }}Dienstplanung/1_dienstplanung_overview_light.png#only-light){.desktop-img}
![Abbildung: Die Dienstplanung]({{ img_url_desktop }}Dienstplanung/1_dienstplanung_overview_dark.png#only-dark){.desktop-img}
![Abbildung: Die Dienstplanung]({{ img_url_tablet }}Dienstplanung/1_dienstplanung_overview_light.png#only-light){.tablet-img}
![Abbildung: Die Dienstplanung]({{ img_url_tablet }}Dienstplanung/1_dienstplanung_overview_dark.png#only-dark){.tablet-img}
![Abbildung: Die Dienstplanung]({{ img_url_mobile }}Dienstplanung/1_dienstplanung_overview_light.png#only-light){.mobile-img}
![Abbildung: Die Dienstplanung]({{ img_url_mobile }}Dienstplanung/1_dienstplanung_overview_dark.png#only-dark){.mobile-img}

Die Ansicht besteht aus drei Bereichen:

* **Links oben** wählen Sie den Zeitraum und finden die Aktionen (Neu laden, Filter, Umfragen, Export, Automatische Planung) sowie *Abbrechen* und *Ok* zum Verwerfen bzw. Speichern Ihrer Planung.
* **Oben** stehen die Teilnehmenden, die eingeplant werden können, als sogenannte *Tokens*.
* **Darunter** stehen die Termine des Zeitraums, je Termin eine Zeile, mit einer Spalte je Dienstplanungsrolle.

## Einrichtung

Damit Termine und Personen in der Dienstplanung erscheinen, sind einige Einstellungen nötig. Diese nehmen in der Regel Administrator*innen vor.

### Dienstplanungsrollen { #rollen }

Die Dienstplanungsrollen verwalten Sie unter *Stammdaten* → *Applikationsdaten* → *Dienstplanung* → *Dienstplanungs Rollen*.

<!-- SCREENSHOT -->
![Abbildung: Eine Dienstplanungsrolle]({{ img_url_desktop }}Dienstplanung/10_dienstplanung_rolle_light.png#only-light){.desktop-img}
![Abbildung: Eine Dienstplanungsrolle]({{ img_url_desktop }}Dienstplanung/10_dienstplanung_rolle_dark.png#only-dark){.desktop-img}
![Abbildung: Eine Dienstplanungsrolle]({{ img_url_tablet }}Dienstplanung/10_dienstplanung_rolle_light.png#only-light){.tablet-img}
![Abbildung: Eine Dienstplanungsrolle]({{ img_url_tablet }}Dienstplanung/10_dienstplanung_rolle_dark.png#only-dark){.tablet-img}
![Abbildung: Eine Dienstplanungsrolle]({{ img_url_mobile }}Dienstplanung/10_dienstplanung_rolle_light.png#only-light){.mobile-img}
![Abbildung: Eine Dienstplanungsrolle]({{ img_url_mobile }}Dienstplanung/10_dienstplanung_rolle_dark.png#only-dark){.mobile-img}

* **Schlüssel, Name, Farbe, Sortierreihenfolge:** Der Schlüssel ist das Kürzel der Rolle (z. B. *BAR*). Er erscheint mit der Farbe in den Tokens und im Spaltenkopf der Dienstplanung; die Sortierreihenfolge bestimmt die Reihenfolge der Spalten.
* **Standardmäßige minimale Teilnehmerrollen Anzahl:** Wie viele Personen diese Rolle bei einem Termin standardmäßig besetzen.
* **Aktion bei Unterschreitung / Aktion bei Überschreitung:** Was passiert, wenn bei einem Termin zu wenige bzw. zu viele Personen diese Rolle haben:
    * *Keine:* Die Abweichung ist erlaubt.
    * *Verboten:* Der Termin darf so nicht stattfinden. Er wird mit Ablauf der Vorlaufzeit automatisch abgesagt, wenn bis dahin nicht genug Personen eingeplant sind.
    * *Termin vorläufig:* Der Status des Termins steht auf *Vorläufig*, solange die Anzahl abweicht.
* **Vorlaufzeit:** Anzahl der Tage vor dem Termin, ab denen die Aktionen endgültig angewendet werden (automatische Absage). Bei einer Absage werden die Teilnehmenden automatisch informiert.
* **Erforderliche Teilnehmer-Gruppen für diese Rolle:** Nur Mitglieder dieser Gruppen dürfen die Rolle übernehmen. Mit *Verhalten der erforderlichen Gruppen* legen Sie fest, ob eine Person in *einer* oder in *allen* dieser Gruppen sein muss.
* **Zugriffsrechte (Reiter):** Wer für diese Rolle *Umfragen verwalten*, *E-Mails versenden* und *Teilnehmer\*innen zufügen* (also in der Dienstplanung einplanen) darf.

!!! note "Termine mit automatischer Aktion"
    Sobald für eine Rolle eine Aktion wie *Verboten* oder *Termin vorläufig* greift, verwaltet die Dienstplanung den Status des Termins. Er lässt sich dann nicht mehr von Hand setzen. Soll ein solcher Termin trotzdem stattfinden, ändern Sie zuerst die Aktion in der Dienstplanungskonfiguration des Termins (siehe unten).

### Terminarten

Nur Termine mit einer *Terminart*, die Dienstplanungsrollen benötigt, erscheinen in der Dienstplanung. Die Terminarten verwalten Sie unter *Stammdaten* → *Applikationsdaten* → *Kalender* → *Terminarten*.

Unter *Dienstplanungsrollen Konfigurationen* legen Sie fest, welche Rollen eine Terminart benötigt, zum Beispiel für ein *Konzert* Schichtleitung, Einlass, Bar, Garderobe, Technik, Abendkasse und Stagehands. Je Rolle können Sie die Anzahl der benötigten Personen, die Aktionen und die erforderlichen Gruppen abweichend von der Rolle einstellen; leere Felder übernehmen die Einstellungen der Rolle. Zusätzlich gibt es:

* **Andere Terminarten?** Was gilt, wenn ein Termin mehrere Terminarten hat, die dieselbe Rolle fordern: Die Rolle *muss*, *darf* oder *darf nicht* mit derselben Person besetzt werden.
* **Andere Rollen zulassen?** Ob eine Person mit dieser Rolle im selben Termin noch weitere Rollen übernehmen darf.

<!-- SCREENSHOT -->
![Abbildung: Eine Terminart mit ihren Dienstplanungsrollen]({{ img_url_desktop }}Dienstplanung/11_dienstplanung_terminart_light.png#only-light){.desktop-img}
![Abbildung: Eine Terminart mit ihren Dienstplanungsrollen]({{ img_url_desktop }}Dienstplanung/11_dienstplanung_terminart_dark.png#only-dark){.desktop-img}
![Abbildung: Eine Terminart mit ihren Dienstplanungsrollen]({{ img_url_tablet }}Dienstplanung/11_dienstplanung_terminart_light.png#only-light){.tablet-img}
![Abbildung: Eine Terminart mit ihren Dienstplanungsrollen]({{ img_url_tablet }}Dienstplanung/11_dienstplanung_terminart_dark.png#only-dark){.tablet-img}
![Abbildung: Eine Terminart mit ihren Dienstplanungsrollen]({{ img_url_mobile }}Dienstplanung/11_dienstplanung_terminart_light.png#only-light){.mobile-img}
![Abbildung: Eine Terminart mit ihren Dienstplanungsrollen]({{ img_url_mobile }}Dienstplanung/11_dienstplanung_terminart_dark.png#only-dark){.mobile-img}

### Termine

Im Termin (Anwendung Kalender) wählen Sie die **Terminarten** und gegebenenfalls den **Standort** aus. In der Liste der Teilnehmenden zeigt die Spalte *Dienstplanungs Rollen*, welche Rolle eine Person im Termin hat; ein Warnsymbol weist auf eine Regel hin, gegen die die Zuordnung verstößt.

<!-- SCREENSHOT -->
![Abbildung: Ein Termin mit Terminart, Standort und den Rollen der Teilnehmenden]({{ img_url_desktop }}Dienstplanung/4_dienstplanung_terminarten_light.png#only-light){.desktop-img}
![Abbildung: Ein Termin mit Terminart, Standort und den Rollen der Teilnehmenden]({{ img_url_desktop }}Dienstplanung/4_dienstplanung_terminarten_dark.png#only-dark){.desktop-img}
![Abbildung: Ein Termin mit Terminart, Standort und den Rollen der Teilnehmenden]({{ img_url_tablet }}Dienstplanung/4_dienstplanung_terminarten_light.png#only-light){.tablet-img}
![Abbildung: Ein Termin mit Terminart, Standort und den Rollen der Teilnehmenden]({{ img_url_tablet }}Dienstplanung/4_dienstplanung_terminarten_dark.png#only-dark){.tablet-img}
![Abbildung: Ein Termin mit Terminart, Standort und den Rollen der Teilnehmenden]({{ img_url_mobile }}Dienstplanung/4_dienstplanung_terminarten_light.png#only-light){.mobile-img}
![Abbildung: Ein Termin mit Terminart, Standort und den Rollen der Teilnehmenden]({{ img_url_mobile }}Dienstplanung/4_dienstplanung_terminarten_dark.png#only-dark){.mobile-img}

Hat der Termin eine Terminart der Dienstplanung, erscheint der Reiter **Dienstplanung** mit der *Dienstplanungskonfiguration* dieses Termins: alle Rollen, die seine Terminarten benötigen, mit Anzahl und Aktionen. Hier können Sie für diesen einen Termin abweichen – weitere Rollen hinzufügen, die Anzahl ändern oder die Aktionen anpassen. Nur die erforderlichen Gruppen lassen sich hier nicht ändern. Maßgeblich für die Planung ist immer die Konfiguration am Termin.

<!-- SCREENSHOT -->
![Abbildung: Der Reiter Dienstplanung eines Termins]({{ img_url_desktop }}Dienstplanung/5_dienstplanung_termineinstellungen_dienstplanungsreiter_light.png#only-light){.desktop-img}
![Abbildung: Der Reiter Dienstplanung eines Termins]({{ img_url_desktop }}Dienstplanung/5_dienstplanung_termineinstellungen_dienstplanungsreiter_dark.png#only-dark){.desktop-img}
![Abbildung: Der Reiter Dienstplanung eines Termins]({{ img_url_tablet }}Dienstplanung/5_dienstplanung_termineinstellungen_dienstplanungsreiter_light.png#only-light){.tablet-img}
![Abbildung: Der Reiter Dienstplanung eines Termins]({{ img_url_tablet }}Dienstplanung/5_dienstplanung_termineinstellungen_dienstplanungsreiter_dark.png#only-dark){.tablet-img}
![Abbildung: Der Reiter Dienstplanung eines Termins]({{ img_url_mobile }}Dienstplanung/5_dienstplanung_termineinstellungen_dienstplanungsreiter_light.png#only-light){.mobile-img}
![Abbildung: Der Reiter Dienstplanung eines Termins]({{ img_url_mobile }}Dienstplanung/5_dienstplanung_termineinstellungen_dienstplanungsreiter_dark.png#only-dark){.mobile-img}

### Personen

In der Dienstplanung erscheinen alle Kontakte, die mindestens eine Dienstplanungsrolle übernehmen können, also Mitglied der dafür erforderlichen Gruppen sind. Im Kontakt (Anwendung Adressbuch) stellen Sie außerdem ein:

* **Standorte** (Reiter *Kontakt*): An welchen Standorten die Person eingesetzt werden darf. Ohne Standort darf sie überall eingesetzt werden. Umgekehrt gelten für einen Termin ohne Standort keine Standort-Bedingungen.
* **Lieblings Tag** (Reiter *Dienstplanung*): An welchen Wochentagen die Person verfügbar ist. Ohne Auswahl ist sie an allen Tagen verfügbar.
* **Lieblings Partner** (Reiter *Dienstplanung*): Mit wem die Person gerne zusammen eingeplant wird.

<!-- SCREENSHOT -->
![Abbildung: Lieblings-Tage und Lieblings-Partner eines Kontakts]({{ img_url_desktop }}Dienstplanung/12_dienstplanung_kontakt_light.png#only-light){.desktop-img}
![Abbildung: Lieblings-Tage und Lieblings-Partner eines Kontakts]({{ img_url_desktop }}Dienstplanung/12_dienstplanung_kontakt_dark.png#only-dark){.desktop-img}
![Abbildung: Lieblings-Tage und Lieblings-Partner eines Kontakts]({{ img_url_tablet }}Dienstplanung/12_dienstplanung_kontakt_light.png#only-light){.tablet-img}
![Abbildung: Lieblings-Tage und Lieblings-Partner eines Kontakts]({{ img_url_tablet }}Dienstplanung/12_dienstplanung_kontakt_dark.png#only-dark){.tablet-img}
![Abbildung: Lieblings-Tage und Lieblings-Partner eines Kontakts]({{ img_url_mobile }}Dienstplanung/12_dienstplanung_kontakt_light.png#only-light){.mobile-img}
![Abbildung: Lieblings-Tage und Lieblings-Partner eines Kontakts]({{ img_url_mobile }}Dienstplanung/12_dienstplanung_kontakt_dark.png#only-dark){.mobile-img}

## Die Dienstplanung { data-ctx="/CrewScheduling/MainScreen" }

### Zeitraum, Filter und Aktionen { #zeitraum data-ctx="/CrewScheduling/MainScreen/ConfigSection" }

Links oben wählen Sie den **Zeitraum**, dessen Termine Sie planen möchten: *Tag*, *Woche*, *Monat*, *Quartal*, *Halbjahr*, *Jahr* oder *Von - Bis*. Bei *Von - Bis* wählen Sie den ersten und den letzten Tag in zwei Kalendern. Mit den Pfeilen blättern Sie zum vorherigen bzw. nächsten Zeitraum; ein *Von - Bis*-Zeitraum verschiebt sich dabei um seine Anzahl an Tagen. Die Dienstplanung startet mit dem Zeitraum, den Sie zuletzt angezeigt haben.

<!-- SCREENSHOT -->
![Abbildung: Die Zeiträume der Dienstplanung]({{ img_url_desktop }}Dienstplanung/7_dienstplanung_zeitraum_light.png#only-light){.desktop-img}
![Abbildung: Die Zeiträume der Dienstplanung]({{ img_url_desktop }}Dienstplanung/7_dienstplanung_zeitraum_dark.png#only-dark){.desktop-img}
![Abbildung: Die Zeiträume der Dienstplanung]({{ img_url_tablet }}Dienstplanung/7_dienstplanung_zeitraum_light.png#only-light){.tablet-img}
![Abbildung: Die Zeiträume der Dienstplanung]({{ img_url_tablet }}Dienstplanung/7_dienstplanung_zeitraum_dark.png#only-dark){.tablet-img}
![Abbildung: Die Zeiträume der Dienstplanung]({{ img_url_mobile }}Dienstplanung/7_dienstplanung_zeitraum_light.png#only-light){.mobile-img}
![Abbildung: Die Zeiträume der Dienstplanung]({{ img_url_mobile }}Dienstplanung/7_dienstplanung_zeitraum_dark.png#only-dark){.mobile-img}

* **Filter:** Schränkt die Termine weiter ein, zum Beispiel auf bestimmte Standorte oder Terminarten. Das ist hilfreich, wenn viele Termine im Zeitraum liegen.
* **Neu laden:** Lädt Termine und Teilnehmende neu. Ungespeicherte Änderungen gehen dabei verloren; {{ branding.title }} fragt vorher nach.
* **»** (je nach Breite der Leiste): enthält *Umfragen* sowie das Menü mit *Export* und *Automatische Planung*.

### Die Terminansicht { #terminansicht data-ctx="/CrewScheduling/MainScreen/EventMembersGrid" }

Jede Zeile ist ein Termin. In der ersten Spalte stehen Datum, Uhrzeit und Titel, dann folgt je Dienstplanungsrolle eine Spalte. Jedes Feld zeigt die eingeplanten Personen dieser Rolle und daneben die Anzahl der benötigten Personen; mit den kleinen Pfeilen an dieser Zahl ändern Sie die Anzahl direkt für diesen Termin. Der farbige Rahmen zeigt, ob die Anzahl stimmt:

* **Grün:** Die benötigte Anzahl ist erreicht.
* **Rot:** Es fehlen noch Personen.
* **Blau:** Es sind mehr Personen eingeplant als benötigt.

Ein Klick auf ein Feld wählt es aus, mit gedrückter Strg- bzw. Umschalt-Taste wählen Sie mehrere Felder. Ein Klick in die erste Spalte wählt alle Felder des Termins, ein Klick auf den Kopf einer Rollen-Spalte alle Felder dieser Rolle. Ein Klick auf den Kopf *Termin* wählt alle Felder aus bzw. hebt die Auswahl wieder auf. Mit einem Doppelklick in die erste Spalte öffnen Sie den Termin. Über das Symbol rechts oben in der Kopfzeile blenden Sie Rollen-Spalten aus und ein.

### Die Teilnehmenden { #teilnehmende data-ctx="/CrewScheduling/MainScreen/MemberSelection" }

Oben stehen die Personen, die Sie einplanen können, als Tokens. Ein Token besteht aus:

* einem Kreis mit der Zahl der Dienste, für die die Person im Zeitraum schon eingeplant ist,
* dem Namen (in den Feldern der Termine nur die Initialen),
* den Wochentagen, an denen die Person verfügbar ist,
* einem Herz, falls die Person Lieblingspartner hat,
* den Kürzeln der Rollen, die die Person übernehmen kann.

Über das Feld *Nach Namen filtern* suchen Sie nach Personen. Haben Sie Felder ausgewählt, zeigt die Leiste nur noch die Personen, die diese Felder übernehmen können:

<!-- SCREENSHOT -->
![Abbildung: Ein ausgewähltes Feld und die Personen, die es übernehmen können]({{ img_url_desktop }}Dienstplanung/2_dienstplanung_filter_light.png#only-light){.desktop-img}
![Abbildung: Ein ausgewähltes Feld und die Personen, die es übernehmen können]({{ img_url_desktop }}Dienstplanung/2_dienstplanung_filter_dark.png#only-dark){.desktop-img}
![Abbildung: Ein ausgewähltes Feld und die Personen, die es übernehmen können]({{ img_url_tablet }}Dienstplanung/2_dienstplanung_filter_light.png#only-light){.tablet-img}
![Abbildung: Ein ausgewähltes Feld und die Personen, die es übernehmen können]({{ img_url_tablet }}Dienstplanung/2_dienstplanung_filter_dark.png#only-dark){.tablet-img}
![Abbildung: Ein ausgewähltes Feld und die Personen, die es übernehmen können]({{ img_url_mobile }}Dienstplanung/2_dienstplanung_filter_light.png#only-light){.mobile-img}
![Abbildung: Ein ausgewähltes Feld und die Personen, die es übernehmen können]({{ img_url_mobile }}Dienstplanung/2_dienstplanung_filter_dark.png#only-dark){.mobile-img}

Die Hintergrundfarbe eines Tokens zeigt, wie die Person in den [Umfragen](#umfragen) für die ausgewählten Felder (ohne Auswahl: für alle angezeigten Felder) geantwortet hat – anteilig, wenn es mehrere Felder sind:

* **Grün:** zugesagt
* **Gelb:** vorläufig
* **Rot:** abgesagt oder nicht möglich (z. B. falscher Wochentag, zur selben Zeit schon eingeplant, anderer Standort)
* **Grau:** noch keine Antwort

## Dienste planen

### Personen einplanen

Ziehen Sie ein Token mit der Maus in das Feld des gewünschten Termins und der Rolle. Während Sie ziehen, sind alle Felder ausgegraut, die die Person nicht übernehmen kann – etwa weil sie die Rolle nicht hat, an dem Wochentag nicht verfügbar ist, zur selben Zeit schon eingeplant ist, nicht am Standort eingesetzt werden darf oder in der Umfrage abgesagt hat. Die übrigen Felder sind in der Farbe ihrer Umfrage-Antwort hinterlegt.

<!-- SCREENSHOT -->
![Abbildung: Eine Person wird gezogen: die passenden Felder in der Farbe ihrer Umfrage-Antworten]({{ img_url_desktop }}Dienstplanung/13_dienstplanung_ziehen_light.png#only-light){.desktop-img}
![Abbildung: Eine Person wird gezogen: die passenden Felder in der Farbe ihrer Umfrage-Antworten]({{ img_url_desktop }}Dienstplanung/13_dienstplanung_ziehen_dark.png#only-dark){.desktop-img}
![Abbildung: Eine Person wird gezogen: die passenden Felder in der Farbe ihrer Umfrage-Antworten]({{ img_url_tablet }}Dienstplanung/13_dienstplanung_ziehen_light.png#only-light){.tablet-img}
![Abbildung: Eine Person wird gezogen: die passenden Felder in der Farbe ihrer Umfrage-Antworten]({{ img_url_tablet }}Dienstplanung/13_dienstplanung_ziehen_dark.png#only-dark){.tablet-img}
![Abbildung: Eine Person wird gezogen: die passenden Felder in der Farbe ihrer Umfrage-Antworten]({{ img_url_mobile }}Dienstplanung/13_dienstplanung_ziehen_light.png#only-light){.mobile-img}
![Abbildung: Eine Person wird gezogen: die passenden Felder in der Farbe ihrer Umfrage-Antworten]({{ img_url_mobile }}Dienstplanung/13_dienstplanung_ziehen_dark.png#only-dark){.mobile-img}

Ziehen Sie eine Person trotzdem in ein ausgegrautes Feld, nennt {{ branding.title }} die Regeln, gegen die das verstößt, und fragt, ob die Regeln befolgt werden sollen. Mit *Nein* wird die Person dennoch eingeplant. Benötigen mehrere Terminarten des Termins dieselbe Rolle, fragt {{ branding.title }}, welchen Dienst die Person übernimmt.

Hat eine Person **Lieblingspartner**, greifen Sie das Token am Herz-Symbol: Dann ziehen Sie die Lieblingspartner mit und planen alle gemeinsam ein. Bereits eingeplante Personen können Sie auch von einem Feld in ein anderes ziehen.

### Personen entfernen

Klicken Sie mit der rechten Maustaste auf eine eingeplante Person und wählen Sie *Teilnehmende entfernen*. Alternativ ziehen Sie die Person zurück in die Leiste der Teilnehmenden und bestätigen die Rückfrage.

### Speichern

Ihre Planung wird erst mit **Ok** gespeichert: Die Personen werden mit ihrer Rolle in die Termine eingetragen, ihr Teilnahmestatus ist *Zugesagt*. Mit **Abbrechen** oder **Neu laden** verwerfen Sie die ungespeicherten Änderungen.

### Automatische Planung

Über das Menü mit den weiteren Aktionen wählen Sie *Automatische Planung*. {{ branding.title }} füllt dann die ausgewählten Felder bzw. ohne Auswahl alle angezeigten Felder, in denen noch Personen fehlen. Dabei beginnt es mit den Diensten, die am schwersten zu besetzen sind, und bevorzugt Personen, die in der Umfrage zugesagt haben, sowie Personen, die bisher seltener eingeplant sind. Prüfen Sie das Ergebnis und speichern Sie es mit *Ok* – oder verwerfen Sie es mit *Abbrechen*.

### Export

Über *Export* im Menü mit den weiteren Aktionen erstellen Sie den Dienstplan des angezeigten Zeitraums als PDF oder Excel-Datei, jeweils auch in einer kompakten Form. Wählen Sie die Rollen, die der Export enthalten soll. Auf Wunsch sendet {{ branding.title }} den Export per E-Mail an die Mitglieder der Gruppen dieser Rollen.

<!-- SCREENSHOT -->
![Abbildung: Der Export der Dienstplanung]({{ img_url_desktop }}Dienstplanung/19_dienstplanung_export_light.png#only-light){.desktop-img}
![Abbildung: Der Export der Dienstplanung]({{ img_url_desktop }}Dienstplanung/19_dienstplanung_export_dark.png#only-dark){.desktop-img}
![Abbildung: Der Export der Dienstplanung]({{ img_url_tablet }}Dienstplanung/19_dienstplanung_export_light.png#only-light){.tablet-img}
![Abbildung: Der Export der Dienstplanung]({{ img_url_tablet }}Dienstplanung/19_dienstplanung_export_dark.png#only-dark){.tablet-img}
![Abbildung: Der Export der Dienstplanung]({{ img_url_mobile }}Dienstplanung/19_dienstplanung_export_light.png#only-light){.mobile-img}
![Abbildung: Der Export der Dienstplanung]({{ img_url_mobile }}Dienstplanung/19_dienstplanung_export_dark.png#only-dark){.mobile-img}

## Umfragen { #umfragen data-ctx="/CrewScheduling//Poll/Grid" }

Mit einer Umfrage fragen Sie die Personen einer Dienstplanungsrolle, an welchen Terminen eines Zeitraums sie können. Die Umfragen öffnen Sie über *Umfragen* in der Dienstplanung (je nach Breite der Leiste im Menü **»**). Die Liste zeigt je Umfrage die Rolle, den Zeitraum, die Beschreibung, die Frist und ob die Umfrage geschlossen ist.

<!-- SCREENSHOT -->
![Abbildung: Die Umfragen der Dienstplanungsrollen]({{ img_url_desktop }}Dienstplanung/14_dienstplanung_umfragen_light.png#only-light){.desktop-img}
![Abbildung: Die Umfragen der Dienstplanungsrollen]({{ img_url_desktop }}Dienstplanung/14_dienstplanung_umfragen_dark.png#only-dark){.desktop-img}
![Abbildung: Die Umfragen der Dienstplanungsrollen]({{ img_url_tablet }}Dienstplanung/14_dienstplanung_umfragen_light.png#only-light){.tablet-img}
![Abbildung: Die Umfragen der Dienstplanungsrollen]({{ img_url_tablet }}Dienstplanung/14_dienstplanung_umfragen_dark.png#only-dark){.tablet-img}
![Abbildung: Die Umfragen der Dienstplanungsrollen]({{ img_url_mobile }}Dienstplanung/14_dienstplanung_umfragen_light.png#only-light){.mobile-img}
![Abbildung: Die Umfragen der Dienstplanungsrollen]({{ img_url_mobile }}Dienstplanung/14_dienstplanung_umfragen_dark.png#only-dark){.mobile-img}

Umfragen verwalten darf, wer bei der Dienstplanungsrolle das Recht *Umfragen verwalten* hat.

### Eine Umfrage anlegen

Klicken Sie auf **Umfrage hinzufügen**. Haben Sie die Umfragen aus der Dienstplanung geöffnet, fragt {{ branding.title }}, ob die neue Umfrage den dort angezeigten Zeitraum sowie die Standorte und Terminarten aus dem Filter der Dienstplanung übernehmen soll, oder ob Sie eine leere Umfrage beginnen.

<!-- SCREENSHOT -->
![Abbildung: Eine neue Umfrage mit den Daten der Dienstplanung oder leer]({{ img_url_desktop }}Dienstplanung/15_dienstplanung_umfrage_hinzufuegen_light.png#only-light){.desktop-img}
![Abbildung: Eine neue Umfrage mit den Daten der Dienstplanung oder leer]({{ img_url_desktop }}Dienstplanung/15_dienstplanung_umfrage_hinzufuegen_dark.png#only-dark){.desktop-img}
![Abbildung: Eine neue Umfrage mit den Daten der Dienstplanung oder leer]({{ img_url_tablet }}Dienstplanung/15_dienstplanung_umfrage_hinzufuegen_light.png#only-light){.tablet-img}
![Abbildung: Eine neue Umfrage mit den Daten der Dienstplanung oder leer]({{ img_url_tablet }}Dienstplanung/15_dienstplanung_umfrage_hinzufuegen_dark.png#only-dark){.tablet-img}
![Abbildung: Eine neue Umfrage mit den Daten der Dienstplanung oder leer]({{ img_url_mobile }}Dienstplanung/15_dienstplanung_umfrage_hinzufuegen_light.png#only-light){.mobile-img}
![Abbildung: Eine neue Umfrage mit den Daten der Dienstplanung oder leer]({{ img_url_mobile }}Dienstplanung/15_dienstplanung_umfrage_hinzufuegen_dark.png#only-dark){.mobile-img}

### Die Einstellungen einer Umfrage { #umfrage data-ctx="/CrewScheduling/EditDialog/Poll" }

* **Dienstplanungs Rolle:** Die Rolle, nach der gefragt wird.
* **Von / Bis:** Die Termine in diesem Zeitraum sind Teil der Umfrage.
* **Frist:** Nach diesem Tag ist die Umfrage geschlossen; Antworten sind dann nicht mehr möglich.
* **Standorte / Terminarten:** Schränken die Termine der Umfrage ein. Ohne Standort gilt die Umfrage für alle Standorte.
* **Ist geschlossen:** Schließt die Umfrage vor Ablauf der Frist.
* **Teilnehmer\*innen:** Bei einer neuen Umfrage trägt {{ branding.title }} automatisch alle Personen ein, die die Rolle (bei den gewählten Standorten und Terminarten) übernehmen können. Die Liste zeigt auch, wann jemand geantwortet hat.
* **Beschreibung** (rechts): z. B. die Bitte an die Teilnehmenden, bis zur Frist zu antworten.

<!-- SCREENSHOT -->
![Abbildung: Eine Umfrage]({{ img_url_desktop }}Dienstplanung/16_dienstplanung_umfrage_light.png#only-light){.desktop-img}
![Abbildung: Eine Umfrage]({{ img_url_desktop }}Dienstplanung/16_dienstplanung_umfrage_dark.png#only-dark){.desktop-img}
![Abbildung: Eine Umfrage]({{ img_url_tablet }}Dienstplanung/16_dienstplanung_umfrage_light.png#only-light){.tablet-img}
![Abbildung: Eine Umfrage]({{ img_url_tablet }}Dienstplanung/16_dienstplanung_umfrage_dark.png#only-dark){.tablet-img}
![Abbildung: Eine Umfrage]({{ img_url_mobile }}Dienstplanung/16_dienstplanung_umfrage_light.png#only-light){.mobile-img}
![Abbildung: Eine Umfrage]({{ img_url_mobile }}Dienstplanung/16_dienstplanung_umfrage_dark.png#only-dark){.mobile-img}

### Weitere Aktionen einer Umfrage

Die Aktionen finden Sie in der Werkzeugleiste und im Kontextmenü (rechte Maustaste) einer Umfrage:

<!-- SCREENSHOT -->
![Abbildung: Das Kontextmenü einer Umfrage]({{ img_url_desktop }}Dienstplanung/17_dienstplanung_umfrage_kontextmenue_light.png#only-light){.desktop-img}
![Abbildung: Das Kontextmenü einer Umfrage]({{ img_url_desktop }}Dienstplanung/17_dienstplanung_umfrage_kontextmenue_dark.png#only-dark){.desktop-img}
![Abbildung: Das Kontextmenü einer Umfrage]({{ img_url_tablet }}Dienstplanung/17_dienstplanung_umfrage_kontextmenue_light.png#only-light){.tablet-img}
![Abbildung: Das Kontextmenü einer Umfrage]({{ img_url_tablet }}Dienstplanung/17_dienstplanung_umfrage_kontextmenue_dark.png#only-dark){.tablet-img}
![Abbildung: Das Kontextmenü einer Umfrage]({{ img_url_mobile }}Dienstplanung/17_dienstplanung_umfrage_kontextmenue_light.png#only-light){.mobile-img}
![Abbildung: Das Kontextmenü einer Umfrage]({{ img_url_mobile }}Dienstplanung/17_dienstplanung_umfrage_kontextmenue_dark.png#only-dark){.mobile-img}

* **Umfrage für Folgezeitraum erstellen** (nur mit genau einer ausgewählten Umfrage): legt eine Umfrage wie die ausgewählte an – gleiche Rolle, Standorte, Terminarten und Beschreibung – für den Zeitraum danach. Ist die Umfrage genau eine Woche, ein Monat, ein Quartal, ein Halbjahr oder ein Jahr, ist es der nächste davon; sonst ein Zeitraum mit derselben Anzahl an Tagen. Die Frist verschiebt sich um dieselbe Anzahl an Tagen.
* **Umfrage öffnen:** öffnet die Seite der Umfrage im Admin-Modus (siehe unten).
* **In Dienstplanung anzeigen** (nur im Kontextmenü): zeigt die Umfrage in der Dienstplanung – den Zeitraum der Umfrage, gefiltert auf ihre Standorte und Terminarten und nur mit der Spalte ihrer Rolle – und schließt die Umfragen.
* **E-Mail senden:** schreibt eine E-Mail an alle Teilnehmenden der Umfrage. Jede Person erhält darin ihren persönlichen Link zur Umfrage. Ist die Umfrage noch offen, ist es eine Einladung; ist sie geschlossen, enthält die E-Mail die Ergebnisse.

### Die Seite der Umfrage

Die Teilnehmenden öffnen die Umfrage über ihren persönlichen Link, ohne sich anzumelden. Die Seite zeigt die Termine der Umfrage mit Terminart und Datum als Spalten und die Teilnehmenden als Zeilen; die eigene Zeile ist hervorgehoben. Mit jedem Klick in ein Feld der eigenen Zeile wechselt die Antwort: *zugesagt* → *abgesagt* → *vorläufig* → *keine Antwort*. Die Antworten werden sofort gespeichert. Oben links steht, wie viele Tage noch geantwortet werden kann.

<!-- SCREENSHOT -->
![Abbildung: Die Seite einer Umfrage für eine teilnehmende Person]({{ img_url_desktop }}Dienstplanung/18_dienstplanung_umfrageseite_light.png#only-light){.desktop-img}
![Abbildung: Die Seite einer Umfrage für eine teilnehmende Person]({{ img_url_desktop }}Dienstplanung/18_dienstplanung_umfrageseite_dark.png#only-dark){.desktop-img}
![Abbildung: Die Seite einer Umfrage für eine teilnehmende Person]({{ img_url_tablet }}Dienstplanung/18_dienstplanung_umfrageseite_light.png#only-light){.tablet-img}
![Abbildung: Die Seite einer Umfrage für eine teilnehmende Person]({{ img_url_tablet }}Dienstplanung/18_dienstplanung_umfrageseite_dark.png#only-dark){.tablet-img}
![Abbildung: Die Seite einer Umfrage für eine teilnehmende Person]({{ img_url_mobile }}Dienstplanung/18_dienstplanung_umfrageseite_light.png#only-light){.mobile-img}
![Abbildung: Die Seite einer Umfrage für eine teilnehmende Person]({{ img_url_mobile }}Dienstplanung/18_dienstplanung_umfrageseite_dark.png#only-dark){.mobile-img}

Öffnen Sie die Umfrage mit *Umfrage öffnen* als Person mit dem Recht *Umfragen verwalten*, ist sie im **Admin-Modus**: Mit einem Klick auf den Namen einer teilnehmenden Person bearbeiten Sie deren Antworten, etwa wenn jemand telefonisch Bescheid gegeben hat.

### Die Antworten in der Dienstplanung

Die Antworten der Umfragen fließen direkt in die Planung ein: Die Tokens der Teilnehmenden und die Felder beim Ziehen sind in der Farbe der Antworten hinterlegt (siehe [Die Teilnehmenden](#teilnehmende)), eine Absage macht ein Feld für die Person unmöglich, und die [automatische Planung](#automatische-planung) bevorzugt Zusagen.
