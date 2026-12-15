merge_merge_upwards () {
    if ! ${CI_BUILDS_DIR}/${CI_PROJECT_NAMESPACE}/tine20/scripts/git/merge_helper.sh MergeUpwards "$1" "$2" "customers"; then
        matrix_send_message "$MATRIX_ROOM" "🔴 Auto merging $1 into $2 failed in $CI_PIPELINE_NAME $CI_JOB_URL."
        return 1
    fi
}

merge_update_custom_app () {
    ${CI_BUILDS_DIR}/${CI_PROJECT_NAMESPACE}/tine20/scripts/git/merge_helper.sh UpdateCustomApp "$1" "$2" || true
}

merge_merge_mirror () {
    source_remote="$1"
    source_branch="$2"
    destination_remote="$3"
    destination_branch="$4"

    git fetch "$source_remote" "$source_branch" || return 1
    git fetch "$destination_remote" "$destination_branch" || return 1

    if git rev-parse --quiet --verify $destination_branch > /dev/null; then
        git checkout "$destination_branch"
        git reset --hard "$destination_remote/$destination_branch"
    else
        git checkout --track "$destination_remote/$destination_branch" || return 1
    fi
    
    echo "git mergeing $source_remote/$source_branch into $destination_remote/$destination_branch ..."

    if ! git merge "$source_remote/$source_branch"; then

        if ! php ${CI_BUILDS_DIR}/${CI_PROJECT_NAMESPACE}/tine20/scripts/git/repairMerge.php "$source_remote/$source_branch" "$destination_branch"; then
            echo "merging $source_remote/$source_branch into $destination_remote/$destination_branch failed"
            return 1
        fi
    fi
    
    git push "$destination_remote" "$destination_branch"
}

# merges $1 into $2 like merge_merge_upwards, but a failed merge doesn't stop the job: it is collected in
# $merge_failed (see merge_matrix_report) and the next merge starts clean
merge_matrix_merge () {
    if merge_merge_upwards "$1" "$2"; then
        return 0
    fi
    merge_matrix_failed "$1 -> $2" "$2"
}

# collects a failed merge ($1: label) and resets the merge clone: no merge in progress, and the local destination
# branch ($2) as on the remote again - merge_helper.sh / repairMerge.php may have committed the failed merge already,
# and a later merge from that branch must not push it
merge_matrix_failed () {
    merge_failed="${merge_failed}\n- $1"
    git merge --abort > /dev/null 2>&1 || true
    git reset --hard --quiet || true
    if [ "$(git rev-parse --abbrev-ref HEAD 2> /dev/null)" = "$2" ] \
        && git rev-parse --quiet --verify "customers/$2" > /dev/null; then
        git reset --hard --quiet "customers/$2" || true
    fi
}

# the merges of the CI/CD variable MERGE_MATRIX (e.g. into the customer branches), in its order. One merge per line:
#   <source branch> -> <destination branch>
# "#" starts a comment. A merge after the merges into its source branch gets their changes, too.
# POSIX sh only: the lib scripts are part of the jobs of all images, not every image has bash.
merge_matrix_merge_variable () {
    while IFS= read -r merge_line <&3; do
        merge_line="${merge_line%%#*}"
        # split the line into its words
        # shellcheck disable=SC2086
        set -- $merge_line
        if [ $# -eq 0 ]; then
            continue
        fi
        if [ $# -ne 3 ] || [ "$2" != "->" ]; then
            echo "MERGE_MATRIX: invalid line \"$merge_line\", expected \"<source branch> -> <destination branch>\""
            merge_failed="${merge_failed}\n- MERGE_MATRIX: invalid line \"$merge_line\""
            continue
        fi
        merge_matrix_merge "$1" "$3"
    done 3<<EOF
$(printf '%s\n' "${MERGE_MATRIX}" | tr -d '\r')
EOF
}

# fails if one of the merges of the matrix failed (the others ran anyway)
merge_matrix_report () {
    if [ "${merge_failed}" != "" ]; then
        printf 'failed merges:%b\n' "${merge_failed}"
        return 1
    fi
    echo "all merges done"
}

# the old way to merge into the customer branches (custom merge jobs, triggered via MERGE_MAP): only used until
# MERGE_MATRIX is set up - remove it together with those jobs
merge_trigger_next () {
    MERGE_MAP=${MERGE_MAP:-"{}"}
    
    if ! echo $MERGE_MAP | jq --arg ref $CI_COMMIT_REF_NAME -e '.[$ref]' > /dev/null; then
        echo "nothing to trigger"
        return
    fi

    for i in $(echo $MERGE_MAP | jq -c --arg ref $CI_COMMIT_REF_NAME '.[$ref][]'); do
        ref=$(echo $i | jq -r '.ref')
        var=$(echo $i | jq -r '.var')

        echo "trigger $ref with $var:"

        curl -X POST -F token=$MERGE_TRIGGER_TOKEN \
            -F ref=$ref \
            -F "variables[$var]=true" \
            -F "variables[SEND_PIPELINE_STATUS]=true" \
            "$CI_API_V4_URL/projects/$CI_PROJECT_ID/trigger/pipeline" > /dev/null
    done
}