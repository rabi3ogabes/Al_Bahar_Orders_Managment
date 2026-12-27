#!/usr/bin/env bash
# Release the live site without running the server out of memory: the image is built one stage at a time.
#
# Run it ON THE SERVER as root, using the copy from the commit you release:
#   cd /var/www/_sites/albahar-app/compose
#   git -C src fetch origin claude/optimistic-euler-cffll1
#   git -C src show <commit>:scripts/deploy-live.sh > /root/deploy-live.sh
#   bash /root/deploy-live.sh --check <commit>        # optional: every check, changes nothing
#   systemd-run --unit=albahar-deploy --collect bash /root/deploy-live.sh <commit>
#   journalctl -fu albahar-deploy                     # follow it; Ctrl+C stops following, not the release
# systemd-run keeps the release going if the SSH session drops; `bash /root/deploy-live.sh <commit>` runs it in the foreground.
# A copy older than the one in <commit> notices that and runs the newer copy instead.
#
# Why one stage at a time: on 27 Dec 2026 the all-at-once build (Flutter web, web store, admin assets and the PHP image built in
# parallel, which is what `docker compose up --build` and the panel's Start do when nothing is cached) needed more memory than the
# 8 GB server has. The kernel killed processes and the server rebooted. Built stage after stage, the same release peaked at about
# 4.6 GB of memory + swap and took about 17 minutes.
#
# In order:
#  1. checks, changing nothing: no other release is running; <commit> is on the branch (so CI has checked it); free memory + swap
#     is at least MIN_START_MB and free disk at least MIN_DISK_MB; the compose file is valid; and the server's own edits to tracked
#     files (today: the owner's hourly auction schedule in backend/routes/console.php) still apply on top of <commit>;
#  2. checks out <commit> in src/ and puts the server's edits back (a copy of them is kept with the log);
#  3. builds each Dockerfile stage the image needs, one at a time, then each service's image, one at a time. A watchdog reads the
#     memory every 5 s and stops the build if free memory + swap falls under WATCHDOG_MIN_MB, or if free memory stays under
#     WATCHDOG_MIN_RAM_MB for 30 s (the server would be thrashing, swap or not). If the build fails or is stopped,
#     src/ goes back to the commit that was running and the live site is not touched. Finished stages stay cached for the next try;
#  4. backs up the database to /var/backups/albahar/pre-<commit>-<time>.sql.gz;
#  5. switches the containers to the new images (`up -d --no-build`; the init service runs the migrations), reloads nginx (it keeps
#     the old address of the app container until told to look again), waits for /api/v1/health to answer 200 and checks that the
#     app reports the new version.
# It never deletes data, volumes or images. The log, the full build output and a memory trace go to /var/log/albahar-deploy/.
#
# Settings (environment variables): BRANCH, COMPOSE_DIR, PROJECT, HEALTH_URL, MIN_START_MB (default 5500), MIN_DISK_MB (6000),
# WATCHDOG_MIN_MB (1000), WATCHDOG_MIN_RAM_MB (250), HEALTH_WAIT_S (120), BACKUP_DIR, LOG_ROOT, SKIP_DB_BACKUP=1, ALLOW_OFF_BRANCH=1.
set -euo pipefail

BRANCH="${BRANCH:-claude/optimistic-euler-cffll1}"
COMPOSE_DIR="${COMPOSE_DIR:-/var/www/_sites/albahar-app/compose}"
PROJECT="${PROJECT:-sp-albahar-app}"
HEALTH_URL="${HEALTH_URL:-https://albahar.atharqatar.net/api/v1/health}"
MIN_START_MB="${MIN_START_MB:-5500}"
MIN_DISK_MB="${MIN_DISK_MB:-6000}"
WATCHDOG_MIN_MB="${WATCHDOG_MIN_MB:-1000}"
WATCHDOG_MIN_RAM_MB="${WATCHDOG_MIN_RAM_MB:-250}"
HEALTH_WAIT_S="${HEALTH_WAIT_S:-120}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/albahar}"
LOG_ROOT="${LOG_ROOT:-/var/log/albahar-deploy}"
LOCK_FILE="${LOCK_FILE:-/run/lock/albahar-deploy.lock}"
SRC="$COMPOSE_DIR/src"
DC=(docker compose -p "$PROJECT" -f "$COMPOSE_DIR/compose.yaml")

