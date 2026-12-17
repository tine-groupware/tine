merge_merge_upwards () {
    if ! ${CI_BUILDS_DIR}/${CI_PROJECT_NAMESPACE}/tine20/scripts/git/merge_helper.sh MergeUpwards "$1" "$2" "customers"; then
        matrix_send_message "$MATRIX_ROOM" "🔴 Auto merging $1 into $2 failed in $CI_PIPELINE_NAME $CI_JOB_URL.$(merge_conflicts_message)"
        return 1
    fi
}

# the files with conflicts of the failed merge (still in progress after merge_helper.sh) for the matrix message, at most
# 20: "\n" and the escaped file names go into the JSON of matrix_send_message as they are. Nothing if the merge failed
# without conflicts (e.g. a failed pull or push, or repairMerge.php failed to repair tine20/composer.lock).
merge_conflicts_message () {
    conflicts=$(git -c core.quotePath=false diff --name-only --diff-filter=U 2> /dev/null)
    if [ "$conflicts" = "" ]; then
        return 0
    fi
    conflicts_count=$(printf '%s\n' "$conflicts" | wc -l | tr -d ' ')
    printf '\\nConflicts (%s):' "$conflicts_count"
    printf '%s\n' "$conflicts" | head -n 20 | sed -e 's/[\\"]/\\&/g' -e 's/^/\\n- /' | tr -d '\n'
    if [ "$conflicts_count" -gt 20 ]; then
        printf '\\n- ... and %s more' $((conflicts_count - 20))
    fi
}

merge_update_custom_app () {
    ${CI_BUILDS_DIR}/${CI_PROJECT_NAMESPACE}/tine20/scripts/git/merge_helper.sh UpdateCustomApp "$1" "$2" || true
}

# merges a branch of one remote into a branch of another one (e.g. the mirror on github). It merges in the local branch
# merge_mirror, not in the local branch of the destination: merge_merge_upwards merges from the local branches, and a
# local main with the commits of github main would bring them into the next merges from main.
merge_merge_mirror () {
    source_remote="$1"
    source_branch="$2"
    destination_remote="$3"
    destination_branch="$4"

    git fetch "$source_remote" "$source_branch" || return 1
    git fetch "$destination_remote" "$destination_branch" || return 1

    git checkout --no-track -B merge_mirror "$destination_remote/$destination_branch" || return 1

    echo "git merging $source_remote/$source_branch into $destination_remote/$destination_branch ..."

    if ! git merge --no-edit "$source_remote/$source_branch"; then

        if ! php ${CI_BUILDS_DIR}/${CI_PROJECT_NAMESPACE}/tine20/scripts/git/repairMerge.php "$source_remote/$source_branch" "$destination_branch"; then
            echo "merging $source_remote/$source_branch into $destination_remote/$destination_branch failed"
            return 1
        fi
    fi

    git push "$destination_remote" "merge_mirror:$destination_branch"
}

# merges $1 into $2 like merge_merge_upwards, but a failed merge doesn't stop the job: it is collected in
# $merge_failed (see merge_matrix_report) and the next merge starts clean. "github" is the branch main of the mirror on
# github (remote github), e.g. "main -> github" or "github -> main".
merge_matrix_merge () {
    if [ "$1" = "github" ] || [ "$2" = "github" ]; then
        merge_matrix_merge_github "$1" "$2"
        return 0
    fi
    if merge_merge_upwards "$1" "$2"; then
        return 0
    fi
    merge_matrix_failed "$1 -> $2" "$2"
}

# a merge into or from the mirror on github: not if MERGE_MIRROR_GITHUB is "false" (a warning)
merge_matrix_merge_github () {
    if [ "$1" = "$2" ]; then
        merge_matrix_failed "$1 -> $2: a merge of github into itself" merge_mirror
    elif [ "${MERGE_MIRROR_GITHUB}" = "false" ]; then
        warnings="${warnings}\n- Merge to and from github is disabled: $1 -> $2 skipped."
    elif [ "$2" = "github" ]; then
        merge_merge_mirror customers "$1" github main || merge_matrix_mirror_failed "$1" "$2"
    else
        merge_merge_mirror github main customers "$2" || merge_matrix_mirror_failed "$1" "$2"
    fi
}

# a failed merge into or from the mirror on github ($1 into $2): the matrix message like merge_merge_upwards, with the
# files with conflicts (before merge_matrix_failed aborts the merge). "|| true": "set -e" of the job applies here (the
# last command of an AND-OR list) - a message that can't be sent must not end the job.
merge_matrix_mirror_failed () {
    matrix_send_message "$MATRIX_ROOM" "🔴 Auto merging $1 into $2 failed in $CI_PIPELINE_NAME $CI_JOB_URL.$(merge_conflicts_message)" || true
    merge_matrix_failed "$1 -> $2" merge_mirror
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

# the merges of the CI/CD variable MERGE_MATRIX (the major branches, the mirror on github, the customer branches), in
# its order. One merge per line:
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
