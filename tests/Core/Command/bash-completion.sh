#!/usr/bin/env bash
set -eu

template=$(<"${BASH_SOURCE[0]%/*}/../../../resources/shell/autocomplete/bash")
source /dev/stdin <<< "${template//\{name\}/windwalker_completion_test}"

php() {
    [[ $1 == ./windwalker && $2 == _completion && $3 == --shell-type=raw ]] || return 1
    [[ $CMDLINE_CURSOR_INDEX == "$COMP_POINT" && $CMDLINE_WORDBREAKS == "$COMP_WORDBREAKS" ]] || return 1

    case $CMDLINE_CONTENTS in
        './windwalker mi') printf 'mig:go\r\nmig:status\r\n' ;;
        './windwalker mig:st') printf 'mig:status\n' ;;
        './windwalker help --format=j') printf 'json\n' ;;
        './windwalker run ') printf 'a value with spaces\n' ;;
        *) return 200 ;;
    esac
}

complete -p ./windwalker >/dev/null
complete -p windwalker >/dev/null
COMP_WORDBREAKS=' :='

reply() {
    COMP_LINE=$1
    COMP_POINT=${#COMP_LINE}
    windwalker_completion_test ./windwalker
}

reply './windwalker mi'
[[ ${#COMPREPLY[@]} == 2 && ${COMPREPLY[0]} == mig:go && ${COMPREPLY[1]} == mig:status ]]
reply './windwalker mig:st'
[[ ${COMPREPLY[0]} == status ]]
reply './windwalker help --format=j'
[[ ${COMPREPLY[0]} == json ]]
reply './windwalker run '
[[ ${COMPREPLY[0]} == 'a value with spaces' ]]

status=0
reply './windwalker ' || status=$?
[[ $status == 200 ]]
