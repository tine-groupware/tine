ARG PHP_IMAGE=php8.5
ARG OS_BASE_IMAGE=os-base
ARG BASE_IMAGE=base
ARG DEPENDENCY_IMAGE=dependency
ARG SOURCE_IMAGE=source
ARG JSDEPENDENCY_IMAGE=jsdependency
ARG JSBUILD_IMAGE=jsbuild
ARG BUILD_IMAGE=build
ARG BUILT_IMAGE=built
ARG PACKAGING_IMAGE=packaging
ARG DOCKER_HUB_PROXY=""
# APT_UPDATE_OPTIONS (ARG of the stages with apt-get update): options of apt-get update, --error-on=any in release
# pipelines (.gitlab-ci.yml): then a package list that fails to download fails the build. Without it, apt-get update
# only warns about it, and the build installs from the lists it got - without the updates of that source.





# os-base stages: begin
# The PHP stages and the stage os-base install the OS packages of all images - nothing from the repo but apt-mirror and
# the sources lists. The CI builds the os-base image once and the other builds use it (job docker_build_os_base,
# ci/gitlab-ci/lib/scripts/docker_os_base.sh): its tag has a hash of the PHP stage of the image, the stage os-base and
# the files they copy. With --build-arg OS_BASE_IMAGE=<that image>, these stages skip their RUNs (the classic builder
# DOCKER_BUILDKIT=0 builds all stages before the target).
FROM ${DOCKER_HUB_PROXY}library/ubuntu:noble AS php8.2
ARG APT_MIRROR=""
ARG APT_MIRROR_UNSUPPORTED_CODENAME=""
ARG APT_UPDATE_OPTIONS=""
# PHP_IMAGE: the classic builder (DOCKER_BUILDKIT=0) builds all stages before the target, also the PHP versions
# not needed - their packages are only installed for the PHP_IMAGE of the build
ARG PHP_IMAGE
ARG OS_BASE_IMAGE
COPY ci/dockerimage/scripts/apt-mirror /usr/local/bin/apt-mirror
COPY ci/dockerimage/sources.list.d/noble.list.save /etc/apt/sources.list.d/ubuntu-mirror.list.save
RUN if [ "${PHP_IMAGE}" != "php8.2" ]; then echo "php8.2 not needed for PHP_IMAGE ${PHP_IMAGE}, skipped"; exit 0; fi \
 && if [ "${OS_BASE_IMAGE}" != "os-base" ]; then echo "php8.2 not needed, os-base is prebuilt: ${OS_BASE_IMAGE}"; exit 0; fi \
 && apt-mirror activate \
 && apt-get update ${APT_UPDATE_OPTIONS} \
 && apt-get -y install lsb-release ca-certificates curl \
 && curl -sSLo /tmp/debsuryorg-archive-keyring.deb https://packages.sury.org/debsuryorg-archive-keyring.deb \
 && dpkg -i /tmp/debsuryorg-archive-keyring.deb \
 && sh -c 'echo "deb [signed-by=/usr/share/keyrings/deb.sury.org-php.gpg] https://packages.sury.org/php/ $(lsb_release -sc) main" > /etc/apt/sources.list.d/php.list' \
 && apt-mirror activate \
 && apt-get update ${APT_UPDATE_OPTIONS} \
 && DEBIAN_FRONTEND=noninteractive TZ=Etc/UTC apt-get install -y \
    php8.2 \
    php8.2-apcu \
    php8.2-bcmath \
    php8.2-curl \
    php8.2-fpm \
    php8.2-gd \
    php8.2-igbinary \
    php8.2-imagick \
    php8.2-intl \
    php8.2-ldap \
    php8.2-mbstring \
    php8.2-mysql \
    php8.2-phpdbg \
    php8.2-redis \
    php8.2-soap \
    php8.2-xml \
    php8.2-yaml \
    php8.2-zip \
    tzdata-legacy \
 && rm -rf /var/lib/apt/lists/* \
 && apt-mirror deactivate \
 && ln -s /etc/php/8.2 /etc/php/default \
 && ln -s /usr/sbin/php-fpm8.2 /usr/sbin/php-fpm \
 && echo "php8.2" > /etc/php/container-php-package-name




FROM ${DOCKER_HUB_PROXY}library/ubuntu:noble AS php8.3
ARG APT_MIRROR=""
ARG APT_MIRROR_UNSUPPORTED_CODENAME=""
ARG APT_UPDATE_OPTIONS=""
# PHP_IMAGE: the classic builder (DOCKER_BUILDKIT=0) builds all stages before the target, also the PHP versions
# not needed - their packages are only installed for the PHP_IMAGE of the build
ARG PHP_IMAGE
ARG OS_BASE_IMAGE
COPY ci/dockerimage/scripts/apt-mirror /usr/local/bin/apt-mirror
COPY ci/dockerimage/sources.list.d/noble.list.save /etc/apt/sources.list.d/ubuntu-mirror.list.save
RUN if [ "${PHP_IMAGE}" != "php8.3" ]; then echo "php8.3 not needed for PHP_IMAGE ${PHP_IMAGE}, skipped"; exit 0; fi \
 && if [ "${OS_BASE_IMAGE}" != "os-base" ]; then echo "php8.3 not needed, os-base is prebuilt: ${OS_BASE_IMAGE}"; exit 0; fi \
 && apt-mirror activate \
 && apt-get update ${APT_UPDATE_OPTIONS} \
 && apt-get -y install lsb-release ca-certificates curl \
 && curl -sSLo /tmp/debsuryorg-archive-keyring.deb https://packages.sury.org/debsuryorg-archive-keyring.deb \
 && dpkg -i /tmp/debsuryorg-archive-keyring.deb \
 && sh -c 'echo "deb [signed-by=/usr/share/keyrings/deb.sury.org-php.gpg] https://packages.sury.org/php/ $(lsb_release -sc) main" > /etc/apt/sources.list.d/php.list' \
 && apt-mirror activate \
 && apt-get update ${APT_UPDATE_OPTIONS} \
 && DEBIAN_FRONTEND=noninteractive TZ=Etc/UTC apt-get install -y \
    php8.3 \
    php8.3-apcu \
    php8.3-bcmath \
    php8.3-curl \
    php8.3-fpm \
    php8.3-gd \
    php8.3-igbinary \
    php8.3-imagick \
    php8.3-intl \
    php8.3-ldap \
    php8.3-mbstring \
    php8.3-mysql \
    php8.3-phpdbg \
    php8.3-redis \
    php8.3-soap \
    php8.3-xml \
    php8.3-yaml \
    php8.3-zip \
    tzdata-legacy \
 && rm -rf /var/lib/apt/lists/* \
 && apt-mirror deactivate \
 && ln -s /etc/php/8.3 /etc/php/default \
 && ln -s /usr/sbin/php-fpm8.3 /usr/sbin/php-fpm \
 && echo "php8.3" > /etc/php/container-php-package-name




FROM ${DOCKER_HUB_PROXY}library/ubuntu:noble AS php8.4
ARG APT_MIRROR=""
ARG APT_MIRROR_UNSUPPORTED_CODENAME=""
ARG APT_UPDATE_OPTIONS=""
# PHP_IMAGE: the classic builder (DOCKER_BUILDKIT=0) builds all stages before the target, also the PHP versions
# not needed - their packages are only installed for the PHP_IMAGE of the build
ARG PHP_IMAGE
ARG OS_BASE_IMAGE
COPY ci/dockerimage/scripts/apt-mirror /usr/local/bin/apt-mirror
COPY ci/dockerimage/sources.list.d/noble.list.save /etc/apt/sources.list.d/ubuntu-mirror.list.save
RUN if [ "${PHP_IMAGE}" != "php8.4" ]; then echo "php8.4 not needed for PHP_IMAGE ${PHP_IMAGE}, skipped"; exit 0; fi \
 && if [ "${OS_BASE_IMAGE}" != "os-base" ]; then echo "php8.4 not needed, os-base is prebuilt: ${OS_BASE_IMAGE}"; exit 0; fi \
 && apt-mirror activate \
 && apt-get update ${APT_UPDATE_OPTIONS} \
 && DEBIAN_FRONTEND=noninteractive TZ=Etc/UTC  apt-get -y install lsb-release ca-certificates curl \
 && curl -sSLo /tmp/debsuryorg-archive-keyring.deb https://packages.sury.org/debsuryorg-archive-keyring.deb \
 && dpkg -i /tmp/debsuryorg-archive-keyring.deb \
 && sh -c 'echo "deb [signed-by=/usr/share/keyrings/deb.sury.org-php.gpg] https://packages.sury.org/php/ $(lsb_release -sc) main" > /etc/apt/sources.list.d/php.list' \
 && apt-mirror activate \
 && apt-get update ${APT_UPDATE_OPTIONS} \
 && DEBIAN_FRONTEND=noninteractive TZ=Etc/UTC apt-get install -y \
    php8.4 \
    php8.4-apcu \
    php8.4-bcmath \
    php8.4-curl \
    php8.4-fpm \
    php8.4-gd \
    php8.4-igbinary \
    php8.4-imagick \
    php8.4-intl \
    php8.4-ldap \
    php8.4-mbstring \
    php8.4-mysql \
    php8.4-phpdbg \
    php8.4-redis \
    php8.4-soap \
    php8.4-xml \
    php8.4-yaml \
    php8.4-zip \
    tzdata-legacy \
 && rm -rf /var/lib/apt/lists/* \
 && apt-mirror deactivate \
 && ln -s /etc/php/8.4 /etc/php/default \
 && ln -s /usr/sbin/php-fpm8.4 /usr/sbin/php-fpm \
 && echo "php8.4" > /etc/php/container-php-package-name




FROM ${DOCKER_HUB_PROXY}library/ubuntu:resolute AS php8.5
ARG APT_MIRROR=""
ARG APT_MIRROR_UNSUPPORTED_CODENAME=""
ARG APT_UPDATE_OPTIONS=""
# PHP_IMAGE: the classic builder (DOCKER_BUILDKIT=0) builds all stages before the target, also the PHP versions
# not needed - their packages are only installed for the PHP_IMAGE of the build
ARG PHP_IMAGE
ARG OS_BASE_IMAGE
COPY ci/dockerimage/scripts/apt-mirror /usr/local/bin/apt-mirror
COPY ci/dockerimage/sources.list.d/resolute.list.save /etc/apt/sources.list.d/ubuntu-mirror.list.save
RUN if [ "${PHP_IMAGE}" != "php8.5" ]; then echo "php8.5 not needed for PHP_IMAGE ${PHP_IMAGE}, skipped"; exit 0; fi \
 && if [ "${OS_BASE_IMAGE}" != "os-base" ]; then echo "php8.5 not needed, os-base is prebuilt: ${OS_BASE_IMAGE}"; exit 0; fi \
 && apt-mirror activate \
 && apt-get update ${APT_UPDATE_OPTIONS} \
 && apt-get -y install lsb-release ca-certificates curl \
 && curl -sSLo /tmp/debsuryorg-archive-keyring.deb https://packages.sury.org/debsuryorg-archive-keyring.deb \
 && dpkg -i /tmp/debsuryorg-archive-keyring.deb \
 && sh -c 'echo "deb [signed-by=/usr/share/keyrings/deb.sury.org-php.gpg] https://packages.sury.org/php/ $(lsb_release -sc) main" > /etc/apt/sources.list.d/php.list' \
 && apt-mirror activate \
 && apt-get update ${APT_UPDATE_OPTIONS} \
 && DEBIAN_FRONTEND=noninteractive TZ=Etc/UTC apt-get install -y \
    php8.5 \
    php8.5-apcu \
    php8.5-bcmath \
    php8.5-curl \
    php8.5-fpm \
    php8.5-gd \
    php8.5-igbinary \
    php8.5-imagick \
    php8.5-intl \
    php8.5-ldap \
    php8.5-mbstring \
    php8.5-mysql \
    php8.5-phpdbg \
    php8.5-redis \
    php8.5-soap \
    php8.5-xml \
    php8.5-yaml \
    php8.5-zip \
    tzdata-legacy \
 && rm -rf /var/lib/apt/lists/* \
 && apt-mirror deactivate \
 && ln -s /etc/php/8.5 /etc/php/default \
 && ln -s /usr/sbin/php-fpm8.5 /usr/sbin/php-fpm \
 && echo "php8.5" > /etc/php/container-php-package-name




FROM ${PHP_IMAGE} AS os-base
ARG TINE20ROOT=/usr/share
ENV TINE20ROOT=$TINE20ROOT
ARG APT_MIRROR=""
ARG APT_MIRROR_UNSUPPORTED_CODENAME=""
ARG APT_UPDATE_OPTIONS=""
ARG OS_BASE_IMAGE
# todo: install nginx brotli
# dist-upgrade: the packages of the ubuntu image and of the PHP stage are updated too, so the update check of
# docker_build_os_base (apt list --upgradable) finds only updates released after the build
# tika: the latest patch version of tika 3.2.* - its version goes to /usr/local/share/tika.version for the update check
# of docker_build_os_base
RUN if [ "${OS_BASE_IMAGE}" != "os-base" ]; then echo "os-base is prebuilt: ${OS_BASE_IMAGE}, skipped"; exit 0; fi \
 && apt-mirror activate \
 && apt-get update ${APT_UPDATE_OPTIONS} \
 && DEBIAN_FRONTEND=noninteractive apt-get -y -o APT::Get::Always-Include-Phased-Updates=true dist-upgrade \
 && apt-get install -y \
    busybox \
    default-jre \
    gettext \
    jq \
    mysql-client \
    netcat-openbsd \
    nginx \
    supervisor \
    tnef \
    gnupg \
    cron \
    tesseract-ocr \
    tesseract-ocr-deu \
 && rm -rf /var/lib/apt/lists/* \
 && apt-mirror deactivate \
 && mkdir /usr/local/busybox \
 && busybox --install /usr/local/busybox \
 && tika_version=$(curl https://archive.apache.org/dist/tika/ | grep -oh '<a href="3.2.[0123456789]*/">' | sort -V | tail -n 1 | cut -d '"' -f 2 | cut -d / -f 1) \
 && curl https://archive.apache.org/dist/tika/${tika_version}/tika-app-${tika_version}.jar --output /usr/local/bin/tika.jar \
 && echo $(curl https://archive.apache.org/dist/tika/${tika_version}/tika-app-${tika_version}.jar.sha512) /usr/local/bin/tika.jar | sha512sum -c \
 && echo ${tika_version} > /usr/local/share/tika.version \
 && addgroup --system -gid 150 tine20 \
 && adduser --system --no-create-home --disabled-password --shell /bin/bash --gecos "tine20 user" --ingroup tine20 --uid 150 tine20 \
 && mkdir -p /etc/tine20/conf.d \
 && mkdir -p /etc/gomplate \
 && mkdir -p /etc/supervisor.d \
 && mkdir -p /var/log/tine20 \
 && mkdir -p /var/lib/tine20/files \
 && mkdir -p /var/lib/tine20/tmp \
 && mkdir -p /var/lib/tine20/caching \
 && mkdir -p /var/lib/tine20/sessions \
 && mkdir -p /var/run/tine20 \
 && mkdir -p /run/nginx \
 # todo: use sites-enabled instead of http. # rm -r /etc/nginx/http.d \
 && rm /etc/nginx/nginx.conf \
 && mkdir -p /etc/nginx/conf.d/ \
 && mkdir -p /etc/nginx/http.d/ \
 && mkdir -p /etc/nginx/snippets/ \
 && mkdir -p ${TINE20ROOT}/tine20 \
 && touch /var/log/tine20/tine20.log \
 && chown tine20:tine20 /var/log/tine20 \
 && chown tine20:tine20 /var/lib/tine20/files \
 && chown tine20:tine20 /var/lib/tine20/caching \
 && chown tine20:tine20 /var/lib/tine20/sessions \
 && chown tine20:tine20 /var/lib/tine20/tmp \
 && chown tine20:tine20 /var/lib/nginx \
 && chown tine20:tine20 /var/log/tine20/tine20.log