PHASE=prep          # prep: nothing changed yet · build: src/ changed, live untouched · switch: containers being replaced · done
CHECK_ONLY=0
BUILD_PID=""
WATCHDOG_PID=""
RUN_DIR=""
RUNNING="the current version"
EDITS=none
DB_BACKUP=""
ORIG_ARGS=()

say()  { printf '%s\n' "$*"; }
step() { printf '\n== %s  %s\n' "$(date -u +%H:%M:%S)" "$*"; }
die()  { printf '\nSTOPPED: %s\n' "$*"; exit 1; }
dur()  { printf '%dm%02ds' $(($1 / 60)) $(($1 % 60)); }

# "<free memory MB> <free swap MB>"
mem_free() { awk '/^MemAvailable:/{a=int($2/1024)} /^SwapFree:/{s=int($2/1024)} END{print a+0, s+0}' /proc/meminfo; }

# "<version> (<commit>)" of the app container that is running now.
running_version() {
  local j
  j="$("${DC[@]}" exec -T app cat bootstrap/build.json 2>/dev/null || true)"
  if [ -n "$j" ]; then
    printf '%s' "$j" | jq -r '"\(.version) (\(.commit))"' 2>/dev/null || echo "unknown"
  else
    echo "unknown (the app container is not running)"
  fi
}

# If <commit> carries a different copy of this script, run that copy instead: what is released decides how it is released.
use_target_copy() {
  [ -z "${DEPLOY_LIVE_TARGET_COPY:-}" ] || return 0
  local tmp
  tmp="$(mktemp /run/deploy-live.XXXXXX.sh)"
  if git -C "$SRC" show "$TARGET:scripts/deploy-live.sh" > "$tmp" 2>/dev/null && [ -s "$tmp" ] \
     && ! cmp -s "$tmp" "${BASH_SOURCE[0]}" 2>/dev/null; then
    say "Running the copy of this script from ${TARGET:0:9}: it differs from the one started."
    DEPLOY_LIVE_TARGET_COPY="$tmp" exec bash "$tmp" "${ORIG_ARGS[@]}"
  fi
  rm -f "$tmp"
}

# patch_check <commit> [--reverse]: does the server-edits patch apply cleanly to <commit>? Uses a scratch index: touches nothing.
patch_check() {
  local idx="$RUN_DIR/scratch.index" rc=0
  local opts=(--cached --check)
  [ "${2:-}" = "--reverse" ] && opts+=(--reverse)
  rm -f "$idx"
  GIT_INDEX_FILE="$idx" git -C "$SRC" read-tree "$1" \
    && GIT_INDEX_FILE="$idx" git -C "$SRC" apply "${opts[@]}" "$PATCH" 2> "$RUN_DIR/patch-check.txt" || rc=$?
  rm -f "$idx"
  return "$rc"
}

# shellcheck disable=SC2329  # called from a trap
restore_src() {
  say "Putting src/ back on ${OLD_SHA:0:9}, the commit that is running..."
  if git -C "$SRC" reset -q --hard "$OLD_SHA" && { [ "$EDITS" != apply ] || git -C "$SRC" apply "$PATCH"; }; then
    say "src/ is back on ${OLD_SHA:0:9}$([ "$EDITS" = apply ] && printf ' with the server edits')."
  else
    say "Could not put src/ back by itself. Run: git -C $SRC reset --hard $OLD_SHA$([ "$EDITS" = apply ] && printf ' && git -C %s apply %s' "$SRC" "$PATCH")"
  fi
}

