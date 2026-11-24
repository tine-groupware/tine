function prevent_dot_agents_changes() {
    # changes of .agents files (new, changed and deleted files) start in the lts branch and are merged upwards
    if [ -z "${TINE_VERSION_LTS}" ]; then
        echo "TINE_VERSION_LTS is not set, .agents changes are not checked"
        return 0
    fi

    downstream=${MAJOR_COMMIT_REF_NAME}

    # merge requests into the lts branch and merge requests of the major branches (merge upwards)
    if [ "${BASE_MAJOR_COMMIT_REF_NAME}" == "${TINE_VERSION_LTS}" ] || [ "$downstream" == "$CI_COMMIT_REF_NAME" ]; then
        return 0
    fi
    for major in "${TINE_VERSION_LTS}" "${TINE_VERSION_BE}" "${TINE_VERSION_BETA}" "${TINE_VERSION_NEXT}"; do
        if [ -n "$major" ] && [ "$CI_COMMIT_REF_NAME" == "$major" ]; then
            return 0
        fi
    done

    # the changes of the merge request are compared with the merge base - no rebase (it fails on conflicts and in
    # shallow clones), the clone is shallow and the merge base may be missing
    if [ "$(git rev-parse --is-shallow-repository)" == "true" ]; then
        git fetch --quiet --unshallow origin || return 1
    fi
    if ! base="$(git merge-base "origin/$downstream" HEAD)"; then
        echo "no merge base of origin/$downstream and HEAD"
        return 1
    fi

    changes="$(git diff --name-status "$base" HEAD -- ./.agents/)"

    if [[ -z "$changes" ]]; then
        return 0
    fi

    echo -e "\033[0;31m"
    echo "Changes of .agents files (new, changed or deleted files) have to be made in the lts branch ${TINE_VERSION_LTS}"
    echo 'and are merged upwards from there. If changing them here is necessary, disable this job with the merge'
    echo 'request label "allow-failure-prevent-dot-agents-changes"'
    echo -n -e "\033[0m"
    echo Changes:
    echo "$changes"

    return 1
}