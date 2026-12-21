#!/bin/sh
# The MySQL lookup tables of postfix, with the queries of tine-dev's postfix image 1.0.0 (its confd templates), then
# postfix in the foreground. MYSQL_HOST, MYSQL_USER and MYSQL_PASSWORD come from the variables of the CI job, MYSQL_DB
# from the image.
set -e

for name in MYSQL_HOST MYSQL_DB MYSQL_USER MYSQL_PASSWORD; do
    eval "value=\${$name:-}"
    if [ -z "$value" ]; then
        echo "$0: $name is not set" >&2
        exit 1
    fi
done

sql_cf() {
    cat > "/etc/postfix/sql/$1" <<EOF
user     = ${MYSQL_USER}
password = ${MYSQL_PASSWORD}
hosts    = ${MYSQL_HOST}
dbname   = ${MYSQL_DB}
query    = $2
EOF
}

sql_cf sql-virtual_alias_maps_aliases.cf "SELECT destination FROM smtp_destinations WHERE source='%s'"
sql_cf sql-virtual_mailbox_domains.cf "SELECT DISTINCT 1 FROM smtp_destinations WHERE SUBSTRING_INDEX(source, '@', -1) = '%s';"
sql_cf sql-virtual_mailbox_maps.cf "SELECT 1 FROM smtp_users WHERE username='%s' AND forward_only=0"

if [ "${1:-}" = "--config-only" ]; then
    exit 0
fi

exec postfix start-fg