ENV PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin:/usr/local/busybox
# os-base stages: end

FROM ${DOCKER_HUB_PROXY}hairyhenderson/gomplate:stable-alpine AS gomplate

FROM ${OS_BASE_IMAGE} AS base
ARG TINE20ROOT=/usr/share
ENV TINE20ROOT=$TINE20ROOT
COPY --from=gomplate /bin/gomplate /usr/bin/gomplate
COPY ci/dockerimage/gomplate/config.yaml /etc/gomplate/config.yaml
COPY ci/dockerimage/gomplate/templates/ /etc/gomplate/templates
COPY etc/tine20/config.inc.php.mpl /etc/gomplate/templates/config.inc.php.tmpl
COPY etc/nginx/sites-available/tine20.conf.mpl /etc/gomplate/templates/nginx-vhost.conf.tmpl
COPY etc/tine20/actionQueue.ini.tmpl /etc/gomplate/templates/actionQueue.ini.tmpl
COPY etc/tine20/actionQueueLR.ini /etc/tine20/actionQueueLR.ini
COPY etc/nginx/conf.d/ /etc/nginx/conf.d
COPY etc/nginx/snippets /etc/nginx/snippets
COPY ci/dockerimage/supervisor.d/supervisord.conf /etc/supervisor/supervisord.conf
COPY ci/dockerimage/supervisor.d/nginx.ini /etc/supervisor/conf.d/
COPY ci/dockerimage/supervisor.d/crond.ini /etc/supervisor/conf.d/
COPY ci/dockerimage/supervisor.d/php-fpm.ini /etc/supervisor/conf.d/
COPY ci/dockerimage/supervisor.d/worker.ini /etc/supervisor/conf.d/
COPY ci/dockerimage/supervisor.d/workerLR.ini /etc/supervisord/conf.d/
COPY ci/dockerimage/scripts/* /usr/local/bin/
VOLUME [ "/var/lib/tine20/", "/var/log/" ]
WORKDIR ${TINE20ROOT}
ENV TINE20ROOT=${TINE20ROOT}
ENV TINE20_ACTIONQUEUE=true
ENV TINE20_ACTIONQUEUE_LONG_RUNNING_QUEUE=false
CMD ["/usr/local/bin/entrypoint"]




FROM ${BASE_IMAGE} AS test
ARG APT_MIRROR=""
ARG APT_MIRROR_UNSUPPORTED_CODENAME=""
ARG APT_UPDATE_OPTIONS=""
# BUILD_TARGET (optional): the target of the build - the classic builder (DOCKER_BUILDKIT=0) builds all stages before
# the target, also this one if no other stage needs it (e.g. for the target built)
ARG BUILD_TARGET=""
ARG NODE_MAJOR_VERSION="26"
# todo: install coreutils and build-base
RUN if [ -n "${BUILD_TARGET}" ] && [ "${BUILD_TARGET}" != "test" ]; then echo "test not needed for the target ${BUILD_TARGET}, skipped"; exit 0; fi \
 && curl -fsSL https://deb.nodesource.com/gpgkey/nodesource-repo.gpg.key | gpg --dearmor -o /etc/apt/keyrings/nodesource.gpg \
 && echo "deb [signed-by=/etc/apt/keyrings/nodesource.gpg] https://deb.nodesource.com/node_${NODE_MAJOR_VERSION}.x nodistro main" | tee /etc/apt/sources.list.d/nodesource.list
RUN if [ -n "${BUILD_TARGET}" ] && [ "${BUILD_TARGET}" != "test" ]; then echo "test not needed for the target ${BUILD_TARGET}, skipped"; exit 0; fi \
 && apt-mirror activate \
 && apt-get update ${APT_UPDATE_OPTIONS} \
 && apt-get install -y \
    rsync \
    composer \
    nodejs \
    git \
    s3cmd \
    $(cat /etc/php/container-php-package-name)-pcov \
 && rm -rf /var/lib/apt/lists/* \
 && apt-mirror deactivate
COPY etc /config
COPY phpstan.neon ${TINE20ROOT}/phpstan.neon
COPY phpstan-baseline.neon ${TINE20ROOT}/phpstan-baseline.neon
COPY etc/php/30_opcache.ini /etc/php/conf.d/30_opcache.ini




FROM ${BASE_IMAGE} AS dev
ARG APT_MIRROR=""
ARG APT_MIRROR_UNSUPPORTED_CODENAME=""
ARG APT_UPDATE_OPTIONS=""
# BUILD_TARGET (optional): the target of the build - the classic builder (DOCKER_BUILDKIT=0) builds all stages before
# the target, also this one if no other stage needs it (e.g. for the target built)
ARG BUILD_TARGET=""
RUN if [ -n "${BUILD_TARGET}" ] && [ "${BUILD_TARGET}" != "dev" ]; then echo "dev not needed for the target ${BUILD_TARGET}, skipped"; exit 0; fi \
 && apt-mirror activate \
 && apt-get update ${APT_UPDATE_OPTIONS} \
 && apt-get install -y \
    composer \
    git \
    $(cat /etc/php/container-php-package-name)-xdebug \
 && rm -rf /var/lib/apt/lists/* \
 && apt-mirror deactivate




FROM ${BASE_IMAGE} AS dependency
ARG APT_MIRROR=""
ARG APT_MIRROR_UNSUPPORTED_CODENAME=""
ARG APT_UPDATE_OPTIONS=""
# todo: install coreutils and build-base
RUN apt-mirror activate \
 && apt-get update ${APT_UPDATE_OPTIONS} \
 && apt-get install -y \
    composer \
    git \
 && rm -rf /var/lib/apt/lists/* \
 && apt-mirror deactivate
# used to inject http auth credentials for git repos
COPY ci/dockerimage/utility/.gitconfig /root/.gitconfig
COPY tine20/library ${TINE20ROOT}/tine20/library
COPY tine20/composer.json ${TINE20ROOT}/tine20/composer.json
COPY tine20/composer.lock ${TINE20ROOT}/tine20/composer.lock
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-scripts --no-ansi --no-progress -d ${TINE20ROOT}/tine20




FROM ${DOCKER_HUB_PROXY}library/node:26.1.0-alpine AS jsdependency
ARG TINE20ROOT=/usr/share
ARG APT_MIRROR=""
ARG APT_MIRROR_UNSUPPORTED_CODENAME=""
RUN apk add git
COPY tine20/Tinebase/js/package.json ${TINE20ROOT}/tine20/Tinebase/js/package.json
COPY tine20/Tinebase/js/npm-shrinkwrap.json ${TINE20ROOT}/tine20/Tinebase/js/npm-shrinkwrap.json
WORKDIR ${TINE20ROOT}/tine20/Tinebase/js
RUN npm --prefix ${TINE20ROOT}/tine20/Tinebase/js/ install --no-optional --ignore-scripts

FROM ${JSDEPENDENCY_IMAGE} AS jsdependency-copy




FROM ${DEPENDENCY_IMAGE} AS icon-set-provider
# .git changes with every commit and broke caching form source downwards. So it needs to be excluded and only the result is used
COPY .git ${TINE20ROOT}/.git
RUN git submodule update --init

FROM ${DEPENDENCY_IMAGE} AS source
COPY tine20 ${TINE20ROOT}/tine20/
COPY tests ${TINE20ROOT}/tests/
COPY scripts ${TINE20ROOT}/scripts/
COPY .git ${TINE20ROOT}/.git
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-ansi --no-progress --no-suggest -d ${TINE20ROOT}/tine20
COPY --from=icon-set-provider ${TINE20ROOT}/tine20/images/icon-set/ ${TINE20ROOT}/tine20/images/icon-set

FROM ${SOURCE_IMAGE} AS source-copy




FROM ${DOCKER_HUB_PROXY}library/node:26.1.0-alpine AS jsbuild
ARG TINE20ROOT=/usr/share
ARG REVISION=local
WORKDIR ${TINE20ROOT}/tine20/Tinebase/js
COPY --from=jsdependency-copy ${TINE20ROOT}/tine20/Tinebase/js/node_modules ${TINE20ROOT}/tine20/Tinebase/js/node_modules
COPY --from=source-copy ${TINE20ROOT}/tine20 ${TINE20ROOT}/tine20
RUN export BUILD_DATE=$(date -u "+%F %T") && BUILD_REVISION=${REVISION} node --max_old_space_size=4096 ./node_modules/webpack/bin/webpack.js --progress --config webpack/docker.mjs

FROM ${JSBUILD_IMAGE} AS jsbuild-copy




FROM ${SOURCE_IMAGE} AS build
ARG RELEASE=local
ARG CODENAME=local
ARG REVISION=local
ARG RELEASE_TYPE=""
COPY ci/dockerimage/build/build_script.sh /build_script.sh
RUN rm -rf "${TINE20ROOT}/tine20/ExampleApplication"
RUN if [ "$RELEASE_TYPE" == be ]; then \
        rm -f "${TINE20ROOT}/tine20/Tinebase/License/cacert.pem"; \
        rm -f "${TINE20ROOT}/tine20/Tinebase/License/cacert20240311.pem"; \
    fi
RUN bash -c "source /build_script.sh && activateReleaseMode"
RUN bash -c "source /build_script.sh && buildLangStats"
RUN bash -c "source /build_script.sh && cleanupJs"
RUN bash -c "source /build_script.sh && buildTranslations"
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-ansi --no-progress --no-scripts -d ${TINE20ROOT}/tine20 \
 && COMPOSER_ALLOW_SUPERUSER=1 composer dumpautoload -d ${TINE20ROOT}/tine20
RUN bash -c "source /build_script.sh && moveCustomapps"
COPY --from=jsbuild-copy /out/ ${TINE20ROOT}/
RUN bash -c "source /build_script.sh && cleanup"
RUN bash -c "source /build_script.sh && fixFilePermissions"

FROM ${BUILD_IMAGE} AS build-copy




FROM ${BASE_IMAGE} AS built
ARG APT_MIRROR=""
ARG APT_MIRROR_UNSUPPORTED_CODENAME=""
ARG APT_UPDATE_OPTIONS=""
COPY --from=build-copy ${TINE20ROOT}/tine20 ${TINE20ROOT}/tine20
RUN echo '*/1 * * * * sh -c "cd /usr/share/tine20; php tine20.php --method Tinebase.triggerAsyncEvents"' | /bin/crontab -u tine20 -
RUN apt-mirror activate \
 && apt-get update ${APT_UPDATE_OPTIONS} \
 && apt-get install -y \
    vim \
 && rm -rf /var/lib/apt/lists/* \
 && apt-mirror deactivate
HEALTHCHECK --timeout=120s CMD curl --silent --fail http://127.0.0.1:80/health




FROM ${BUILT_IMAGE} AS test-built
ARG TINE20ROOT=/usr/share
ARG ALPINE_PHP_PACKAGE=php7
ARG APT_MIRROR=""
ARG APT_MIRROR_UNSUPPORTED_CODENAME=""
ARG APT_UPDATE_OPTIONS=""
ARG NODE_MAJOR_VERSION="26"
# todo: install coreutils and build-base
RUN curl -fsSL https://deb.nodesource.com/gpgkey/nodesource-repo.gpg.key | gpg --dearmor -o /etc/apt/keyrings/nodesource.gpg \
 && echo "deb [signed-by=/etc/apt/keyrings/nodesource.gpg] https://deb.nodesource.com/node_${NODE_MAJOR_VERSION}.x nodistro main" | tee /etc/apt/sources.list.d/nodesource.list
RUN apt-mirror activate \
 && apt-get update ${APT_UPDATE_OPTIONS} \
 && apt-get install -y \
    rsync \
    composer \
    git \
    nodejs \
 && rm -rf /var/lib/apt/lists/* \
 && apt-mirror deactivate
COPY etc /config
COPY --from=source-copy ${TINE20ROOT}/tests ${TINE20ROOT}/tests
COPY --from=source-copy ${TINE20ROOT}/scripts ${TINE20ROOT}/scripts
COPY --from=source-copy ${TINE20ROOT}/.git ${TINE20ROOT}/.git
COPY --from=source-copy ${TINE20ROOT}/tine20/vendor ${TINE20ROOT}/tine20/vendor
COPY --from=source-copy ${TINE20ROOT}/tine20/library/ExtJS/src/locale ${TINE20ROOT}/tine20/library/ExtJS/src/locale
COPY --from=source-copy ${TINE20ROOT}/tine20/composer.json ${TINE20ROOT}/tine20/composer.json
COPY --from=source-copy ${TINE20ROOT}/tine20/composer.lock ${TINE20ROOT}/tine20/composer.lock
COPY --from=source-copy ${TINE20ROOT}/tine20/Tinebase/js/Locale/static ${TINE20ROOT}/tine20/Tinebase/js/Locale/static
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-ansi --no-progress --no-suggest -d ${TINE20ROOT}/tine20
# delete cron jobs
RUN echo '' | /bin/crontab -u tine20 -



FROM ${BUILT_IMAGE} AS packaging
ARG TINE20PACKAGES=/root/packages
ARG RELEASE=local
ARG CODENAME=local
ARG REVISION=local
ARG ZIP_PACKAGES="false"
COPY ci/dockerimage/build/build_script.sh /build_script.sh
RUN bash -c "source /build_script.sh && createArchives"
RUN bash -c "source /build_script.sh && createSpecialArchives"
RUN bash -c "source /build_script.sh && packageTranslations"
RUN bash -c "source /build_script.sh && buildChecksum"

FROM ${PACKAGING_IMAGE} AS packaging-copy




FROM scratch AS packages
ARG TINE20PACKAGES=/root/packages/source
COPY --from=packaging-copy ${TINE20PACKAGES} /
