# Holiday calendars and their scheduled imports

tine keeps public holidays in two different places. Both are filled by scheduled imports from
[openholidaysapi.org](https://openholidaysapi.org), but they are independent of each other:

|                    | Bank holiday calendars (HumanResources)                                   | Holiday calendars (Calendar)                                                 |
|--------------------|----------------------------------------------------------------------------|------------------------------------------------------------------------------|
| What               | records "Bank Holiday Calendar" (`Tinebase_Model_BankHolidayCalendar`) with their holidays (`Tinebase_Model_BankHoliday`) | a shared calendar with one all-day event per holiday                         |
| Managed in         | CoreData → Bank Holiday Calendars (de: Feiertagskalender)                  | Calendar                                                                     |
| Used by            | HumanResources: contract field "Holiday Calendar", config "Default Holiday Calendar", working time reports, vacation / sick day calculation | users who want to see the holidays in their calendar                         |
| Import plugin      | `HumanResources_Import_OpenHolidaysApi`                                    | `Calendar_Import_OpenHolidaysApi`                                            |
| Holiday types      | public holidays                                                            | public holidays or school holidays (option `source`)                        |
| Scheduled tasks    | created automatically when HumanResources is installed: one per German state | not created automatically - CLI `Calendar.addScheduledHolidayImport` (since 2025.11) |

The bank holiday calendars are records of Tinebase, the scheduled tasks that fill them belong to HumanResources.
That's why the calendars can exist without any task that keeps them up to date - see
[troubleshooting](#bank-holiday-calendars-exist-but-there-are-no-scheduled-tasks).

## How the import works

``` mermaid
flowchart TB
    cron["system cron, every minute:<br>tine20.php --method=Tinebase.triggerAsyncEvents"] --> scheduler["Tinebase scheduler<br>(runs the due tasks)"]
    scheduler --> task["scheduler task with type 'Scheduled Import Task config'<br>(Admin_Model_SchedulerTask_Import)"]
    task --> plugin["import plugin with the options of the task<br>HumanResources_Import_OpenHolidaysApi / Calendar_Import_OpenHolidaysApi"]
    plugin -- "HTTPS GET" --> api["openholidaysapi.org"]
    plugin --> hr["bank holiday calendar<br>(CoreData)"]
    plugin --> cal["shared calendar<br>(Calendar)"]
```

* The scheduler needs the system cron, see [Scheduler](tine20AdminScheduler.md). The tasks are listed in
  Admin → Scheduler (de: Zeitplaner).
* The tine server (the container / host that runs the cron) needs outgoing HTTPS to `openholidaysapi.org`.
* The tasks created by tine run monthly (cron `23 4 28 * *`: 04:23 on the 28th). tine spreads night tasks
  (hour 0 to 6) automatically, so the minute and hour may differ in your installation.
* Each run imports the holidays from January 1st of the current year until December 31st two years later. A
  calendar is filled about two to three years ahead - if its task doesn't run, the calendar runs out of holidays and
  HumanResources counts the holidays of the following years as working days.
* Running an import again doesn't create duplicates: the id of an imported holiday is derived from the calendar and
  the id at openholidaysapi.org, so existing holidays are updated. Name and date of imported holidays are overwritten
  by every run. Holidays added manually are kept, holidays that are removed at openholidaysapi.org are not deleted.
* The target is either given by its id (option `calendarId`) or by its name (option `calendarName`). A calendar with
  that name is searched (exact match) and created if it doesn't exist - if you rename a calendar, the next run of a
  task with `calendarName` creates a new one with the old name.

## Bank holiday calendars (HumanResources)

When HumanResources is installed, tine creates one scheduled task per German state, named
`HR Bank Holiday Import <state>` (e.g. `HR Bank Holiday Import Bayern`). Each of them imports the public holidays of
its state into the bank holiday calendar `Feiertage <state>` (e.g. `Feiertage Bayern`). Installations that already
had HumanResources got the tasks with the update of HumanResources to 15.22 (2022.11). Uninstalling
HumanResources deletes the tasks (all tasks whose name starts with `HR Bank Holiday Import`), but not the bank
holiday calendars.

Options of `HumanResources_Import_OpenHolidaysApi`:

| Option         | Default                                   | Description                                                             |
|----------------|-------------------------------------------|-------------------------------------------------------------------------|
| `subdivision`  | (empty: the whole country)                | ISO 3166-2 code of the region, e.g. `DE-BY`                             |
| `country`      | `DE`                                      | ISO 3166-1 code of the country                                          |
| `language`     | `DE`                                      | language of the holiday names                                           |
| `calendarId`   |                                           | id of the bank holiday calendar to import into                          |
| `calendarName` | `Public Holidays <country> <subdivision>` | name of the bank holiday calendar (if `calendarId` is not given)        |
| `from`, `to`   | Jan 1st of this year, Dec 31st in 2 years | period to import (`YYYY-MM-DD`)                                         |

!!! note
    The importer sends the country code also as language code to openholidaysapi.org. This works for Germany
    (`DE`); for other countries check the result of a manual import first.

## Holiday calendars (Calendar)

The CLI command `Calendar.addScheduledHolidayImport` (since 2025.11, needs the admin right of Calendar) creates two
scheduled tasks for a region, `PublicHolidays Import <name>` and `SchoolHolidays Import <name>`. Both import into
the shared calendar `Holidays <name>` (translated, de: `Ferien <name>`), which is created on the first run:

``` sh
php tine20.php --method=Calendar.addScheduledHolidayImport --username=admin -- name=Bayern iso=DE-BY
```

`Calendar_Import_OpenHolidaysApi` has the same options as the HumanResources importer (with `calendarId` /
`calendarName` referring to a calendar) plus `source`: `PublicHolidays` (default) or `SchoolHolidays`.

## Troubleshooting

### Bank holiday calendars exist, but there are no scheduled tasks

Check Admin → Scheduler for tasks named `HR Bank Holiday Import ...`. Bank holiday calendars without a task are
not updated anymore. Possible reasons:

* the tasks were deleted in Admin → Scheduler (they are no system tasks)
* HumanResources was uninstalled - this deletes the tasks, but not the calendars
* the calendars were created manually or by the update of HumanResources to 15.21 (2022.11): it converted the holiday
  calendars of the contracts (until then normal calendars of the Calendar app) into bank holiday calendars with the
  name of the old calendar - no task imports into these calendars unless the names match

To find out until when a calendar has holidays: CoreData → Bank Holiday Calendars, open the calendar, sort the
holidays by date.

**Fix: create the task again** in Admin → Scheduler → add:

| Field                              | Value                                                                    |
|------------------------------------|--------------------------------------------------------------------------|
| Name                               | e.g. `HR Bank Holiday Import Bayern`                                     |
| Cron                               | e.g. `23 4 28 * *`                                                       |
| Application                        | HumanResources                                                           |
| Task type                          | Scheduled Import Task config (de: Geplante Importaufgabe konfigurieren) |
| Plugin                             | `HumanResources_Import_OpenHolidaysApi`                                  |
| Options                            | `{"subdivision": "DE-BY", "calendarName": "Feiertage Bayern"}`           |

Use exactly the name of the existing bank holiday calendar for `calendarName` (or its id as `calendarId`),
otherwise the task creates a new calendar and the contracts still use the old one. One task per calendar / region.

**Fill a calendar right away** (one-time import, e.g. after creating the task, or to check that the server reaches
openholidaysapi.org):

``` sh
php tine20.php --method=Tinebase.import --username=admin -- \
  plugin=HumanResources_Import_OpenHolidaysApi subdivision=DE-BY "calendarName=Feiertage Bayern"
```

### The task runs, but no holidays are imported

The import fails with `Could not load data from openholidaysapi.org` if the server can't reach the API (proxy,
firewall) or the API returns no holidays for the options (e.g. a wrong `subdivision`). Run the one-time import above
on the CLI to see the error, and check the tine log of the cron run.
