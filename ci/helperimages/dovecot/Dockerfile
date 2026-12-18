# The dovecot of the CI test jobs (ci/gitlab-ci/abstract_jobs.yml, mail_service) and of tine-dev, without the delays of
# failed logins. The tests create their mail users inside their DB transaction: dovecot doesn't see them yet, the first
# logins fail, and every failure delayed the next logins (also successful ones) of the same IP by up to 15 s.
# Base: the dovecot image of tine-dev (dockerfiles/mailstack/dovecot there, its version in .version).
ARG BASE_IMAGE=ghcr.io/tine-groupware/tine-dev/dovecot:1.0.10
FROM ${BASE_IMAGE}

COPY ./ci/helperimages/dovecot/99-no-auth-delay.conf /etc/dovecot/conf.d/99-no-auth-delay.conf
