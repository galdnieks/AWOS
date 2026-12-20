#!/usr/bin/env bash
set -euo pipefail

endpoint='https://awos.duckdns.org/submit_reading.php'

# TODO: Adjust these field names and values when the reading JSON schema is finalized.
payload='{
  "battery_id": "battery-01",
  "voltage": 12.6,
  "measured_at": "2026-12-20T16:30:00Z"
}'

script_dir="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
token_file="$script_dir/.access_token"

if [[ -s "$token_file" ]]; then
  access_token=$(<"$token_file")
  access_token=${access_token%$'\r'}
else
  read -r -s -p 'Access token: ' access_token
  printf '\n'
fi

if [[ ! "$access_token" =~ ^[a-f0-9]{64}$ ]]; then
    printf 'Error: expected a 64-character lowercase hexadecimal token.\n' >&2
    exit 1
fi

# Keep the bearer token out of the command line and remove its temporary file on exit.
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
    --fail-with-body \
    --show-error \
    --silent \
    "$endpoint"
printf '\n'