# The memory watchdog: one sample every 5 s into the memory log; stops the running build step when memory gets short.
watchdog_start() {
  : > "$MEM_LOG"
  (
    low=0
    while :; do
      read -r avail swap < <(mem_free)
      printf '%s avail=%sMB swapfree=%sMB\n' "$(date -u +%T)" "$avail" "$swap" >> "$MEM_LOG"
      # Swap alone does not keep the server usable: a long stretch with almost no free memory means it is thrashing.
      if [ "$avail" -lt "$WATCHDOG_MIN_RAM_MB" ]; then low=$((low + 1)); else low=0; fi
      why=""
      if [ $((avail + swap)) -lt "$WATCHDOG_MIN_MB" ]; then
        why="only $avail MB memory + $swap MB swap free"
      elif [ "$low" -ge 6 ]; then
        why="free memory under $WATCHDOG_MIN_RAM_MB MB for 30 s ($avail MB now, $swap MB swap free)"
      fi
      if [ -n "$why" ]; then
        pid="$(cat "$PID_FILE" 2>/dev/null || true)"
        if [ -n "$pid" ]; then
          printf '%s WATCHDOG: %s, stopping the build\n' "$(date -u +%T)" "$why" >> "$MEM_LOG"
          touch "$STOP_FLAG"
          kill -TERM -- "-$pid" 2>/dev/null || kill -TERM "$pid" 2>/dev/null || true
          sleep 10
          kill -KILL -- "-$pid" 2>/dev/null || true
        fi
      fi
      sleep 5
    done
  ) > /dev/null 2>&1 &
  WATCHDOG_PID=$!
}

watchdog_stop() {
  [ -z "$WATCHDOG_PID" ] && return 0
  kill "$WATCHDOG_PID" 2>/dev/null || true
  wait "$WATCHDOG_PID" 2>/dev/null || true
  WATCHDOG_PID=""
}

# The lowest point of free memory + swap in the memory log, as "<memory> MB memory + <swap> MB swap at <time>".
mem_low_point() {
  awk '/avail=/ { split($2, a, "="); split($3, b, "="); m = a[2] + 0; s = b[2] + 0
                  if (best == "" || m + s < best) { best = m + s; line = m " MB memory + " s " MB swap at " $1 } }
       END { print (line == "" ? "not measured" : line) }' "$MEM_LOG"
}

# run_step <label> <command...>: one build step, its output in the build log, in its own process group so that the watchdog or
# an interruption can stop all of it (docker, compose, buildx) at once.
run_step() {
  local label="$1" t0=$SECONDS rc=0 pid avail swap
  shift
  printf '\n### %s  %s\n' "$(date -u +%T)" "$label" >> "$BUILD_LOG"
  printf '   %-28s ' "$label"
  setsid "$@" >> "$BUILD_LOG" 2>&1 &
  pid=$!
  BUILD_PID=$pid
  echo "$pid" > "$PID_FILE"
  wait "$pid" || rc=$?
  : > "$PID_FILE"
  BUILD_PID=""
  if [ -e "$STOP_FLAG" ]; then
    say "stopped"
    die "the memory watchdog stopped the build: $(grep WATCHDOG "$MEM_LOG" | tail -n 1 | sed 's/^[0-9:]* WATCHDOG: //; s/, stopping the build$//'). Add swap in SixPanel (Server > Disk > Swap) or wait until the server is quieter, then run the release again: finished stages are cached."
  fi
  if [ "$rc" -ne 0 ]; then
    say "FAILED (exit $rc)"
    awk '/^### /{ step = "" } { step = step $0 "\n" } END { printf "%s", step }' "$BUILD_LOG" | tail -n 40 | sed 's/^/     | /'
    die "$label failed. The full build output is in $BUILD_LOG"
  fi
  read -r avail swap < <(mem_free)
  say "done in $(dur $((SECONDS - t0)))   free now: $avail MB memory, $swap MB swap"
}

panel_note() {
  local cur
  cur="$(sed -n 's/^APP_VERSION=//p' "$COMPOSE_DIR/.env" 2>/dev/null | tr -d "\"'" | tail -n 1)"
  if [ -n "$cur" ] && [ "$cur" != "$APP_VERSION" ]; then
    say ""
    say "Note: SixPanel still has APP_VERSION=$cur for this app. Set APP_VERSION=$APP_VERSION, APP_COMMIT=$APP_COMMIT and"
    say "APP_BUILT_AT=$APP_BUILT_AT on the app's environment page in SixPanel, so that a later Start from the panel labels the images"
    say "with this version. Start from the panel only when needed: with nothing cached it builds everything at once."
  fi
}

# shellcheck disable=SC2329  # called from a trap
on_signal() {
  trap - INT TERM
  say ""
  say "Interrupted."
  exit 130
}

