#!/usr/bin/env bash
# Smoke test for a running Blazing Sun stack: checks the things unit tests
# cannot see (nginx rules, real HTTP responses).
#
#   docker/smoke-test.sh                          # the deployed site
#   BASE_URL=https://local.wordpress.com RESOLVE_IP=192.168.0.109 docker/smoke-test.sh
#
# BASE_URL    site to test (default: the production domain)
# RESOLVE_IP  optional: send requests for BASE_URL's host to this IP (no DNS / hosts entry needed)
set -u

BASE_URL="${BASE_URL:-https://wordpress.blazingsun.space}"
BASE_URL="${BASE_URL%/}"
HOST="${BASE_URL#*://}"
THEME="/wp-content/themes/blazing-sun"

CURL=(curl -sS --max-time 20)
if [ -n "${RESOLVE_IP:-}" ]; then
    CURL+=(--resolve "${HOST}:443:${RESOLVE_IP}" --resolve "${HOST}:80:${RESOLVE_IP}")
fi

failures=0

expect_status() { # <expected status, or a pattern such as '40[34]'> <path> <why>
    local got
    got="$("${CURL[@]}" -o /dev/null -w '%{http_code}' "${BASE_URL}$2")"
    # shellcheck disable=SC2053 # the right side is a pattern on purpose
    if [[ "$got" == $1 ]]; then
        echo "ok    $1 ${2:0:70}"
    else
        echo "FAIL  $2 returned $got, expected $1 ($3)"
        failures=$((failures + 1))
    fi
}

expect_status 200 "/" "home page must load"
expect_status 200 "/wp-login.php" "login page must load"
expect_status 200 "/wp-json/blazing-sun/v1/search?q=test" "search API must answer"
# 403 = denied by the web server, 404 = not on the server (the release bundle leaves development files out).
expect_status '40[34]' "/wp-content/debug.log" "debug log must not be public"
expect_status '40[34]' "${THEME}/tests/bootstrap.php" "test code must not be reachable"
expect_status 403 "${THEME}/vendor/composer/installed.json" "dependency list must not be public"
expect_status '40[34]' "${THEME}/composer.json" "build metadata must not be public"
expect_status '40[34]' "${THEME}/phpunit.xml" "build metadata must not be public"
expect_status '40[34]' "/wp-content/uploads/x.php" "uploads must never run as PHP"

# A very long search must be cut down, not turned into a huge SQL query.
long_query="$(printf 'a%.0s' $(seq 1 5000))"
expect_status 200 "/wp-json/blazing-sun/v1/search?q=${long_query}" "long search text must be handled"

# The captcha answer must only leave the server as an image.
captcha="$("${CURL[@]}" "${BASE_URL}/wp-json/blazing-sun-auth/v1/contact/captcha")"
if echo "$captcha" | grep -q '"image":"data:image' && ! echo "$captcha" | grep -q '"code"'; then
    echo "ok    captcha is an image and does not include its answer"
else
    echo "FAIL  captcha response must contain an image and no plain-text code"
    failures=$((failures + 1))
fi

# Plain http must redirect to https.
http_status="$("${CURL[@]}" -o /dev/null -w '%{http_code}' "http://${HOST}/")"
if [ "$http_status" = "301" ] || [ "$http_status" = "308" ]; then
    echo "ok    http redirects to https"
else
    echo "FAIL  http://${HOST}/ returned ${http_status}, expected a redirect to https"
    failures=$((failures + 1))
fi

echo
if [ "$failures" -gt 0 ]; then
    echo "${failures} check(s) failed for ${BASE_URL}"
    exit 1
fi
echo "All checks passed for ${BASE_URL}"
