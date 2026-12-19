Server Requirements
===================

General
-------

Generally {{ branding.title }} supports all officially supported PHP versions. For Database server [MySQL] or [MariaDB] is recommended.
Support for others has been discontinued.

### Overview

-   Docker-Runtime (see [Docker Engine])
-   Webserver (e. g. [Apache Webserver] or [NGINX Webserver])
    - NOTE: nginx is recommended - apache configuration is no longer updated
    - TODO add link to nginx configs
-   Database server: [MySQL] or [MariaDB], the versions of the release (see [Database versions](#database-versions))
-   [PHP], the versions of the release (see [PHP versions](#php-versions))

### Docker-Setup is recommended

see [DOCKER-QUICKSTART]

[DOCKER-QUICKSTART]: ../docker/DOCKER-QUICKSTART/

### Support for some Databases has been dropped

* Support for PGSQL has been dropped
* Support for Oracle has been dropped
* **MySQL** and **MariaDB**: only the versions of the release (see [Database versions](#database-versions))

### PHP versions

Each release supports the PHP versions of its `composer.json`.
Releases are supported until the release of the major version two years later (see [Releases](Releases.md)).

| Release | Released      | Supported until    | PHP versions                             |
|---------|---------------|--------------------|------------------------------------------|
| 2025.11 | 2025-11-19    | release of 2027.11 | 8.1 - 8.3                                |
| 2026.11 | 2026-11-19    | release of 2028.11 | 8.2 - 8.5 (8.5 from 8.5.4 on)            |
| 2027.11 | November 2027 | release of 2029.11 | 8.4 - 8.6 (planned)                      |
| 2028.11 | November 2028 | release of 2030.11 | 8.5 - the PHP version of 2027 (planned)  |

Use the newest PHP version of the range - the official Docker image of a release uses it too. The PHP project fixes
security issues of a PHP version until December 31 of the fourth year after its release
([supported versions](https://www.php.net/supported-versions.php)):

| PHP | Security fixes until |
|-----|----------------------|
| 8.1 | 2025-12-31           |
| 8.2 | 2026-12-31           |
| 8.3 | 2027-12-31           |
| 8.4 | 2028-12-31           |
| 8.5 | 2029-12-31           |
| 8.6 | 2030-12-31           |

So the oldest PHP versions of a release can lose their security fixes while the release is still supported (e.g.
PHP 8.1 of release 2025.11) - update PHP to a version that still gets them.

Rule for new releases: a release supports the PHP versions that get security fixes for at least one year after its
release, up to the PHP version released in the November before it.

### Database versions

Each release supports the MySQL and MariaDB versions that its CI tests (matrix tests):

| Release | MySQL    | MariaDB                  |
|---------|----------|--------------------------|
| 2025.11 | 8.0, 8.4 | 10.6, 10.11              |
| 2026.11 | 8.4, 9.7 | 10.6, 10.11, 11.8, 12.3  |

The development branch of the next release (2027.11) is tested with the versions of 2026.11. New LTS versions of
MySQL and MariaDB are added to the tests when they are released.

Both projects fix their LTS versions for some years only (MySQL: 8 years, MariaDB: 3 years, 5 years up to 11.4 -
see [MySQL](https://endoflife.date/mysql) and [MariaDB](https://endoflife.date/mariadb) on endoflife.date):

| Version       | Fixes until |
|---------------|-------------|
| MySQL 8.0     | 2026-04-30  |
| MySQL 8.4     | 2032-04-30  |
| MySQL 9.7     | 2034-04-30  |
| MariaDB 10.6  | 2026-07-06  |
| MariaDB 10.11 | 2028-02-16  |
| MariaDB 11.8  | 2028-06-04  |
| MariaDB 12.3  | June 2029   |

MySQL 8.0 and MariaDB 10.6 no longer get fixes. They are still tested for existing installations - update them to a
newer LTS version. MySQL Innovation releases and MariaDB rolling releases are not supported: each is maintained only
until the next one. The CI tests the newest of them as a preview.

Rule for new releases: a release supports the LTS versions of MySQL and MariaDB that still get fixes at its release, up
to the newest LTS version, and the LTS versions released while the release is supported.

### PHP Extensions

**Required**

-   json
-   gd
-   date
-   SPL
-   SimpleXML
-   ctype
-   dom
-   openssl
-   iconv
-   zip
-   xml
-   hash
-   mbstring
-   bcmath
-   intl

**Optional**

-   Redis
-   LDAP
-   Memcache

Client requirements
-------------------

### Supported browsers

Current versions of the following browsers on the date of the {{ branding.title }} release

-   Mozilla Firefox
-   Browser with Chrome engine (Microsoft Edge, Opera, Chromium, Brave, ...)
-   Apple Safari

For security reasons, we recommend always to use the latest version!

### ActiveSync Clients
- iOS Version 7 to 16
- Android Version 6 to 13

### WebDAV Clients
- OwnCloud Client Version 2.0 to 2.11
- Windows Explorer Windows 7 to 11
- macOS X Finder macOS X 10.7 to 12.x
- KDE Plasma Version 4.11 to 5.26
- Gnome/Nautilus Version 3.0 to 43
- CardBook (Thunderbird-Addon)

### CalDAV Clients

- Mozilla Thunderbird Version 38.0 to 102.4
- eM Client Version 7.0 to 8.0
- iCal macOS X 10.7 to 12.x
- Reminders/Erinnerungen macOS X 10.7 to 12.x
- iOS Version 7 to 16
- DAVx5 (former DavDroid) Version 1.5 to 4.2

Latest Release Notes
----------------------

Latest Release Notes:

``` title="RELEASENOTES"
--8<-- "tine20/RELEASENOTES"
```

[Apache Webserver]: https://httpd.apache.org/
[NGINX Webserver]: https://www.nginx.com/
[MySQL]: https://www.mysql.com/
[MariaDB]: https://mariadb.com/
[PHP]: https://www.php.net/
[Docker Engine]: https://docs.docker.com/engine/install/