# shellcheck disable=SC2329  # called from a trap
on_exit() {
  local rc=$?
  set +e
  if [ -n "$BUILD_PID" ]; then
    kill -TERM -- "-$BUILD_PID" 2>/dev/null || kill -TERM "$BUILD_PID" 2>/dev/null
    sleep 3
    kill -KILL -- "-$BUILD_PID" 2>/dev/null
  fi
  watchdog_stop
  if [ "$rc" -ne 0 ]; then
    case "$PHASE" in
      prep)   say "Nothing was changed. The live site still runs $RUNNING." ;;
      build)  restore_src
              say "The live site was not touched: it still runs $RUNNING." ;;
      switch) say "The containers were switched to $APP_VERSION ($APP_COMMIT), but the release did not finish its checks."
              say "To go back: run this script with the previous commit, ${OLD_SHA:0:9} (its stages are cached, so it is quick)."
              [ -n "$DB_BACKUP" ] && say "Restore the database backup $DB_BACKUP only if a migration of this release must be undone (docs/operations/BACKUP_RESTORE.md)." ;;
    esac
    [ -n "${LOG:-}" ] && say "Log: $LOG"
  fi
  [ -n "${DEPLOY_LIVE_TARGET_COPY:-}" ] && rm -f "$DEPLOY_LIVE_TARGET_COPY"
  return "$rc"
}

