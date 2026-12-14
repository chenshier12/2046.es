#!/usr/bin/env bash
set -euo pipefail

root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
destination="${1:-$root/dist}"
mkdir -p "$destination"
destination="$(realpath "$destination")"

stage="$(mktemp -d)"
(
    cd "$root/theme"
    zip -qr "$stage/2046-theme-1.0.0.zip" 2046
)
(
    cd "$root/plugin"
    zip -qr "$stage/2046-core-1.0.0.zip" 2046-core
)
for archive in "$stage"/*.zip; do
    unzip -tq "$archive"
    mv "$archive" "$destination/"
done
rmdir "$stage"
(
    cd "$destination"
    sha256sum 2046-theme-1.0.0.zip 2046-core-1.0.0.zip > SHA256SUMS
)
