set -euo pipefail
curl -fsS --retry 2 --max-time 30 --get \
  'https://mdwbejwr.api.sanity.io/v2026-03-01/data/query/production' \
  --data-urlencode 'perspective=published' \
  --data-urlencode 'query=*[!(_id in path("_.**"))] | order(_id asc){_id,_rev}' > "$RUNNER_TEMP/content.json"
jq -e '.result | length > 0' "$RUNNER_TEMP/content.json" > /dev/null
revision=$(jq -cS '.result' "$RUNNER_TEMP/content.json" | sha256sum | cut -d' ' -f1)
echo "$revision"
