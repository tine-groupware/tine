# All Applications CLI

This document describes the usage of the tine Groupware CLI (`tine20.php`).

## appName.updateImportExportDefinition

### description ====
Used to update import/export definitions in the database by reading the configuration from a file.

### usage example
php tine20.php --username tine20admin --method Addressbook.updateImportExportDefinition importdefinition.xml

### params
(filenames)


## import 
Several apps support imports via appName.import. Available plugins for the app could be found in the appName/Import directory. In the plugin files you also find an $_options array with a list of possible options.

### usage examples
php tine20.php --method=Calendar.import --username=me -v plugin=Calendar_Import_Ical container_id=362 /path/to/Feiertage_DE.ics

php tine20.php --method=Addressbook.import --username=me -v definition=adb_tine_import_csv /path/to/contacts.csv

## setContainerGrants
This CLI function adds grants on containers of an application for users, groups or roles. The user running it needs
the admin right of the application.

Select the containers with `id`, `name` and / or `type`. Without any of them, the grants are set on **all** containers
of the application. Only containers the user running the command can read are found - containers of other users
without read grant are not changed (use Admin / Container in the web client for those).

### usage examples
```
php tine20.php --username admin --method=Calendar.setContainerGrants id=3339 accountId=15 accountType=group grants=readGrant
php tine20.php --username admin --method=Timetracker.setContainerGrants name="ta title" accountId=3039,3038 accountType=group grants=book_own,manage_billable overwrite=1
php tine20.php --username admin --method=Calendar.setContainerGrants -d type=shared accountId=15 grants=readGrant,exportGrant
```

### params
* `id` - id of the container
* `name` - containers whose name contains this string
* `type` - `personal` or `shared`
* `accountId` - id(s) of the users / groups / roles, comma separated
* `accountType` - `user` (default), `group`, `role` or `anyone`
* `grants` - comma separated, e.g. `readGrant`, `addGrant`, `editGrant`, `deleteGrant`, `exportGrant`, `syncGrant`,
  `adminGrant`; Calendar also `freebusyGrant`, `privateGrant`
* `overwrite=1` - replace **all** grants of the containers by the given ones (everybody else loses access). Default:
  the grants are added to the existing ones.
* `-d` - dry run: only shows how many containers would be changed

