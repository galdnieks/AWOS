#!/usr/bin/env bash
set -euo pipefail

endpoint='https://awos.duckdns.org/submit_reading.php'
script_dir="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
token_file="$script_dir/.access_token"

for command_name in apcaccess jq curl; do
    if ! command -v "$command_name" >/dev/null 2>&1; then
        printf 'Required command not found: %s\n' "$command_name" >&2
        exit 1
    fi
done

if [[ ! -r "$token_file" ]]; then
    printf 'Token file is missing or unreadable: %s\n' "$token_file" >&2
    exit 1
fi

access_token=$(<"$token_file")
access_token=${access_token%$'\r'}
if [[ ! "$access_token" =~ ^[a-f0-9]{64}$ ]]; then
    printf 'Token file must contain one 64-character lowercase hexadecimal token.\n' >&2
    exit 1
fi

if ! apc_output=$(apcaccess 2>&1); then
    printf 'apcaccess failed:\n%s\n' "$apc_output" >&2
    exit 1
fi

# Keep every APC field as a string so units and values containing colons survive.
payload=$(printf '%s\n' "$apc_output" | jq -Rn '
    [inputs
     | select(test("^[[:space:]]*[^:]+:"))
     | capture("^[[:space:]]*(?<key>[^:]+):[[:space:]]*(?<value>.*)$")
     | {(.key | gsub("[[:space:]]+$"; "")): (.value | gsub("[[:space:]]+$"; ""))}
    ]
    | add // {}
')

if ! jq -e 'type == "object" and length > 0' <<<"$payload" >/dev/null; then
    printf 'No APC fields could be converted to JSON.\n' >&2
    exit 1
fi

# Pass the token to curl via a private temporary config, not a command-line argument.
umask 077
curl_config=$(mktemp)
trap 'rm -f "$curl_config"' EXIT
printf 'header = "Authorization: Bearer %s"\n' "$access_token" > "$curl_config"
unset access_token

curl \
    --config "$curl_config" \
    --request POST \
    --header 'Content-Type: application/json' \
    --data-binary "$payload" \
    --connect-timeout 5 \
    --max-time 15 \
    --fail-with-body \
    --show-error \
    --silent \
    "$endpoint"
printf '\n'