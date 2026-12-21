# The postfix of the CI test jobs (ci/gitlab-ci/abstract_jobs.yml, mail_service). Its config is the one of tine-dev's
# postfix image 1.0.0 (dockerfiles/mailstack/postfix of tine-dev, 2019), which the CI used so far as
# ${UTIL_REGISTRY}/postfix:1.0.0, but on Alpine 3.21: the image 1.0.0 is built on Alpine 3.10, whose MySQL client
# library can't load the plugin caching_sha2_password - the default authentication of MySQL 8 and the only one of
# MySQL 9. Postfix couldn't look up the domains / users / aliases in such a MySQL server ("Temporary lookup failure").
# The same as ci/helperimages/dovecot.
ARG ALPINE_IMAGE=alpine:3.21

FROM ${ALPINE_IMAGE}

RUN apk add --no-cache postfix postfix-mysql

# the settings of main.cf / master.cf of the image 1.0.0 (the paths stay the ones of the package), and the native host
# lookups that the CI set with the entrypoint of the service so far: the hosts of the services are in /etc/hosts, not in
# the DNS (https://gitlab.com/gitlab-org/gitlab-runner/issues/1042#note_144420147)
RUN postconf -e \
        'compatibility_level = 2' \
        'inet_protocols = ipv4' \
        'smtpd_tls_security_level = may' \
        'virtual_transport = lmtp:[dovecot]:24' \
        'virtual_mailbox_domains = mysql:/etc/postfix/sql/sql-virtual_mailbox_domains.cf' \
        'virtual_mailbox_maps = mysql:/etc/postfix/sql/sql-virtual_mailbox_maps.cf' \
        'virtual_alias_maps = mysql:/etc/postfix/sql/sql-virtual_alias_maps_aliases.cf' \
        'maillog_file = /dev/stdout' \
        'smtp_host_lookup = native' \
        'lmtp_host_lookup = native' \
    && postconf -M 'smtp/inet=smtp inet n - n - - smtpd -v' \
    && mkdir -p /etc/postfix/sql

# writes the MySQL lookup tables with the MYSQL_* variables and starts postfix (instead of confd of the image 1.0.0)
COPY ./ci/helperimages/postfix/docker-entrypoint.sh /root/docker-entrypoint.sh

# the database of the image 1.0.0 - MYSQL_HOST, MYSQL_USER and MYSQL_PASSWORD come from the variables of the test job
ENV MYSQL_DB=postfix

CMD ["/bin/sh", "/root/docker-entrypoint.sh"]
