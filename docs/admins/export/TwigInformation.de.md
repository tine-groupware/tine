---
render_macros: false
---

Twig Informationen
====

Twig Dokumentation
----
In Text- und Tabellenkalkulations-Vorlagen können Platzhalter verwendet werden, die beim Export durch entsprechende Werte ersetzt werden.
Um die Platzhalter zu ersetzen, wird [Twig](https://twig.symfony.com/doc/2.x/) verwendet.

Innerhalb von Twig kann auf die Felder eines Datensatzes mit ihren internen Feldnamen zugegriffen werden, wobei der jeweilige Datensatz im Kontext als `record` geführt wird.

Beispiel:

```twig
Für den Termin {{ record.summary }} treffen wir uns hier: {{ record.location }}.
Wir starten um: {{ dateFormat(record.dtstart, 'time') }} Uhr. Bitte sei pünktlich!
```

!!! note "Alte Syntax"

    In älteren (legacy) Exporten sind die Twig-Platzhalter in eine weitere Ebene von internen Platzhaltern eingebettet. Die äußeren Klammern (`{{` und `}}`) entfallen dann:

    ```twig
    Für den Termin ${twig:record.summary} treffen wir uns hier: ${twig:record.location}.
    Wir starten um: ${twig:dateFormat(record.dtstart, 'time')} Uhr. Bitte sei pünktlich!
    ```

Ist der Wert eines Feldes ein einfacher Text oder eine Zahl, kann er ohne Weiterverarbeitung sofort ausgegeben werden.

Für andere Datentypen muss angegeben werden, wie sie ausgegeben werden sollen. Hierzu können Twig-Funktionen und -Filter (siehe unten) verwendet werden.

Werte von Feldern können Objekte wie Datum und Uhrzeit (`Tinebase_DateTime`), Datensätze (`Tinebase_Record_Abstract`) oder Listen von Datensätzen (`Tinebase_Record_RecordSet`) sein. In diesem Fall kann auf die Eigenschaften und Funktionen der Objekte direkt mit einem `.` zugegriffen werden, z.B. `{{ record.customer_id.name }}`.

Variablen
---
Neben `record` stehen in allen Vorlagen diese Variablen zur Verfügung:

| Variable | Inhalt |
|----------|--------|
| `record` | der Datensatz, der gerade ausgegeben wird |
| `export.timestamp` | Zeitpunkt des Exports |
| `export.account`, `export.contact` | Benutzerkonto und Kontakt der Person, die exportiert |
| `export.groupdata` | Wert der aktuellen Gruppe bei gruppierten Exporten, siehe [Template Struktur](TemplateStruktur.de.md) |
| `export.config` | Einstellungen der Export-Definition |
| `branding.title`, `branding.description`, `branding.weburl`, `branding.logo` | Branding der Installation |
| `app.user.account`, `app.user.contact`, `app.user.locale`, `app.user.timezone` | angemeldete Person, ihre Sprache und Zeitzone |
| `app.currencySymbol` | Standard-Währungssymbol der Installation, z.B. `€` |
| `app.websiteUrl`, `app.installation.weburl`, `app.installation.logo` | Webseite und Logo der Installation |

Einzelne Exporte (z.B. Belege der Verwaltung) stellen weitere Variablen bereit.

Funktionen
---
Neben den im Twig-Standard enthaltenen [Funktionen](https://twig.symfony.com/doc/2.x/functions/index.html) sind diese Funktionen verfügbar.
Die Liste entspricht dem Stand des Codes ([Tinebase/Twig.php](https://github.com/tine-groupware/tine/blob/main/tine20/Tinebase/Twig.php)).

| Funktion | Zweck |
|----------|-------|
| [`addNewLine`](#addnewline) | Zeilenumbruch nach einem nicht leeren Text |
| [`config`](#config) | Wert einer Konfiguration |
| [`dateFormat`](#dateformat) | Datum und Uhrzeit formatieren |
| [`filterBySubProperty`](#filterbysubproperty) | Datensätze einer Liste nach einem Unterfeld filtern |
| [`findBySubProperty`](#findbysubproperty) | ersten Datensatz einer Liste mit einem Unterfeld finden |
| [`formatMessage`](#formatmessage) | Text mit Variablen übersetzen |
| [`getCountryByCode`](#getcountrybycode) | Ländername zu einem Ländercode |
| [`getSize`](#getsize) | Dateigröße lesbar ausgeben |
| [`getStaticData`, `setStaticData`](#setstaticdata-getstaticdata) | Wert merken und später ausgeben |
| [`keyField`](#keyfield) | Anzeigename eines Schlüsselfeld-Werts |
| [`localizeString`](#localizestring) | übersetzten Text in der passenden Sprache |
| [`ngettext`](#ngettext) | Einzahl / Mehrzahl übersetzen |
| [`relationTranslateModel`](#relationtranslatemodel) | Name der Art eines verknüpften Datensatzes |
| [`renderMarkdown`](#rendermarkdown) | Markdown-Text formatiert ausgeben |
| [`renderMarkdownField`](#rendermarkdownfield) | Markdown-Feld eines Datensatzes formatiert ausgeben |
| [`renderModel`](#rendermodel) | Name einer Datensatz-Art |
| [`renderTags`](#rendertags) | Tags als Text |
| [`renderTitle`](#rendertitle) | Titel eines Datensatzes |
| [`sanitizeFileName`](#sanitizefilename) | Text als Dateiname verwendbar machen |
| [`translate`, `_`](#translate) | Text übersetzen |

### addNewLine

`addNewLine(text)` gibt den Text mit einem Zeilenumbruch dahinter aus, wenn er nicht leer ist. Ein leerer Wert erzeugt keine Leerzeile.

```twig
${twig:addNewLine(record.adr_two_street)}${twig:addNewLine(record.adr_two_street2)}${twig:record.adr_two_postalcode} ${twig:addNewLine(record.adr_two_locality)}${twig:addNewLine(record.adr_two_countryname)}
```

!!! note "Hinweis"

    Steht im Template nach einem Platzhalter ein Umbruch (`Enter`) oder ein weicher Umbruch (`Shift` + `Enter`), wird bei leerem Wert eine Leerzeile ausgegeben. Deshalb die Umbrüche mit `addNewLine` erzeugen.

### config

`config(name, app = 'Tinebase')` gibt den Wert einer Konfiguration der Anwendung `app` aus. Verfügbar sind nur Konfigurationen, die für die Oberfläche oder für Vorlagen freigegeben sind.

```twig
{{ config('branding_title') }}
```

### dateFormat

`dateFormat(datum, format)` übersetzt und formatiert ein Datum in die Sprache der Person (oder - je nach Export - des Datensatzes).

- `'date'`, `'time'` oder `'datetime'` geben das Format der Sprache aus.
- Sonst kann das Format frei mit [ISO-Formatcodes](https://unicode-org.github.io/icu/userguide/format_parse/datetime/#datetime-format-syntax) angegeben werden.
- Ein leerer Wert gibt einen leeren Text aus.

```twig
{{ dateFormat(record.dtstart, 'date') }}
{{ dateFormat(record.dtstart, 'dd MMMM YYYY') }}
{{ dateFormat(export.groupdata, 'EEEE dd. MMMM YYYY') }}
```

### filterBySubProperty

`filterBySubProperty(liste, feld, unterfeld, wert)` gibt die Datensätze einer Liste zurück, deren verknüpfter Datensatz in `feld` im `unterfeld` den `wert` hat.

```twig
{% for relation in filterBySubProperty(record.relations, 'related_record', 'org_name', 'Musterfirma') %}
    {{ relation.related_record.n_fn }}
{% endfor %}
```

### findBySubProperty

`findBySubProperty(liste, feld, unterfeld, wert)` wie `filterBySubProperty`, gibt aber nur den ersten passenden Datensatz zurück (oder nichts).

```twig
{{ findBySubProperty(record.relations, 'related_record', 'org_name', 'Musterfirma').related_record.n_fn }}
```

### formatMessage

`formatMessage(text, variablen)` übersetzt einen Text mit Variablen ([ICU-Nachrichtenformat](https://unicode-org.github.io/icu/userguide/format_parse/messages/)).

```twig
{{ formatMessage('Payable within {days} days without deduction.', {'days': record.credit_term}) }}
{{ formatMessage('plus { tax }% tax', {'tax': record.id}) }}
```

### getCountryByCode

`getCountryByCode(code)` gibt den Namen des Landes zu einem Ländercode (z.B. `DE`) in der Sprache des Exports aus. Ist der Code unbekannt, wird er selbst ausgegeben.

```twig
{{ getCountryByCode(record.adr_one_countryname) }}
```

### getSize

`getSize(bytes, einheit = null)` gibt eine Dateigröße lesbar aus, z.B. `1.50 MB`. Mit `einheit` (z.B. `'kB'`, `'MB'` oder binär `'MiB'`) wird immer diese Einheit verwendet.

```twig
{{ getSize(record.size) }}
```

### setStaticData, getStaticData

`setStaticData(name, wert)` merkt sich einen Wert, `getStaticData(name)` gibt ihn später in der Vorlage wieder aus - z.B. um einen Wert aus dem Kopf der Vorlage in der Fußzeile zu verwenden.

```twig
{{ setStaticData('var_n', record.document_number) }}
{{ setStaticData('var_number', record.document_number ?: record.document_proforma_number) }}
{{ setStaticData('var_date', dateFormat(record.date, 'dd.MM.YYYY')) }}

{{ getStaticData('var_number') }}
```

### keyField

`keyField(app, schlüsselfeld, wert, sprache = null)` gibt den übersetzten Anzeigenamen eines Schlüsselfeld-Werts aus, z.B. „Bestätigt“ statt `CONFIRMED`.

```twig
{{ keyField('Calendar', 'eventStatus', record.status) }}
```

### localizeString

`localizeString(übersetzungen, sprache = null)` wählt aus den Übersetzungen eines Felds (z.B. mehrsprachige Bezeichnungen) die in der Sprache des Exports aus, sonst die englische.

```twig
{{ localizeString(record.name) }}
```

### ngettext

`ngettext(einzahl, mehrzahl, anzahl)` übersetzt die passende Form zur Anzahl.

```twig
{{ record.quantity }} {{ ngettext('Position', 'Positions', record.quantity) }}
```

### relationTranslateModel

`relationTranslateModel(model)` gibt den Namen der Art eines verknüpften Datensatzes aus, z.B. „Kontakt“ für `Addressbook_Model_Contact`.

```twig
{% for relation in record.relations %}
    {{ relationTranslateModel(relation.related_model) }}: {{ relation.related_record.getTitle() }}
{% endfor %}
```

### renderMarkdown

`renderMarkdown(text, breaks = null)` gibt Text mit Markdown formatiert aus, z.B. ein Markdown-Feld wie die Beschreibung. Formatiert wird nur in Word-Exporten (docx), sonst wird der Text unverändert ausgegeben. `breaks` ist optional: `true` / `false` legt fest, ob ein einfacher Zeilenumbruch ein Zeilenumbruch ist (siehe unten), ohne Angabe gilt die Einstellung der Installation. Unterstützt werden nur:

- Überschriften: eine Zeile, unterstrichen mit `===` (Ebene 1) oder `---` (Ebene 2) - fett und größer als der Text des Platzhalters
- Aufzählungen: Zeilen, die mit `- `, `* ` oder `+ ` beginnen, eingerückt für Unterpunkte
- nummerierte Listen: Zeilen, die mit `1. ` oder `1) ` beginnen, eingerückt für Unterpunkte; gezählt wird ab der Nummer des ersten Punkts
- Zitate: Zeilen, die mit `>` beginnen, werden mit einem Tabulator eingerückt (`>>` doppelt); darin können auch Listen stehen
- fett: `**Text**` oder `__Text__`
- kursiv: `*Text*` oder `_Text_`
- unterstrichen: `<u>Text</u>`
- durchgestrichen: `~~Text~~`

Alles andere (Überschriften, Links, Tabellen, Code …) bleibt Text. Schrift und Größe des Platzhalters im Template bleiben erhalten.

Zeilenumbrüche und Absätze:

- Ein Zeilenumbruch bleibt ein Zeilenumbruch, wie in der Anzeige im Web-Client. Ein `\` oder zwei Leerzeichen am Ende der Zeile (der "harte" Zeilenumbruch von Markdown) sind ebenfalls ein Zeilenumbruch, der `\` wird nicht ausgegeben.
- Ist die Einstellung "Zeilenumbrüche" für das Feld aus (siehe unten), gilt der CommonMark-Standard: ein einfacher Zeilenumbruch ist ein Leerzeichen, nur `\` oder zwei Leerzeichen am Zeilenende sind ein Zeilenumbruch.
- Eine Leerzeile beginnt einen neuen Absatz. Jeder Absatz bekommt die Eigenschaften des Absatzes im Template, in dem der Platzhalter steht (Formatvorlage, Einzug, Ausrichtung …).
- Abstand zwischen den Absätzen: der Wert "Abstand nach" des Template-Absatzes, wenn er direkt am Absatz eingestellt und größer als 0 ist (Absatz → Einzüge und Abstände → Abstand nach). Sonst sind es 4 pt. Ein Abstand aus der Absatzformatvorlage wird dafür nicht verwendet, ebenso wenig ein Abstand von 0.
- Nach dem letzten Absatz gilt der Abstand des Template-Absatzes, wie ohne Markdown.
- Listenpunkte haben keinen Abstand zueinander, und auch nicht zum Text direkt davor oder danach (ohne Leerzeile).

```twig
${twig:renderMarkdown(record.description)}
```

Den Abstand zwischen den Absätzen der Beschreibung auf 6 pt setzen: im Template den Absatz mit dem Platzhalter markieren, Absatz → Einzüge und Abstände → Abstand nach: 6 pt. Dieser Abstand steht dann auch nach dem letzten Absatz.

Einstellung "Zeilenumbrüche" (Tinebase-Konfiguration `markdown`): ob ein einfacher Zeilenumbruch in Markdown-Feldern ein Zeilenumbruch ist (`breaks`, Standard: `true`, wie in GitHub-Kommentaren) oder ein Leerzeichen (`false`, CommonMark). Sie gilt für alle Darstellungen: Web-Client, Editor, Word-Exporte, HTML-Mails und Tabellen-Exporte. Unter `breaksOverrides` lässt sie sich pro Anwendung, Modell oder Feld abweichend festlegen; die genaueste Angabe gilt, auch vor einer Voreinstellung im Modell. Beispiel:

```sh
php setup.php --setconfig -- configkey=markdown configvalue='{"breaks":true,"breaksOverrides":{"Sales":false,"Sales_Model_Document_Boilerplate.boilerplate":true}}'
```

### renderMarkdownField

`renderMarkdownField(datensatz, feld, model = null)` wie `renderMarkdown`, für ein Markdown-Feld eines Datensatzes: mit der Einstellung "Zeilenumbrüche" genau dieses Felds (`renderMarkdown` kennt das Feld nicht und nimmt die Einstellung der Installation). `model` ist nur nötig, wenn der Datensatz kein Record-Objekt ist.

```twig
${twig:renderMarkdownField(record, 'description')}
```

### renderModel

`renderModel(model)` gibt den Namen einer Datensatz-Art aus, z.B. `Contact` für `Addressbook_Model_Contact` - meist zusammen mit `translate`.

```twig
{{ translate(renderModel('Addressbook_Model_Contact')) }}
```

### renderTags

`renderTags(tags)` gibt die Tags eines Datensatzes als Text aus, getrennt durch Kommas.

```twig
{{ renderTags(record.tags) }}
```

### renderTitle

`renderTitle(datensatz, model)` gibt den Titel eines Datensatzes aus - so, wie er in tine angezeigt wird. Ist der Wert nur ein Datensatz-Array, wird er mit `model` als Datensatz behandelt.

```twig
{{ renderTitle(record.customer_id, 'Sales_Model_Document_Customer') }}
```

### sanitizeFileName

`sanitizeFileName(text)` entfernt die Zeichen, die in Dateinamen nicht erlaubt sind (`/ \ : * ? " < > |`). Gedacht für Vorlagen von Dateinamen, z.B. des Belegdrucks einer Rechnung.

```twig
{{ sanitizeFileName(document.document_number ~ '_' ~ document.customer_id.name) }}.pdf
```

### translate

`translate(text)` übersetzt einen Text in die Sprache der Person (oder - je nach Export - des Datensatzes). `_(text)` ist eine Kurzform.

```twig
{{ translate('Customer Number') }}
{{ translate(record.getConfiguration().recordName)|upper }}
```

!!! note "Hinweis"

    Soll übersetzter Text anders formatiert werden (z.B. in GROSSBUCHSTABEN), muss die Formatierung im Platzhalter stehen, z.B. mit dem Filter `upper`.

### Funktionen einzelner Exporte

| Funktion | Export | Zweck |
|----------|--------|-------|
| `attendeeType(teilnehmer, sprache = null)` | Kalender (docx) | Art der Teilnehmenden, z.B. „Benutzer*in“ oder „Ressource“ |
| `listType(liste, sprache = null)` | Adressbuch-Listen (xlsx) | Art der Liste |

`jsInclude` und `getMimeIconCls` sind für interne Seiten von tine (z.B. Freigabe-Links) und in Exporten nicht nötig.

Filter
---
Neben den im Twig-Standard enthaltenen [Filtern](https://twig.symfony.com/doc/2.x/filters/index.html) sind diese Filter verfügbar:

| Filter | Zweck |
|--------|-------|
| [`accountLoginChars`](#accountloginchars) | nur Zeichen, die in Benutzernamen erlaubt sind |
| [`preg_replace`](#preg_replace) | suchen und ersetzen mit regulären Ausdrücken |
| [`removeSpace`](#removespace) | Leerzeichen entfernen |
| [`toRomanNumber`](#toromannumber) | Zahl als römische Zahl |
| [`transliterate`](#transliterate) | Umlaute und Sonderzeichen in ASCII umschreiben |
| `localizeddate`, `localizednumber`, `localizedcurrency` | Datum, Zahl und Betrag in der Sprache des Exports, siehe [Erweiterungen](#erweiterungen) |

### accountLoginChars

Entfernt alle Zeichen außer Buchstaben, Ziffern und `- _ . @ +` - z.B. um aus einem Namen einen Benutzernamen zu bilden.

```twig
{{ (record.n_given ~ '.' ~ record.n_family)|lower|transliterate|accountLoginChars }}
```

### preg_replace

`text|preg_replace(muster, ersetzung, limit = -1)` sucht und ersetzt mit regulären Ausdrücken, siehe [preg_replace](https://www.php.net/preg_replace).

```twig
{{ record.document_number|preg_replace('/[^0-9]/', '') }}
```

### removeSpace

Entfernt alle Leerzeichen aus einem Text.

```twig
{{ record.iban|removeSpace }}
```

### toRomanNumber

Gibt eine Zahl als römische Zahl aus, z.B. `XIV`.

```twig
{{ record.pos_number|toRomanNumber }}
```

### transliterate

Schreibt Umlaute und Sonderzeichen in ASCII-Zeichen um, z.B. `Müller` zu `Mueller`.

```twig
{{ record.n_family|transliterate }}
```

Erweiterungen
---
Diese Twig-Erweiterungen sind immer geladen:

| Erweiterung | Filter / Funktionen |
|-------------|---------------------|
| [Intl](https://github.com/twigphp/Twig-extensions/blob/master/doc/intl.rst) | Filter `localizeddate`, `localizednumber`, `localizedcurrency` |
| [Html](https://twig.symfony.com/doc/2.x/filters/data_uri.html) | Filter `data_uri`, Funktion `html_classes` |
| [CssInliner](https://twig.symfony.com/doc/2.x/filters/inline_css.html) | Filter `inline_css` (für E-Mails) |
| Bootstrap-E-Mail | Filter `bootstrap_email` (interne E-Mail-Vorlagen) |

```twig
{{ record.dtstart|localizeddate('medium', 'none') }}
{{ record.gross_sum|localizedcurrency('EUR') }}
```

!!! note "Hinweis"

    Vorlagen laufen in der Sandbox von Twig. Funktionen, die an Filter wie `filter`, `map` oder `sort` übergeben werden, müssen deshalb Pfeilfunktionen sein, z.B. `record.positions|filter(p => p.quantity > 0)`.