main() {
  ORIG_ARGS=("$@")
  local ref="" avail swap disk cfg main_svc ctx df target_stage df_rel s
  while [ $# -gt 0 ]; do
    case "$1" in
      --check) CHECK_ONLY=1 ;;
      -h|--help) sed -n '2,/^set -euo pipefail/p' "${BASH_SOURCE[0]}" | sed '$d; s/^# \{0,1\}//'; exit 0 ;;
      -*) die "unknown option $1 (usage: deploy-live.sh [--check] <commit> [branch])" ;;
      *) if [ -z "$ref" ]; then ref="$1"; else BRANCH="$1"; fi ;;
    esac
    shift
  done
  [ -n "$ref" ] || die "usage: deploy-live.sh [--check] <commit> [branch]"
  [ "$(id -u)" -eq 0 ] || die "run it as root"
  for c in git docker jq curl gzip flock setsid awk; do command -v "$c" > /dev/null || die "$c is not installed"; done
  [ -d "$SRC/.git" ] || die "$SRC is not a git checkout"
  cd "$COMPOSE_DIR"

  git -C "$SRC" fetch -q origin "$BRANCH"
  TARGET="$(git -C "$SRC" rev-parse -q --verify "$ref^{commit}")" || die "commit $ref was not found (branch $BRANCH)"
  use_target_copy

  exec 9> "$LOCK_FILE"
  flock -n 9 || die "another release is running (lock: $LOCK_FILE)"
  trap on_exit EXIT
  trap on_signal INT TERM

  RUN_DIR="$LOG_ROOT/$(date -u +%Y%m%d-%H%M%S)-${TARGET:0:9}"
  if [ "$CHECK_ONLY" = 1 ]; then RUN_DIR="$RUN_DIR-check"; fi
  mkdir -p "$RUN_DIR"
  chmod 700 "$LOG_ROOT" "$RUN_DIR"
  LOG="$RUN_DIR/release.log"
  BUILD_LOG="$RUN_DIR/build.log"
  MEM_LOG="$RUN_DIR/memory.log"
  PATCH="$RUN_DIR/server-edits.patch"
  PID_FILE="$RUN_DIR/build.pid"
  STOP_FLAG="$RUN_DIR/stopped-by-watchdog"
  exec > >(tee -a "$LOG") 2>&1

  OLD_SHA="$(git -C "$SRC" rev-parse HEAD)"
  RUNNING="$(running_version)"
  export APP_COMMIT APP_VERSION APP_BUILT_AT
  APP_COMMIT="$(git -C "$SRC" rev-parse --short "$TARGET")"
  APP_VERSION="1.0.$(git -C "$SRC" rev-list --count "$TARGET")"
  APP_BUILT_AT="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
  say "Al Bahar release $APP_VERSION ($APP_COMMIT) from $BRANCH$([ "$CHECK_ONLY" = 1 ] && printf ', check only')"
  say "Running now: $RUNNING"

  step "Checks (nothing is changed yet)"
  if [ -z "${ALLOW_OFF_BRANCH:-}" ] && ! git -C "$SRC" merge-base --is-ancestor "$TARGET" FETCH_HEAD; then
    die "$APP_COMMIT is not on origin/$BRANCH, so CI has not checked it (ALLOW_OFF_BRANCH=1 releases it anyway)"
  fi
  say "   commit        on origin/$BRANCH: $(git -C "$SRC" log -1 --format=%s "$TARGET")"

  read -r avail swap < <(mem_free)
  if [ $((avail + swap)) -lt "$MIN_START_MB" ]; then
    die "only $avail MB memory + $swap MB swap are free; the build needs about $MIN_START_MB MB. Add swap in SixPanel (Server > Disk > Swap; 4 GB is enough) or try when the server is quieter (MIN_START_MB=0 skips this check)."
  fi
  say "   memory        $avail MB free + $swap MB swap (needs $MIN_START_MB MB)"

  disk="$(df -Pm "$(docker info -f '{{.DockerRootDir}}')" | awk 'NR == 2 { print $4 }')"
  [ "$disk" -ge "$MIN_DISK_MB" ] || die "only $disk MB of disk are free for Docker; the build needs about $MIN_DISK_MB MB"
  say "   disk          $disk MB free (needs $MIN_DISK_MB MB)"

  git -C "$SRC" diff --binary HEAD > "$PATCH"
  if [ -s "$PATCH" ]; then
    say "   server edits  $(git -C "$SRC" diff --shortstat HEAD | sed 's/^ *//')"
    git -C "$SRC" diff --stat=100 HEAD | sed '$d; s/^ */                   /'
    if patch_check "$TARGET"; then
      EDITS=apply
      say "                 they apply on top of $APP_COMMIT and will be put back"
    elif patch_check "$TARGET" --reverse; then
      EDITS=included
      say "                 $APP_COMMIT already contains them: nothing to put back"
    else
      die "the server's own edits do not apply on top of $APP_COMMIT: $(tr '\n' ' ' < "$RUN_DIR/patch-check.txt"). Bring them into the code, or update them by hand. They are saved in $PATCH"
    fi
  else
    rm -f "$PATCH"
    say "   server edits  none"
  fi

  cfg="$("${DC[@]}" config --format json)" || die "compose.yaml is not valid"
  mapfile -t SERVICES < <(jq -r '.services | to_entries[] | select(.value.build) | .key' <<< "$cfg")
  [ "${#SERVICES[@]}" -gt 0 ] || die "no service in compose.yaml builds an image"
  main_svc="${SERVICES[0]}"
  for s in "${SERVICES[@]}"; do [ "$s" = app ] && main_svc=app; done
  # The main service first: it does the real work; the others then come from the cache.
  mapfile -t SERVICES < <(printf '%s\n' "$main_svc"; printf '%s\n' "${SERVICES[@]}" | grep -vx "$main_svc")
  ctx="$(jq -r --arg s "$main_svc" '.services[$s].build.context' <<< "$cfg")"
  df="$(jq -r --arg s "$main_svc" '.services[$s].build.dockerfile // "Dockerfile"' <<< "$cfg")"
  target_stage="$(jq -r --arg s "$main_svc" '.services[$s].build.target // ""' <<< "$cfg")"
  # The same build arguments as compose passes, so that the stages built here are the cache compose then uses.
  mapfile -t BUILD_ARGS < <(jq -r --arg s "$main_svc" '.services[$s].build.args // {} | to_entries[] | "--build-arg=\(.key)=\(.value)"' <<< "$cfg")
  df_rel="$(realpath -m --relative-to="$SRC" "$ctx/$df")"
  # Stages: every named stage before the target (or before the last stage when compose names no target).
  local all=()
  mapfile -t all < <(git -C "$SRC" show "$TARGET:$df_rel" \
    | awk 'toupper($1) == "FROM" { print ((NF >= 4 && toupper($(NF - 1)) == "AS") ? $NF : "-") }')
  STAGES=()
  for s in "${all[@]}"; do
    [ -n "$target_stage" ] && [ "$s" = "$target_stage" ] && break
    [ "$s" != "-" ] && STAGES+=("$s")
  done
  if [ -z "$target_stage" ] && [ "${#all[@]}" -gt 0 ] && [ "${all[${#all[@]} - 1]}" != "-" ]; then
    unset 'STAGES[${#STAGES[@]}-1]'
  fi
  say "   will build    stages: ${STAGES[*]:-none}; then images: ${SERVICES[*]} (one at a time)"

  if [ "$CHECK_ONLY" = 1 ]; then
    say ""
    say "Check only: every check passed and nothing was changed."
    return 0
  fi

  step "Check out $APP_COMMIT"
  PHASE=build
  git -C "$SRC" reset -q --hard "$TARGET"
  if [ "$EDITS" = apply ]; then
    git -C "$SRC" apply "$PATCH"
    say "   src/ is on $APP_COMMIT, with the server edits put back"
  else
    say "   src/ is on $APP_COMMIT"
  fi

  step "Build, one step at a time (full output: $BUILD_LOG)"
  local t_build=$SECONDS
  watchdog_start
  for s in "${STAGES[@]}"; do
    run_step "stage $s" docker buildx build --progress=plain --output type=cacheonly --target "$s" \
      "${BUILD_ARGS[@]}" -f "$ctx/$df" "$ctx"
  done
  for s in "${SERVICES[@]}"; do
    run_step "image $s" "${DC[@]}" build "$s"
  done
  watchdog_stop
  say "   built in $(dur $((SECONDS - t_build))); lowest free: $(mem_low_point)"

  step "Back up the database"
  if [ -n "${SKIP_DB_BACKUP:-}" ]; then
    say "   skipped (SKIP_DB_BACKUP is set)"
  else
    mkdir -p "$BACKUP_DIR"
    DB_BACKUP="$BACKUP_DIR/pre-$APP_COMMIT-$(date -u +%Y%m%d-%H%M%S).sql.gz"
    ( umask 077
      "${DC[@]}" exec -T postgres sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB"' | gzip -6 > "$DB_BACKUP.part" ) \
      || die "the database backup failed"
    if ! gzip -t "$DB_BACKUP.part" || [ "$(stat -c %s "$DB_BACKUP.part")" -lt 10240 ]; then
      die "the database backup looks wrong: $DB_BACKUP.part"
    fi
    mv "$DB_BACKUP.part" "$DB_BACKUP"
    say "   $DB_BACKUP ($(du -h "$DB_BACKUP" | cut -f1))"
  fi

  step "Switch to $APP_VERSION ($APP_COMMIT)"
  PHASE=switch
  "${DC[@]}" up -d --no-build 2>&1 | sed 's/^/   /'
  if grep -qx init <<< "$(printf '%s\n' "${SERVICES[@]}")"; then
    say "   migrations:"
    "${DC[@]}" logs --no-log-prefix init 2>/dev/null | grep -E 'DONE|FAIL|Nothing to migrate' | sed 's/^ */     /' || say "     (none)"
  fi
  sleep 3
  if "${DC[@]}" exec -T web nginx -s reload > /dev/null 2>&1; then
    say "   nginx reloaded"
  else
    say "   nginx could not be reloaded; if the site shows 502, run: ${DC[*]} exec web nginx -s reload"
  fi

  local code="" deadline=$((SECONDS + HEALTH_WAIT_S)) live
  while [ "$SECONDS" -lt "$deadline" ]; do
    code="$(curl -s -o /dev/null -m 10 -w '%{http_code}' -A 'albahar-deploy' "$HEALTH_URL" || true)"
    [ "$code" = 200 ] && break
    sleep 2
  done
  [ "$code" = 200 ] || die "$HEALTH_URL did not answer 200 within $HEALTH_WAIT_S s (last answer: ${code:-none}). See: ${DC[*]} logs --tail=80 app"
  live="$(running_version)"
  [ "$live" = "$APP_VERSION ($APP_COMMIT)" ] || die "the site answers, but the app reports $live instead of $APP_VERSION ($APP_COMMIT)"
  PHASE="done"

  step "Done: $APP_VERSION ($APP_COMMIT) is live"
  "${DC[@]}" ps --format '   {{.Name}}  {{.Status}}' || true
  say "   health: 200 from $HEALTH_URL"
  [ -n "$DB_BACKUP" ] && say "   database backup: $DB_BACKUP"
  say "   log: $LOG"
  panel_note
}

# Everything above is only definitions, so bash has read the whole file before anything runs: the checkout in step 2 rewrites
# this file in src/ and must not change what is running.
main "$@"; exit $?
