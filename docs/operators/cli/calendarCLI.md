# Calendar CLI

This document describes the usage of the tine Groupware CLI (`tine20.php`).

## exportVCalendar

### Description
Exports all events of a calendar in ICS format.

### Usage Example
php tine20.php --username "tine20admin" --password "tine20password" \
--method Calendar.exportVCalendar -- container_id=CALID filename=/my/export/file.ics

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
