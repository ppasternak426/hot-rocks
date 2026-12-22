set -euo pipefail
probe() {
  local page="$RUNNER_TEMP/page" headers="$RUNNER_TEMP/headers" path
  for path in index.html book/index.html robots.txt sitemap.xml content-revision.txt; do
    curl -fsS --max-time 15 -D "$headers" -o "$page" "$SITE/${path%index.html}?run=$GITHUB_RUN_ID" || return 1
    cmp -s "release/$path" "$page" || return 1
    if grep -Eiq '^x-robots-tag:.*noindex' "$headers"; then return 1; fi
  done
  test "$(curl -sS --max-time 15 -o "$page" -w '%{http_code}' "$SITE/missing-$GITHUB_RUN_ID/")" = 404 || return 1
  cmp -s release/404.html "$page" || return 1
  test "$(curl -fsS --max-time 15 -o /dev/null -w '%{redirect_url}' "https://www.thehotrockssauna.co.uk/book/?check=1")" = "$SITE/book/?check=1" || return 1
  curl -fsS --max-time 15 -D "$headers" -o /dev/null "$SITE/service/private-session/?check=1" || return 1
  tr -d '\r' < "$headers" | grep -Fxi "Location: $SITE/sessions/?check=1#private-sessions" >/dev/null || return 1
  test "$(curl -fsS --max-time 15 -o /dev/null -w '%{redirect_url}' "$SITE/about-us/?check=1")" = "$SITE/sessions/?check=1"
}
for attempt in {1..10}; do
  if probe; then exit 0; fi
  sleep 6
done
echo '::error::Public site verification failed. Pause releases and check rollback.'
exit 1
