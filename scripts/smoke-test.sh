#!/bin/bash
# Load key production pages after a deploy and fail unless each one answers
# HTTP 200 without PHP error text.
#
# Runs on the web server and asks it directly: Cloudflare answers GitHub's
# runners with a 403. The certificate is not checked, because the request never
# leaves the server.
set -e

HOST=sahistory.org.za
ADDRESS=$(hostname -i | awk '{print $1}')
ERROR_PATTERN='Fatal error|PHP Fatal|The website encountered an unexpected error'
BODY=$(mktemp)
trap 'rm -f "$BODY"' EXIT

FAILED=0
while read -r PAGE; do
    : > "$BODY"
    STATUS=$(curl -sk -o "$BODY" -w '%{http_code}' --max-time 30 --retry 2 --retry-delay 5 \
        --resolve "${HOST}:443:${ADDRESS}" "https://${HOST}${PAGE}") || true
    if [ "$STATUS" != 200 ]; then
        echo "::error::${PAGE} - HTTP ${STATUS} (expected 200)"
        FAILED=1
    elif grep -qiE "$ERROR_PATTERN" "$BODY"; then
        echo "::error::${PAGE} - PHP error in the page"
        FAILED=1
    else
        echo "✓ ${PAGE}"
    fi
done <<'PAGES'
/
/politics-society
/biographies
/people/dr-abdullah-abdurahman
/article/cradle-humankind
/search
/search?search_api_fulltext=mandela
PAGES

exit "$FAILED"
