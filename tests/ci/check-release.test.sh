#!/usr/bin/env bash
# Tests for scripts/ci/check-release.sh, using a throwaway git repository.
# Run: tests/ci/check-release.test.sh
set -euo pipefail

script="$(cd "$(dirname "$0")/../.." && pwd)/scripts/ci/check-release.sh"
repo="$(mktemp -d)"
trap 'rm -rf "$repo"' EXIT
failures=0

git_quiet() { git -C "$repo" -c user.name=t -c user.email=t@t "$@" > /dev/null 2>&1; }
commit() { git_quiet commit --allow-empty -m "$1"; }
expect() { # expect <pass|fail> <description> <tag> [expected output fragment]
	local want="$1" name="$2" tag="$3" fragment="${4:-}" output status
	output="$(cd "$repo" && RELEASE_TAG="$tag" MAIN_BRANCH_REF=master GITHUB_STEP_SUMMARY=/dev/null "$script" 2>&1)" && status=pass || status=fail
	if [[ "$status" == "$want" && ( -z "$fragment" || "$output" == *"$fragment"* ) ]]; then
		echo "  ✅ $name"
	else
		echo "  ❌ $name (wanted $want${fragment:+ containing \"$fragment\"}, got $status)"; echo "$output" | sed 's/^/       /'
		failures=$((failures + 1))
	fi
}

echo "check-release.sh"
git_quiet init -b master
commit one
git_quiet tag v1.0.0
expect pass "first-ever release is allowed"                    v1.0.0 "(first release)"

commit two
git_quiet tag v1.0.1
git_quiet tag v1.0.1-copy              # not vX.Y.Z, so never treated as a release
expect fail "older release cannot be redeployed (no rollback)" v1.0.0 "must be higher than v1.0.1"
expect pass "redeploying the latest release is allowed"        v1.0.1 "(previous release: v1.0.0)"
expect fail "non-semver tag is rejected"                       v1.0   "vX.Y.Z"
expect fail "suffixed tag is rejected"                         v1.0.1-copy "vX.Y.Z"

git_quiet checkout -b feature
commit three
git_quiet tag v1.0.2
expect fail "tagged commit must already be on master"          v1.0.2 "not on master"
git_quiet checkout master
git_quiet merge --ff-only feature
expect pass "same tag passes once merged into master"          v1.0.2 "(previous release: v1.0.1)"

if (( failures > 0 )); then echo "$failures test(s) failed"; exit 1; fi
echo "All check-release tests passed"
