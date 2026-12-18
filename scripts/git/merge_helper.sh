#!/bin/bash
# by PS, 2015-03-09
# 
# example: MergeUpwards 2014.11-develop 2015.07 gerrit || exit 1
#  -> merges 2014.11-develop into 2015.07 and pushes 2015.07 to gerrit repo



# the push options of a merge push ($1: the pushed branch), only for the CI merge job (pushOptSkipCi is set in
# ci/gitlab-ci/merge_jobs.yml). Its merge commits need no pipeline of their own:
# - the variable TINE_MERGE_PUSH: a workflow rule of .gitlab-ci.yml drops the pipeline, so there is none at all
# - ci.skip (as before) if the .gitlab-ci.yml of the pushed commit doesn't have that rule (a branch the rule hasn't
#   reached yet). GitLab stores a pipeline record "skipped" without jobs for such a push.
MergePushOptions () {
    if [[ ! $pushOptSkipCi ]]; then
        return
    fi
    if git show "$1:.gitlab-ci.yml" 2> /dev/null | grep -q 'TINE_MERGE_PUSH'; then
        echo "-o ci.variable=TINE_MERGE_PUSH=true"
    else
        echo "-o ci.skip"
    fi
}

# checkout/push/pull
MergeUpwards () {
    set -e
    MYBASEPATH=$(dirname $0)
    srcBranch=$1
    dstBranch=$2
    remote=$3
    # optional param
    remoteDstBranch=$4

    echo -e "\e[1m\e[32m***\e[0m merge $srcBranch -> $dstBranch ... "
    
    git checkout $srcBranch
    git pull

    git checkout $dstBranch
    if [[ $remoteDstBranch ]]; then
        git pull $remote $remoteDstBranch
    else
        git pull $remote $dstBranch
    fi

    # exit if branches are alredy merged, otherwise the composer.lock file from the previus merge request would rewritten.
    if [ $(git merge-base $srcBranch $dstBranch) =  $(git rev-parse $srcBranch) ]; then
        echo "$dstBranch is all ready up to date"
        return
    fi

    set +e
    git merge --no-edit --rerere-autoupdate $srcBranch
    RETVAL=$?
    if [ $RETVAL -ne 0 ]; then

        php $MYBASEPATH/repairMerge.php $srcBranch $dstBranch
        RETVAL=$?
        if [ $RETVAL -ne 0 ]; then
            echo "git merge $srcBranch failed!"
            return $RETVAL
        fi
    fi
    set -e

    echo "press p to push / q to quit / s to skip"

    while true; do
        if [[ $(printenv|grep MERGENONINTERACTIVE) ]]; then
            key=p
        else
            read -t 1 -n 1 key
        fi

        if [[ $key = p ]]; then

            pushOptions=$(MergePushOptions $dstBranch)
            if [[ $remoteDstBranch ]]; then
                echo "pushing $remote $dstBranch:$remoteDstBranch $pushOptions ..."
                git push $pushOptions $remote $dstBranch:$remoteDstBranch
            else
                echo "pushing $remote $dstBranch $pushOptions ..."
                git push $pushOptions $remote $dstBranch
            fi
            break
        fi

        if [[ $key = q ]]; then
            set +e
            return
        fi

        if [[ $key = s ]]; then
            echo "kipping $remote $dstBranch"
            break
        fi
    done

    set +e
    echo -e ""
}

# TODO allow multiple apps
UpdateCustomApp () {
    set -e
    branch=$1
    app=$2
    echo -e "updating custom app $app"
    git checkout ${branch}
    git pull
    # install is required before update APP as install updates other "dev-master" APPs, too :(
    # TODO file bug report https://github.com/composer/composer/issues
    composer install
    echo -e "composer update --ignore-platform-reqs ${app}"
    composer update --ignore-platform-reqs ${app} || return 1
    git commit -a -m "$(printf "updated custom app ${app}\n\nexecute composer:\ncomposer update --ignore-platform-reqs ${app}")" && git push customers ${branch}
    set +e
}

if [ "${BASH_SOURCE[0]}" -ef "$0" ]; then
    case $1 in
        MergeUpwards)
            if (( "$#" < 4 )); then
                echo "usage $0 MergeUpwards <srcBranch> <dstBranch> <remote> [<remoteDstBranch>]"
                exit 1
            fi

            MergeUpwards $2 $3 $4
            exit $?
            ;;
        UpdateCustomApp)
            if (( "$#" != 3 )); then
                echo "usage $0 UpdateCustomApp <branch> <app>"
                exit 1
            fi

            UpdateCustomApp $2 $3
            exit $?
            ;;
        *)
            echo "usage $0 <MergeUpwards|UpdateCustomApp> <args>"
            exit 1
            ;;
    esac
fi
