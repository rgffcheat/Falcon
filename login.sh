#!/bin/sh
# Usage: sh login.sh   (needs curl)
URL="https://ABC.com/api/login"
APP_SECRET="paste from Days & prices page"
ID_FILE="${HOME:-/data/local/tmp}/.device_id"

command -v curl >/dev/null 2>&1 || { echo "curl is not installed"; exit 1; }

# Device UID: created on the first run, then reused
if [ ! -s "$ID_FILE" ]; then
  RAW=$(settings get secure android_id 2>/dev/null)
  case "$RAW" in ""|null|*" "*) RAW=$(cat /etc/machine-id 2>/dev/null) ;; esac
  [ -n "$RAW" ] || RAW=$(cat /proc/sys/kernel/random/uuid)
  printf '%s' "$RAW" | sha256sum | cut -c1-32 > "$ID_FILE"
fi
DEVICE=$(cat "$ID_FILE")

printf 'Username: '; read -r USER_NAME
printf 'Password: '; read -r PASS

RES=$(curl -sS --max-time 15 -X POST "$URL" \
  --data-urlencode "app_secret=$APP_SECRET" \
  --data-urlencode "username=$USER_NAME" \
  --data-urlencode "password=$PASS" \
  --data-urlencode "device=$DEVICE") || { echo "Server not reachable"; exit 1; }

case "$RES" in
  *'"ok":true'*) echo "Login Success" ;;
  *) ERR=$(printf '%s' "$RES" | sed -n 's/.*"error":"\([^"]*\)".*/\1/p')
     echo "Login Failed: ${ERR:-invalid server response}"; exit 1 ;;
esac

# Put your own commands below this line
