# Calendar CLI

This document describes the usage of the tine Groupware CLI (`tine20.php`).

## exportVCalendar

### Description
Exports all events of one or more calendars in ICS format, one file per calendar.

The export runs with the grants of the user given with `--username`, like an export in the web client - the admin
right does not change this. Events of calendars without `exportGrant` are not exported, and events marked as private
are left out without notice, unless the user is organizer / attendee or has the `privateGrant` on the calendar. See
[Export all events (including private ones)](../howto/tine20AdminCalendar.md#frage-wie-exportiere-ich-alle-termine-auch-private).

### Usage Example
```
php tine20.php --username "tine20admin" --password "tine20password" \
--method Calendar.exportVCalendar -- container_id=CALID filename=/my/export/file.ics

php tine20.php --username "tine20admin" --password "tine20password" \
--method Calendar.exportVCalendar -- type=personal path=/my/export/path
```

### Params
* `container_id` - id(s) of the calendars, comma separated
* `type` - `personal` or `shared`: all personal / shared calendars the user can read (instead of `container_id`)
* `path` - directory of the files (default: temp dir of tine). The files are named
  `<login name of the owner>_<first 8 chars of the calendar id>.ics` (`shared_...` for shared calendars).
* `filename` - file name, for a single calendar (instead of `path`)
* `stdout=1` - write to stdout instead of a file
* `fm_path` - copy the files into this Filemanager folder
* `maxfilesize` - bigger exports are split into several files (`...n2.ics`, `...n3.ics`, ...), default 10 MB
  (in bytes, `0` = no split)

No file is written for a calendar without (exportable) events.

## Calendar.import

### Description
Import all events of a calendar in ICS format.

### Usage Example
php tine20.php --username "tine20admin" --password "tine20password" \
--method=Calendar.import plugin=Calendar_Import_Ical importContainerId=123   calendarWithID123Events.ics

## Calendar.addScheduledHolidayImport

### Description
Adds two scheduled tasks that import the public and the school holidays of a region from openholidaysapi.org into
the shared calendar "Holidays NAME" (translated). Needs the admin right of Calendar. See
[Holiday calendars and their scheduled imports](../howto/tine20AdminHolidayImports.md).

### Usage Example
php tine20.php --username "tine20admin" --password "tine20password" \
--method=Calendar.addScheduledHolidayImport -- name=Bayern iso=DE-BY

### Params
name (part of the task and calendar names) / iso (ISO 3166-2 code of the region)
