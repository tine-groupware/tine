# Sales { data-ctx="/Sales" }
Die {{ branding.title }}-Anwendung Sales (_Verkauf_) ist kein typischer Teil einer Groupware, sondern später als ERP-Baustein auf Kundenwunsch hinzugekommen. Sie dient dem Erfassen von Produkten (auch Dienstleistungen fallen darunter), Verträgen und Kundendatensätzen sowie einigen zugehörigen buchhalterischen Daten. Diese können durch Verknüpfungen miteinander und auch mit anderen Einträgen, wie z.B. einem extra für einen Verkaufsvorgang angelegten Zeitkonto samt Stundenzetteln, verbunden werden. Damit ist es möglich, Produktions-, Verkaufs- und Liefervorgänge insoweit vollständig zu erfassen, als dem Rechnungswesen alle Daten zur Rechnungslegung zur Verfügung stehen.

Zu Beginn dieses Buches haben wir die Aufgabe einer Groupware in Abgrenzung vom reinen Kundenbeziehungsmanagementsystem (CRM) beschrieben: Im Vordergrund steht die Kommunikation in Unternehmen mit vergleichsweise längeren Wertschöpfungsprozessen, die zudem die Zusammenarbeit mehrerer Mitarbeiter erfordern. Bei solch komplexen Prozessen kann der Gesamtaufwand, der zur Lieferung eines Produktes und/oder einer Dienstleistung aufgewendet wurde, leicht aus dem Blick geraten. Damit das nicht geschieht, verfügt {{ branding.title }} über die Anwendungen Sales, Zeiterfassung und HumanResources.

<!--Rechnungswesen-->
Das Rechnungswesen selbst ist (noch) nicht Bestandteil von {{ branding.title }}. Aber es lassen sich, da wir es ja mit einer quelloffenen Software zu tun haben, bei Bedarf entsprechende Schnittstellen einrichten, welche die hier gespeicherten Daten an ein Fakturierungsprogramm übergeben.

Rufen Sie über den Reiter {{ branding.title }}net oder {{ branding.title }}com die Anwendung Sales auf (wenn sie nicht schon als Reiter angezeigt wird – in diesem Falle klicken Sie den Reiter an).

## Untermodule und Favoriten

Die Ansicht der linken Seite dieses Programmteils unterscheidet sich von den klassischen Groupware-Anwendungen, denn Sales kennt z.B. keine Unterteilung in Datenbanken für "persönliche", "gemeinsame" oder Objekte "anderer Benutzer".

