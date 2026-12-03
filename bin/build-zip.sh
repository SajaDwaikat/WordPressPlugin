#!/usr/bin/env bash
# Builds the release zip: site-owner-seo-<version>.zip, without tests, relay, docs and other development files.
# Run from anywhere: bash bin/build-zip.sh
set -euo pipefail
root="$(cd "$(dirname "$0")/.." && pwd)"
version="$(grep -m1 '^ \* Version:' "$root/site-owner-seo.php" | sed 's/.*Version:[[:space:]]*//' | tr -d '\r')"
stable="$(grep -m1 '^Stable tag:' "$root/readme.txt" | sed 's/Stable tag:[[:space:]]*//' | tr -d '\r')"
if [ "$version" != "$stable" ]; then
	echo "Version mismatch: plugin header $version, readme Stable tag $stable" >&2
	exit 1
fi
out="$root/site-owner-seo-$version.zip"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
mkdir "$tmp/site-owner-seo"
(cd "$root" && tar --exclude-from=.distignore -cf - .) | (cd "$tmp/site-owner-seo" && tar -xf -)
for f in includes/Google/OAuthFlow.php site-owner-seo.php readme.txt; do
	[ -f "$tmp/site-owner-seo/$f" ] || { echo "Missing $f in package" >&2; exit 1; }
done
for d in tests relay bin docs; do
	[ ! -e "$tmp/site-owner-seo/$d" ] || { echo "$d must not be in the package" >&2; exit 1; }
done
rm -f "$out"
(cd "$tmp" && zip -qr "$out" site-owner-seo)
echo "Built $out ($(du -h "$out" | cut -f1)), version $version"
