#!/bin/bash
# Naoero watchdog, every 2 minutes (/etc/cron.d/naoero-ops):
#  - starts any Naoero container that has stopped;
#  - restarts the PHP app when the backend health check (/up) fails twice in a row
#    (a hung PHP-FPM does not exit, so Docker's own restart policy can't see it);
#  - checks the website, the database and free disk space;
#  - reports problems and recoveries through /root/naoero-alert.sh.
set -uo pipefail
STATE=/var/lib/naoero-watchdog; mkdir -p "$STATE"
LOG=/var/log/naoero-watchdog.log
log() { echo "$(date -Is) $*" >> "$LOG"; }
alert() { /root/naoero-alert.sh "$1" "$2"; }

# Remembers a failing check; alerts once when it starts failing and once when it recovers.
check() { # name ok(0/1) message
  local f="$STATE/$1.fail"
  if [ "$2" = 0 ]; then
    [ -f "$f" ] && { rm -f "$f"; log "RECOVERED $1"; alert info "Recovered: $3"; }
  else
    local n=$(( $(cat "$f" 2>/dev/null || echo 0) + 1 )); echo $n > "$f"
    log "FAIL($n) $1: $3"
    [ $n = 2 ] && alert error "$3"
  fi
}

for c in naoero-laravel-app naoero-laravel-queue naoero-laravel-scheduler naoero-proxy-postgres; do
  if [ "$(docker inspect -f '{{.State.Running}}' $c 2>/dev/null)" != true ]; then
    log "container $c not running, starting"; docker start $c >/dev/null 2>&1
    check "container-$c" 1 "Container $c had stopped and was started again"
  else check "container-$c" 0 "Container $c is running"; fi
done

code=$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 http://127.0.0.1:3221/up)
if [ "$code" != 200 ]; then
  n=$(( $(cat "$STATE/backend.fail" 2>/dev/null || echo 0) + 1 ))
  if [ $n -ge 2 ]; then log "backend /up=$code twice, restarting app"; docker restart naoero-laravel-app >/dev/null 2>&1; fi
  check backend 1 "Backend health check failed (HTTP $code) - the app was restarted"
else check backend 0 "Backend is answering again"; fi

code=$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 --resolve napacificbridge.info:443:127.0.0.1 https://napacificbridge.info/)
[ "$code" = 200 ]; check website $? "Website https://napacificbridge.info answered HTTP $code"

docker exec naoero-proxy-postgres pg_isready -q -U naoero_proxy -d naoero_laravel >/dev/null 2>&1
check database $? "The backend database is not accepting connections"

use=$(df --output=pcent / | tail -1 | tr -dc 0-9)
[ "${use:-0}" -lt 90 ]; check disk $? "Server disk is ${use}% full"
