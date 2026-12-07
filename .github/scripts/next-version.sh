#!/usr/bin/env bash
# Next release version for a deploy of main (docs/global/DEPLOY.md § Releases).
#
# Every successful deploy of main is one RELEASE, tagged vMAJOR.MINOR.PATCH by
# deploy-ghcr.yml. The bump comes from the merged commit's title — PRs are
# squash-merged with a conventional title ("feat(revenue): …", "fix(…): …"):
#
#   feat: …            → minor   v1.4.2 → v1.5.0
#   type!: … / a body with "BREAKING CHANGE"
#                      → major   v1.4.2 → v2.0.0
#   anything else      → patch   v1.4.2 → v1.4.3   (fix, chore, docs, refactor …)
#
# No v* tag yet → v1.0.0. The release number is how many releases there have
# been, this one included (count of v* tags + 1).
#
# Input:  COMMIT_MESSAGE (env) — the merged commit's full message; empty = patch.
# Output: version=vX.Y.Z and release=N, appended to $GITHUB_OUTPUT when set,
#         always echoed to stdout.
set -euo pipefail

message="${COMMIT_MESSAGE:-}"
subject="${message%%$'\n'*}"

last="$(git tag --list 'v*' --sort=-v:refname | grep -E '^v[0-9]+\.[0-9]+\.[0-9]+$' | head -n1 || true)"
count="$(git tag --list 'v*' | grep -cE '^v[0-9]+\.[0-9]+\.[0-9]+$' || true)"

if [[ -z "$last" ]]; then
  version="v1.0.0"
else
  IFS=. read -r major minor patch <<<"${last#v}"
  if [[ "$subject" =~ ^[a-zA-Z]+(\([^\)]*\))?! ]] || grep -q 'BREAKING CHANGE' <<<"$message"; then
    major=$((major + 1)); minor=0; patch=0
  elif [[ "$subject" =~ ^feat(\([^\)]*\))?: ]]; then
    minor=$((minor + 1)); patch=0
  else
    patch=$((patch + 1))
  fi
  version="v${major}.${minor}.${patch}"
fi
release=$((count + 1))

echo "version=${version}"
echo "release=${release}"
if [[ -n "${GITHUB_OUTPUT:-}" ]]; then
  {
    echo "version=${version}"
    echo "release=${release}"
  } >>"$GITHUB_OUTPUT"
fi