<!-- SCREENSHOT -->
![Abbildung: Sales-Anwendung als Gesamtansicht]({{ img_url_desktop }}Sales/1_sales_uebersicht_light.png#only-light){.desktop-img}
![Abbildung: Sales-Anwendung als Gesamtansicht]({{ img_url_desktop }}Sales/1_sales_uebersicht_dark.png#only-dark){.desktop-img}
![Abbildung: Sales-Anwendung als Gesamtansicht]({{ img_url_tablet }}Sales/1_sales_uebersicht_light.png#only-light){.tablet-img}
![Abbildung: Sales-Anwendung als Gesamtansicht]({{ img_url_tablet }}Sales/1_sales_uebersicht_dark.png#only-dark){.tablet-img}
![Abbildung: Sales-Anwendung als Gesamtansicht]({{ img_url_mobile }}Sales/1_sales_uebersicht_light.png#only-light){.mobile-img}
![Abbildung: Sales-Anwendung als Gesamtansicht]({{ img_url_mobile }}Sales/1_sales_uebersicht_dark.png#only-dark){.mobile-img}

<!--ERP-->
Auch daran erkennen Sie, dass es sich hier eigentlich um ein Tool zur Ressourcenplanung und -erfassung (ERP) handelt. Im oberen Teil der linken Seite unter Module finden Sie dafür mehrere Unterprogramme.

<!-- SCREENSHOT -->
![Abbildung: Module der Sales-Anwendung]({{ img_url_desktop }}Sales/2_sales_module_light.png#only-light){.desktop-img}
![Abbildung: Module der Sales-Anwendung]({{ img_url_desktop }}Sales/2_sales_module_dark.png#only-dark){.desktop-img}
![Abbildung: Module der Sales-Anwendung]({{ img_url_tablet }}Sales/2_sales_module_light.png#only-light){.tablet-img}
![Abbildung: Module der Sales-Anwendung]({{ img_url_tablet }}Sales/2_sales_module_dark.png#only-dark){.tablet-img}
![Abbildung: Module der Sales-Anwendung]({{ img_url_mobile }}Sales/2_sales_module_light.png#only-light){.mobile-img}
![Abbildung: Module der Sales-Anwendung]({{ img_url_mobile }}Sales/2_sales_module_dark.png#only-dark){.mobile-img}

Die Einträge unter Favoriten wechseln je nach Modul. In Produkte und Verträge gibt es in der Standardvariante nur eine Ansicht, nämlich Meine Produkte (also jene, die Sie selbst angelegt haben) bzw. Meine Verträge (analog). Kunden haben gar keine Favoriten-Ansichten, da sie der Eingabe zentral verwalteter Daten dienen.

## Berechtigungen { #berechtigungen }

Was ein Benutzer in Sales sieht und bearbeiten darf, legen zwei Dinge fest:

* **Rollenrechte** (Admin → Rollen → Reiter Rechte → Sales, siehe [Rollen – Sales](oa_Admin.md/#rollen-rechte-sales)): Produkte, Kund*innen und Lieferanten sehen alle Benutzer mit Zugriff auf Sales. Die Rechte "... anlegen, bearbeiten und löschen" erlauben zusätzlich, sie zu ändern. Die Rechte "Modul ... anzeigen" blenden die Module der Belege und Verträge ein - mehr nicht.
* **Berechtigungen der Geschäftsbereiche**: Für jeden Geschäftsbereich ist festgelegt, wer dessen Belege und Debitoren lesen bzw. administrieren (anlegen, bearbeiten, löschen) darf - getrennt nach Angeboten, Aufträgen, Lieferungen, Rechnungen, Gutschriften, Eingangsrechnungen (zusätzlich bearbeiten und freigeben) und Debitoren. Ohne diese Berechtigung bleibt ein eingeblendetes Modul leer.

Die Geschäftsbereiche und ihre Berechtigungen pflegen Sie in der Anwendung Stammdaten unter Applikationsdaten → Sales → Geschäftsbereiche.

Wer Verträge sehen und bearbeiten darf, legen die Berechtigungen des Vertragsordners fest.

<!--Produkt-->
## Produkte { data-ctx="/Sales/MainScreen/Product" }

<a id="ctx:Sales.EditDialog.Product"></a>
### Produkt hinzufügen

Wählen Sie links unter Module den Menüpunkt Produkte. Das Bearbeitungsmenü enthält die Einträge Produkt hinzufügen, Produkt bearbeiten, Produkt löschen und Drucke Seite. Dass Produkt bearbeiten und Produkt löschen ausgegraut sind, wenn in der Tabelle kein Produkt angewählt ist, wird Ihnen schon geläufig sein.

Was Sie auch schon kennen, ist die Verfahrensweise mit der Tabellenansicht. Rechts außen finden Sie das Symbol zum An- und Abwählen von Tabellenspalten. Wenn Sie es aus der Standardansicht heraus anklicken, sehen Sie, dass die vier Felder Angelegt von, Angelegt am, Zuletzt geändert von und Letztes Modifikationsdatum nicht angezeigt werden. Dasselbe wird Ihnen auch im weiteren Verlauf der Sales-Anwendung bei den anderen zu besprechenden Objekten begegnen, denn es handelt sich hier um vom System automatisch vergebene Einträge. Lassen Sie sie jetzt auch ausgeblendet und schließen Sie das Spaltensymbol wieder. Es genügt zu wissen, dass sie bei Bedarf einzublenden sind.

Sollten im System bisher keine Produkte gespeichert sein, fügen wir jetzt eines hinzu, denn im weiteren Verlauf des Kapitels benötigen wir es für Verkettungs-Funktionen mit Verträgen und Kunden. Klicken Sie darum jetzt Produkt hinzufügen.

<!-- SCREENSHOT -->
![Abbildung: Neues Produkt anlegen]({{ img_url_desktop }}Sales/3_sales_produkt_neu_light.png#only-light){.desktop-img}
![Abbildung: Neues Produkt anlegen]({{ img_url_desktop }}Sales/3_sales_produkt_neu_dark.png#only-dark){.desktop-img}
![Abbildung: Neues Produkt anlegen]({{ img_url_tablet }}Sales/3_sales_produkt_neu_light.png#only-light){.tablet-img}
![Abbildung: Neues Produkt anlegen]({{ img_url_tablet }}Sales/3_sales_produkt_neu_dark.png#only-dark){.tablet-img}
![Abbildung: Neues Produkt anlegen]({{ img_url_mobile }}Sales/3_sales_produkt_neu_light.png#only-light){.mobile-img}
![Abbildung: Neues Produkt anlegen]({{ img_url_mobile }}Sales/3_sales_produkt_neu_dark.png#only-dark){.mobile-img}

In der Bearbeitungsmaske unter dem geöffneten Reiter Produkt finden Sie die in der Standardansicht der Tabelle angezeigten Felder wieder. Die oben erwähnten Daten zum Bearbeitungsverlauf finden Sie nicht, da sie, wie schon erwähnt, automatisch erstellt werden.


Kommen wir zu den Feldern zur Charakterisierung eines Produktes: Sie müssen sie nicht alle ausfüllen – nur Name und Preis sind Pflichtfelder. Beachten Sie bei Eingabe eines Preises, dass dieser in englischer Notation, also mit einem _Dezimalpunkt_ anstelle eines Kommas, eingegeben werden muss. Wenn Sie das Produkt zukaufen, d.h. der Hersteller ein anderes Unternehmen ist, können Sie das hier vermerken.


Ist der Hersteller des Produktes als Kontaktdatensatz in Ihrer {{ branding.title }}-Adressdatenbank erfasst, können Sie ihn mit dem Produktdatensatz verknüpfen. Da diese Verknüpfung nicht als Programmfunktion in Sales vorgesehen ist, nutzen Sie dazu die allgemeine Verknüpfungsfunktion.


!!! info "Wichtig"
    Die Vergabe von Produktnamen und -kategorien kann in Ihrem Unternehmen verbindlich definiert sein – klären Sie dies ggf. mit Ihrer Produktionsabteilung.

Legen Sie nun ein Testprodukt an, um später die entsprechenden Verknüpfungsfunktionen nachzuvollziehen.

### Produkt bearbeiten

Beim Klick auf Produkt bearbeiten öffnet sich die gleiche Maske, wie Sie sie schon vom Anlegen eines Produktes kennen. Der Punkt des Bearbeitungsmenüs ist nur aktiv, wenn Sie in der Tabelle ein Produkt markiert haben. Sie erreichen das Menü auch über einen Doppelklick auf den Tabelleneintrag oder über einen Rechtsklick und das Kontextmenü.

### Produkt löschen

Der Menüpunkt löscht ein in der Tabelle angewähltes Produkt, immer mit Sicherheitsabfrage.[^2]

[^2]:
    Beachten Sie, dass Produkte auch dann gelöscht werden, wenn Sie z.B. mit Verträgen verknüpft sind, was natürlich zu unerwünschten Inkonsistenzen führen kann. Diese Unzulänglichkeit wird in einer künftigen Version von {{ branding.title }} sicher behoben.

### Drucke Seite

Der Menüpunkt öffnet Ihren browserinternen Druckdialog und erzeugt standardmäßig eine Liste aller in der Tabellenansicht dargestellten Produkte im DIN-A4-Hochformat. Dabei werden exakt die Felder ausgedruckt, die auch in der Tabellenansicht ausgewählt wurden. Die Zeichengröße im Druckbild passt sich entsprechend dynamisch an.

<!--Kunden-->
## Kunden { data-ctx="/Sales/MainScreen/Customer" }

In der Menü-Reihenfolge der Module wäre der nächste Punkt unter Produkte eigentlich das Modul Verträge; dass wir hier davon abweichen und zunächst das Kunden-Modul behandeln, hat seinen Grund: Die Verknüpfung der drei Objekte "Produkt", "Kunde" und "Vertrag" hat im "Vertrag" seinen Ausgangspunkt. Um das Procedere nachzuvollziehen, müssen also bereits Produkte und Kunden vorhanden sein.

Unter Kunden finden Sie im Bearbeitungsmenü analog zu Produkte die Einträge Kunde hinzufügen, Kunde bearbeiten, Kunde löschen und Drucke Seite, dazu noch den Menüpunkt Export. Die Tabellenansicht enthält bereits in der Standardvariante eine Vielzahl von Datenfeldern, zu denen (klicken Sie zur Probe einmal rechts außen das Tabellenkopfsymbol an) noch, analog zu Produkte, vier weitere kommen, die vom System gemäß dem Bearbeitungsverlauf automatisch vergebene Werte enthalten. Schauen wir uns die anderen Felder und ihre Bedeutung nun über die Bearbeitungsmaske näher an.

<a id="ctx:Sales.EditDialog.Customer"></a>
### Kunde hinzufügen

Klicken Sie im Bearbeitungsmenü Kunde hinzufügen an. Unter dem Reiter Kunde finden Sie eine Maske mit den Feldern, die auch in der Tabellenansicht zu sehen waren. Beachten Sie, dass jetzt die Felder Währung, Zahlungsziel in Tagen, Wechselkurs und Rabatt in Prozent bereits mit Standardwerten gefüllt sind.

<!-- SCREENSHOT -->
![Abbildung: Kunden hinzufügen]({{ img_url_desktop }}Sales/4_sales_kunden_neu_light.png#only-light){.desktop-img}
![Abbildung: Kunden hinzufügen]({{ img_url_desktop }}Sales/4_sales_kunden_neu_dark.png#only-dark){.desktop-img}
![Abbildung: Kunden hinzufügen]({{ img_url_tablet }}Sales/4_sales_kunden_neu_light.png#only-light){.tablet-img}
![Abbildung: Kunden hinzufügen]({{ img_url_tablet }}Sales/4_sales_kunden_neu_dark.png#only-dark){.tablet-img}
![Abbildung: Kunden hinzufügen]({{ img_url_mobile }}Sales/4_sales_kunden_neu_light.png#only-light){.mobile-img}
![Abbildung: Kunden hinzufügen]({{ img_url_mobile }}Sales/4_sales_kunden_neu_dark.png#only-dark){.mobile-img}

Zuerst weisen Sie, als Pflichteingabe und mit zwei Pfeilen zum Hoch- und Herunterzählen versehen, die Kundennummer zu. Sie können zwar beliebige Einträge vornehmen, im Hochzählen über den Pfeil wird aber die nächste Ganzzahl (ohne evtl. vorangestellte Nullen oder Buchstaben) eingetragen.

Bei Name tragen Sie die Firmenbezeichnung Ihres Kunden ein.

Das Auswählen einer Kontaktperson (extern) über das Pulldown aus allen gespeicherten Kontaktdatensätzen ergänzt im Sektor Postanschrift automatisch die Felder Straße, Postleitzahl, Ort, Region und Land gemäß den dortigen Eintragungen. In diesem Block stehen Ihnen noch zwei Felder Zusatz und Zusatz 2 zur Verfügung. Rechts daneben finden Sie einen kleinen rechteckigen Button, hinter dem sich die praktische Funktion Adresse in die Zwischenablage kopieren befindet, die Sie z.B. zum schnellen Ausfüllen einer Adresse in einem Musterbrief-Formular verwenden können.

Kontaktperson intern ist ein Pulldown, mit dem Sie aus dem gesamten Adressdatenbestand Ihrer {{ branding.title }}-Installation eine interne Kontaktperson für diesen Kunden auswählen.

Damit haben Sie einen Großteil der Maske schon ausgefüllt. Sie sollten, wenn aus diesen Daten die Rechnungserstellung geplant ist, noch unter Abrechnung die USt.-ID sowie IBAN und BIC eingeben sowie die Standardeinstellungen für Zahlungsziel in Tagen, Wechselkurs und Rabatt in Prozent prüfen und bei Bedarf ändern.

Unter Sonstiges tragen Sie im Feld Internet ggf. die Webadresse des Kunden ein.

Der Reiter Rechnungsanschrift dient dem Anlegen einer oder mehrerer, ggf. von der Kundenadresse abweichender, Rechnungsadressen. Im unteren Rand des Fensters finden Sie die drei Buttons Rechnungsanschrift bearbeiten, Rechnungsanschrift hinzufügen und Rechnungsanschrift löschen. Klicken Sie jetzt Rechnungsanschrift hinzufügen, erhalten Sie eine weitere, kleinere Eingabemaske, in die Sie entweder, mit dem kleinen Zauberstab-Button links oben, die Adressdaten von der Kundenmaske übernehmen oder selbst händisch eine andere Adresse eintragen. Beachten Sie auch das Feld Debitorennummer; hier können Sie der Rechnungsadresse eine von der Kundennummer abweichende Debitorennummer zuweisen und so dem Kunden bei Bedarf über getrennte Wege Rechnungen stellen. Das ist insbesondere dann notwendig, wenn Sie mit Großunternehmen Geschäfte machen. Legen Sie jetzt unter Zuhilfenahme des Zauberstab-Buttons testweise eine Rechnungsanschrift an.

Lieferanschrift funktioniert analog zu Rechnungsanschrift, nur dass hier die Debitorennummer in der Maske fehlt.

### Kunden bearbeiten

Beim Klick auf Kunde bearbeiten öffnet sich die gleiche Maske, die Sie schon vom Anlegen eines Kunden kennen, nur dass hier natürlich bereits Daten in den Feldern stehen. Der Punkt des Bearbeitungsmenüs ist nur aktiv, wenn Sie in der Tabelle einen Kunden markiert haben. Sie erreichen das Menü auch über einen Doppelklick auf den Tabelleneintrag oder über einen Rechtsklick und das Kontextmenü.

### Kunden löschen

Der Menüpunkt löscht einen in der Tabelle angewählten Kunden, immer mit Sicherheitsabfrage.[^3]

[^3]:
    Auch hier erfolgt die Löschung trotz eventuell vorhandener Verknüpfungen (vgl. Fußnote in [Produkt löschen](ha_Sales.md/#produkt-loschen)).

### Drucke Seite

Der Menüpunkt öffnet Ihren browserinternen Druckdialog und erzeugt standardmäßig eine Liste aller in der Tabellenansicht dargestellten Kunden im DIN-A4-Hochformat. Dabei werden exakt die Felder ausgedruckt, die auch in der Tabellenansicht ausgewählt wurden. Die Zeichengröße im Druckbild passt sich entsprechend dynamisch an.

### Export

Über die Export-Funktion können Sie eine Tabellenkalkulationsdatei im ODS-Format (Open/LibreOffice) erstellen, die alle Felder der Kundendatenbank enthält, nicht nur die in der Tabellenansicht eingeblendeten. Nur die letzten vier Felder zum Bearbeitungsstatus werden nicht mit übertragen.

<!--Debitoren-->
## Debitoren { data-ctx="/Sales/MainScreen/Debitor" }

Ein Debitor ist das Konto eines Kunden in einem Geschäftsbereich: Jeder Kunde hat pro Geschäftsbereich einen Debitor mit eigener Nummer. An ihm hängen die Angaben für elektronische Rechnungen (z.B. XRechnung, Leitweg-ID) und für den Belegversand. Sie bearbeiten Debitoren im Modul Debitoren oder im Kunden-Dialog im Reiter Debitoren.

<a id="ctx:Sales.EditDialog.Debitor"></a>
### Versandkonfiguration { #versandkonfiguration }

Wie Rechnungen und andere gebuchte Belege eines Debitors versendet werden, legen zwei Felder im Debitor-Dialog fest:

* **Elektronische Dokumenten Übertragungsmethode**: der Versandweg, siehe unten.
* **Elektronische Dokumenten Konfiguration**: die Einstellungen dieses Versandwegs. Das Feld zeigt eine Zusammenfassung (z.B. "Dispatch to Email: rechnung@example.com"). Das Stift-Symbol rechts im Feld öffnet einen eigenen Dialog mit den Einstellungen. Mit Ok übernehmen Sie sie in den Debitor, gespeichert werden sie mit dem Debitor.

<a id="ctx:Sales.EditDialog.EDocument_Dispatch_Email"></a>
<a id="ctx:Sales.EditDialog.EDocument_Dispatch_Manual"></a>
<a id="ctx:Sales.EditDialog.EDocument_Dispatch_Upload"></a>
Jeder Versandweg hat diese Einstellungen:

* **Dokumenttypen**: welche Dokumente versendet werden - der Papierbeleg (PDF) und/oder das eDokument (z.B. XRechnung). Fehlen sie beim Versand noch, erstellt {{ branding.title }} sie automatisch. Die Vorgabe für neue Debitoren legt der Administrator fest.
* **Erwartet Rückmeldung**: Nach dem Versand per E-Mail wartet der Versand auf eine Rückmeldung des Empfängers (Eintrag "Warte auf Rückmeldung" in der Versand-Historie), statt sofort als erfolgreich zu gelten.

Dazu kommen je nach Versandweg:

* **E-Mail**: Die Dokumente gehen als Anhang an die angegebene E-Mail-Adresse. Bleibt das Feld leer, wird die E-Mail-Adresse des Belegempfängers verwendet. Gesendet wird über das Versand-E-Mail-Konto des Geschäftsbereichs.
* **Manueller Versandvorgang**: In Anweisungen beschreiben Sie, was zu tun ist (z.B. "ausdrucken und per Post senden"). Beim Versand erstellt {{ branding.title }} die Dokumente und eine Aufgabe mit diesen Anweisungen, der Beleg erhält den Status "Manueller Versand erforderlich".
* **Upload**: die URL des Upload-Portals des Kunden. Das Hochladen erfolgt (noch) nicht automatisch, der Upload wird wie ein manueller Versand behandelt.
* **Benutzerdefinierte Konfiguration**: mehrere Versandwege für denselben Debitor, z.B. die XRechnung per E-Mail und zusätzlich der Papierbeleg per Post. Beim Versand werden alle ausgeführt.

<a id="ctx:Sales.EditDialog.EDocument_Dispatch_Custom"></a>
<a id="ctx:Sales.EditDialog.EDocument_Dispatch_DynamicConfig"></a>
#### Mehrere Versandwege (Benutzerdefinierte Konfiguration)

1. Wählen Sie als Übertragungsmethode "Benutzerdefinierte Konfiguration" und klicken Sie auf das Stift-Symbol der Konfiguration.
2. Wählen Sie oben im Dialog nacheinander die gewünschten Versandwege aus. Jeder bekommt eine Zeile in der Liste, derselbe Versandweg darf mehrfach vorkommen (z.B. zwei E-Mail-Adressen).
3. Ein Doppelklick auf eine Zeile öffnet sie. Dort öffnet das Stift-Symbol der Konfiguration die Einstellungen dieses Versandwegs (siehe oben).
4. Bestätigen Sie alle Dialoge mit Ok und speichern Sie den Debitor.

Wechseln Sie die Übertragungsmethode eines Debitors, gehören die bisherigen Einstellungen zum alten Versandweg: Prüfen Sie die Konfiguration des neuen Versandwegs, bevor Sie speichern.

### Belege versenden { #belege-versenden }

Gebuchte Belege (z.B. Rechnungen) versenden Sie mit Belegversandt in der Werkzeugleiste des Moduls oder im Beleg-Dialog. {{ branding.title }} versendet den Beleg so, wie es die Versandkonfiguration seines Debitors vorgibt:

* Automatische Versandwege (E-Mail) werden sofort ausgeführt, die Dokumente werden vorher erstellt, falls sie fehlen.
* Für manuelle Versandwege (Manueller Versandvorgang, Upload) erscheint der Hinweis "Manueller Versand erforderlich", danach öffnet sich die Versand-Historie mit den Anweisungen. Haben Sie die Aufgabe erledigt, markieren Sie den Eintrag dort als erledigt. Sind alle Einträge erledigt, gilt der Beleg als versendet.

Über das Menü des Buttons können Sie einen Beleg mit "Manueller Versand per E-Mail" auch unabhängig von der Versandkonfiguration per E-Mail versenden: Sie wählen die Empfänger und die Dateien aus, die E-Mail öffnet sich zum Bearbeiten.

<!--Verträge-->
## Verträge { data-ctx="/Sales/MainScreen/Contract" }

Unter Verträge finden Sie im Bearbeitungsmenü analog zu Produkte die Einträge Vertrag hinzufügen, Vertrag bearbeiten, Vertrag löschen und Drucke Seite. Auch diese Tabellenansicht umfasst eine Vielzahl von Feldern, zu denen (analog zu den eben besprochenen Kunden) vier weitere kommen, die den Bearbeitungsverlauf automatisch dokumentieren.

<a id="ctx:Sales.EditDialog.Contract"></a>
### Vertrag hinzufügen

Klicken Sie Vertrag hinzufügen, finden Sie unter dem Reiter Vertrag eine Maske mit den Feldern, die auch in der Tabellenansicht zu sehen waren. Die vier ausgeblendeten Felder sind hier auch nicht in der Maske zu finden, denn sie enthalten vom System automatisch ausgefüllte Daten.

<!-- SCREENSHOT -->
![Abbildung: Neuen Vertrag hinzufügen]({{ img_url_desktop }}Sales/5_sales_vertrag_neu_light.png#only-light){.desktop-img}
![Abbildung: Neuen Vertrag hinzufügen]({{ img_url_desktop }}Sales/5_sales_vertrag_neu_dark.png#only-dark){.desktop-img}
![Abbildung: Neuen Vertrag hinzufügen]({{ img_url_tablet }}Sales/5_sales_vertrag_neu_light.png#only-light){.tablet-img}
![Abbildung: Neuen Vertrag hinzufügen]({{ img_url_tablet }}Sales/5_sales_vertrag_neu_dark.png#only-dark){.tablet-img}
![Abbildung: Neuen Vertrag hinzufügen]({{ img_url_mobile }}Sales/5_sales_vertrag_neu_light.png#only-light){.mobile-img}
![Abbildung: Neuen Vertrag hinzufügen]({{ img_url_mobile }}Sales/5_sales_vertrag_neu_dark.png#only-dark){.mobile-img}

Nummer: die Vertragsnummer kommt aus dem Nummernkreis mit dem Datentyp "Vertrag" (Anwendung Stammdaten -> Nummernkreise). Dort stellen Sie (wenn Sie über das Recht "Nummernkreise verwalten" verfügen) das Präfix, die Anzahl der führenden Nullen und den Start ein, und ob die Nummer editierbar ist. Ist sie nicht editierbar, ist das Feld schreibgeschützt und {{ branding.title }} vergibt beim Speichern die nächste Nummer. Ist sie editierbar, können Sie eine eigene Nummer eingeben (sie muss mit dem Präfix beginnen und darf noch nicht vergeben sein) oder das Feld leer lassen (eine Änderung des Nummernkreises wirkt im Vertragsdialog nach dem nächsten Anmelden). Die nächste Nummer ist immer die höchste vergebene Nummer + 1: ein Vertrag, dessen Speichern fehlschlägt, verbraucht keine Nummer, und die Nummer des zuletzt angelegten Vertrags wird wieder frei, wenn er gelöscht oder umnummeriert wird.

!!! info "Wichtig"
    Diese Vorgaben sollten vor der Anlage erster Verträge erfolgen und danach nicht mehr verändert werden können.

Titel ist ebenfalls ein Pflichtfeld und kann eine beliebige Buchstaben/Zahlen-Kombination aufnehmen.

Unter Kunde erhalten Sie ein Pulldown, das Ihnen die im System bereits angelegten Kunden anbietet. Probieren Sie das jetzt einmal aus – Sie sollten mindestens den weiter oben angelegten Testkunden zur Auswahl haben. Weisen Sie ihn jetzt diesem Vertrag zu. Wenn Sie für den Kunden eine Rechnungsanschrift hinterlegt haben, wird diese nun automatisch im nächsten Feld übernommen. Bei mehreren Adressen bietet Ihnen ein Pulldown die Auswahl. Es erscheint eine eventuell vergebene Debitorennummer in Klammern dahinter (Rechnung – XX).

Anfang und Ende sind Datumsfelder, die für Vertragsanfang und -ende stehen.

Über Kontaktperson (extern) und Kontaktperson (intern) weisen Sie per Pulldown einen beliebigen in {{ branding.title }} gespeicherten Kontakt zu. In beiden Fällen ist es möglich, sowohl einen Kontakt aus einem beliebigen Adressbuch als auch einen Benutzer von {{ branding.title }} auszuwählen.

Über Kostenstelle weisen Sie dem Vertrag eine Kostenstelle zu. Kostenstellen pflegen Sie in der Anwendung Stammdaten unter Allgemeine Daten → Auswertungsdimensionen.

Im Feld Beschreibung speichern Sie beliebige Informationen über den Vertrag.

Klicken Sie nun den Reiter Produkte an.

<!-- SCREENSHOT -->
![Abbildung: Neuen Vertrag hinzufügen – hier für Produkte]({{ img_url_desktop }}Sales/6_sales_vertrag_neu_produkte_light.png#only-light){.desktop-img}
![Abbildung: Neuen Vertrag hinzufügen – hier für Produkte]({{ img_url_desktop }}Sales/6_sales_vertrag_neu_produkte_dark.png#only-dark){.desktop-img}
![Abbildung: Neuen Vertrag hinzufügen – hier für Produkte]({{ img_url_tablet }}Sales/6_sales_vertrag_neu_produkte_light.png#only-light){.tablet-img}
![Abbildung: Neuen Vertrag hinzufügen – hier für Produkte]({{ img_url_tablet }}Sales/6_sales_vertrag_neu_produkte_dark.png#only-dark){.tablet-img}
![Abbildung: Neuen Vertrag hinzufügen – hier für Produkte]({{ img_url_mobile }}Sales/6_sales_vertrag_neu_produkte_light.png#only-light){.mobile-img}
![Abbildung: Neuen Vertrag hinzufügen – hier für Produkte]({{ img_url_mobile }}Sales/6_sales_vertrag_neu_produkte_dark.png#only-dark){.mobile-img}

Sie sehen, dass Sie per Pulldown dem Vertrag beliebig viele Produkte in beliebiger Anzahl zuweisen können.

### Vertrag bearbeiten

Beim Klick auf Vertrag bearbeiten öffnet sich die gleiche Maske, wie beim Anlegen eines Vertrages. Der Punkt des Bearbeitungsmenüs ist nur aktiv, wenn Sie in der Tabelle einen Vertrag markiert haben. Sie erreichen das Menü auch über einen Doppelklick auf den Tabelleneintrag oder über einen Rechtsklick und das Kontextmenü.

### Vertrag löschen

Der Menüpunkt löscht einen in der Tabelle angewählten Vertrag, immer mit Sicherheitsabfrage.

### Drucke Seite

Dieser Menüpunkt öffnet Ihren browserinternen Druckdialog und erzeugt standardmäßig eine Liste aller in der Tabellenansicht dargestellten Verträge im DIN-A4-Hochformat. Es werden exakt die Felder ausgedruckt, die auch in der Tabellenansicht ausgewählt wurden.

<!--Positionen,Tags-->
## Positionen von Belegen { #positionen data-ctx="/Sales/EditDialog/Document_Offer/Positions" }
<a id="ctx:Sales.EditDialog.Document_Order.Positions"></a>
<a id="ctx:Sales.EditDialog.Document_Delivery.Positions"></a>
<a id="ctx:Sales.EditDialog.Document_Invoice.Positions"></a>
<a id="ctx:Sales.EditDialog.Document_Credit.Positions"></a>
<a id="ctx:Sales.EditDialog.Document_PurchaseInvoice.Positions"></a>

Angebote, Aufträge, Lieferungen, Rechnungen und Gutschriften enthalten Positionen. Die Tabelle der Positionen beginnt mit den Spalten Pos., Typ und Tags. Über die Eingabezeile der Tabelle fügen Sie neue Positionen hinzu; sie wird nicht eingefärbt.

Positionen können Sie wie andere Datensätze mit Tags versehen, z.B. um Positionen zu kennzeichnen, die noch geprüft oder angepasst werden müssen:

* Markieren Sie eine oder mehrere Positionen und öffnen Sie mit einem Rechtsklick das Kontextmenü. In der Zeile Tags vergeben bzw. entfernen Sie Tags mit einem Klick, über Tags öffnen Sie das Tags-Menü.
* Ein Klick in die Tags-Zelle einer Position öffnet das Tags-Menü direkt.
* Die Zeilen der Positionen werden in den Farben ihrer Tags eingefärbt; bei mehreren Tags gehen die Farben von links nach rechts ineinander über.

Die Tags der Positionen werden zusammen mit dem Beleg gespeichert. Schließen Sie den Beleg ohne zu speichern, bleiben die Positionen unverändert. Angepinnte Tags merkt sich {{ branding.title }} für jede Art von Position getrennt, z.B. für Angebotspositionen anders als für Rechnungspositionen. Welche Tags für Positionen angeboten werden, kann ein Administrator festlegen (siehe [Administration - Gemeinsame Tags](oa_Admin.md/#gemeinsame-tags)). Alles Weitere zu Tags finden Sie in [Allgemeine Hinweise zur Bedienung - Tags](ca_StandardBedienhinweise.md/#tags-menu).

<!-- SCREENSHOT -->
![Abbildung: Positionen eines Angebots mit Tags und eingefärbten Zeilen]({{ img_url_desktop }}Sales/7_sales_angebot_positionen_tags_light.png#only-light){.desktop-img}
![Abbildung: Positionen eines Angebots mit Tags und eingefärbten Zeilen]({{ img_url_desktop }}Sales/7_sales_angebot_positionen_tags_dark.png#only-dark){.desktop-img}
![Abbildung: Positionen eines Angebots mit Tags und eingefärbten Zeilen]({{ img_url_tablet }}Sales/7_sales_angebot_positionen_tags_light.png#only-light){.tablet-img}
![Abbildung: Positionen eines Angebots mit Tags und eingefärbten Zeilen]({{ img_url_tablet }}Sales/7_sales_angebot_positionen_tags_dark.png#only-dark){.tablet-img}
![Abbildung: Positionen eines Angebots mit Tags und eingefärbten Zeilen]({{ img_url_mobile }}Sales/7_sales_angebot_positionen_tags_light.png#only-light){.mobile-img}
![Abbildung: Positionen eines Angebots mit Tags und eingefärbten Zeilen]({{ img_url_mobile }}Sales/7_sales_angebot_positionen_tags_dark.png#only-dark){.mobile-img}
