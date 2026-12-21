# The dovecot of the CI test jobs (ci/gitlab-ci/abstract_jobs.yml, mail_service) and of tine-dev, without the delays of
# failed logins. The tests create their mail users inside their DB transaction: dovecot doesn't see them yet, the first
# logins fail, and every failure delayed the next logins (also successful ones) of the same IP by up to 15 s.
#
# The config is the one of tine-dev's dovecot image (dockerfiles/mailstack/dovecot there), but on Alpine 3.21:
# tine-dev's image is built on Alpine 3.10, whose MySQL client library can't load the plugin caching_sha2_password - the
# default authentication of MySQL 8 and the only one of MySQL 9. Dovecot couldn't log in to such a MySQL server.
# Alpine 3.21 is the newest Alpine with dovecot 2.3 (3.22 and later have dovecot 2.4, with another config syntax).
# Once tine-dev's image is built on it, this can be "FROM <tine-dev image>" plus the config below again.
ARG TINE_DEV_IMAGE=ghcr.io/tine-groupware/tine-dev/dovecot:1.0.10
ARG ALPINE_IMAGE=alpine:3.21

FROM ${TINE_DEV_IMAGE} AS tine-dev

FROM ${ALPINE_IMAGE}

# the packages of tine-dev's image
RUN apk add --no-cache dovecot dovecot-mysql dovecot-pop3d dovecot-lmtpd dovecot-pigeonhole-plugin gettext
RUN adduser -H -D vmail && mkdir /var/vmail && chown vmail:vmail /var/vmail
# the post-install of the dovecot package creates a self-signed certificate - make sure there is one
RUN test -s /etc/ssl/dovecot/server.pem || { \
        openssl req -new -x509 -nodes -days 3650 -subj "/CN=dovecot" \
            -out /etc/ssl/dovecot/server.pem -keyout /etc/ssl/dovecot/server.key \
        && chmod 0600 /etc/ssl/dovecot/server.key; }

# the config and the entrypoint of tine-dev's image, as the CI used them so far
COPY --from=tine-dev /etc/dovecot/ /etc/dovecot/
COPY --from=tine-dev /entrypoint.sh /entrypoint.sh

COPY ./ci/helperimages/dovecot/99-no-auth-delay.conf /etc/dovecot/conf.d/99-no-auth-delay.conf

CMD ["/entrypoint.sh"]
