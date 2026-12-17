# os-base image: the PHP stage of PHP_VERSION and the OS packages of all images (stages php8.x and os-base of
# ci/dockerimage/Dockerfile, between the "os-base stages" markers). It needs nothing from the repo but these stages and
# the files they copy, so it is built once and used by the test and built images of all branches with the same
# stages. Its tag contains a hash of these inputs: a change of them (e.g. in an MR) gives another image.

# hash of the inputs of the os-base image
docker_os_base_hash() {
    {
        sed -n '/^# os-base stages: begin/,/^# os-base stages: end/p' ./ci/dockerimage/Dockerfile
        cat ./ci/dockerimage/scripts/apt-mirror ./ci/dockerimage/sources.list.d/*
    } | sha256sum | cut -c1-16
}

# name of the os-base image of PHP_VERSION and the current inputs
docker_os_base_image_name() {
    echo "${OS_BASE_IMAGE_REGISTRY}:php${PHP_VERSION}-$(docker_os_base_hash)"
}

# prints the value for --build-arg OS_BASE_IMAGE: the prebuilt os-base image if it is in the registry, else "os-base"
# (the stage is then built as part of the build, as before)
docker_os_base_image() {
    local image=$(docker_os_base_image_name)
    docker_registry_login ${CI_REGISTRY} ${CI_REGISTRY_USER} ${CI_REGISTRY_PASSWORD} > /dev/null 2>&1
    if docker pull ${image} > /dev/null 2>&1; then
        echo "os-base image: ${image}" >&2
        echo ${image}
    else
        echo "os-base image: ${image} isn't in the registry, the build builds the stage os-base" >&2
        echo os-base
    fi
}

# builds and pushes the os-base image of PHP_VERSION if it isn't in the registry yet or if there are updates for it:
# apt packages (via the apt mirror if APT_MIRROR is set) or a new patch version of tika 3.2
docker_build_os_base() {
    local image=$(docker_os_base_image_name)
    local build_args=""
    docker_registry_login ${CI_REGISTRY} ${CI_REGISTRY_USER} ${CI_REGISTRY_PASSWORD}

    if docker pull ${image}; then
        log "os-base image ${image}: checking for updates (apt-get update ${APT_UPDATE_OPTIONS:-without options}) ..."
        # exit code: 0 updates, 1 no updates (grep found no line), else the check failed (2: apt-mirror, apt-get update
        # or apt list). apt-get update fails only with APT_UPDATE_OPTIONS=--error-on=any (release pipelines) if a
        # package list can't be downloaded - else it only warns, and the check uses the lists it got.
        # NOTE: "|| check=$?" - the job script runs with errexit, a plain assignment with exit code 1 would end the job
        local updates
        local check=0
        updates=$(docker run --rm -e APT_MIRROR="${APT_MIRROR}" -e APT_MIRROR_UNSUPPORTED_CODENAME="${APT_MIRROR_UNSUPPORTED_CODENAME}" \
            -e APT_UPDATE_OPTIONS="${APT_UPDATE_OPTIONS}" ${image} sh -c \
            'apt-mirror activate > /dev/null || exit 2
             apt-get update -qq ${APT_UPDATE_OPTIONS} > /dev/null || exit 2
             apt list --upgradable 2> /dev/null > /tmp/upgradable || exit 2
             grep -v "^Listing" /tmp/upgradable') \
            || check=$?
        # the same command as the Dockerfile uses to find the latest version, run in the image (it has curl)
        local tika_latest=$(docker run --rm ${image} sh -c \
            "curl -sS https://archive.apache.org/dist/tika/ | grep -oh '<a href=\"3.2.[0123456789]*/\">' | sort -V | tail -n 1 | cut -d '\"' -f 2 | cut -d / -f 1")
        local tika_image=$(docker run --rm ${image} cat /usr/local/share/tika.version 2> /dev/null)

        if [ ${check} -eq 1 ] && [ -n "${tika_latest}" ] && [ "${tika_image}" == "${tika_latest}" ]; then
            log "os-base image ${image}: up to date (tika ${tika_image}), nothing to do"
            return 0
        fi
        if [ ${check} -gt 1 ]; then
            log "os-base image ${image}: the update check failed (exit code ${check}), rebuilding"
        else
            log "os-base image ${image}: updates, rebuilding"
            echo "${updates}"
            echo "tika: ${tika_image} in the image, ${tika_latest} latest"
        fi
        # from scratch: the current ubuntu image and all packages again
        build_args="--pull --no-cache"
    else
        log "os-base image ${image}: not in the registry yet, building"
    fi

    docker build \
        ${build_args} \
        --target os-base \
        --tag ${image} \
        --file ./ci/dockerimage/Dockerfile \
        --build-arg PHP_IMAGE=php${PHP_VERSION} \
        --build-arg APT_MIRROR=${APT_MIRROR} \
        --build-arg APT_MIRROR_UNSUPPORTED_CODENAME=${APT_MIRROR_UNSUPPORTED_CODENAME} \
        --build-arg "APT_UPDATE_OPTIONS=${APT_UPDATE_OPTIONS}" \
        .

    log "os-base image ${image}: pushing ..."
    docker push ${image}
    # a dated tag of every build, e.g. for a rollback
    local dated=${image}-$(date -u +%Y%m%d%H%M)
    docker tag ${image} ${dated}
    docker push ${dated}
}
