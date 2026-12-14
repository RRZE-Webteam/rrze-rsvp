#!/usr/bin/env bash
# Package the tracked runtime files, including the current local build.
# Use a new directory outside the web root so archives cannot be served by WordPress.
set -euo pipefail

if [[ $# != 1 || -e "$1" || -L "$1" ]]; then
    echo "Usage: bash tools/build-release.sh NEW_OUTPUT_DIRECTORY" >&2
    exit 1
fi

root=$(git -C "$(dirname "$0")" rev-parse --show-toplevel)
version=$(awk '/^Version:/ {print $2; exit}' "$root/rrze-rsvp.php")
[[ $version =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]
archive="rrze-rsvp-$version.zip"
mkdir -- "$1"
cd -- "$1"
mkdir rrze-rsvp
export COPYFILE_DISABLE=1
git -C "$root" ls-files -z -- rrze-rsvp.php config includes assets blocks build languages vendor LICENSE |
    tar -C "$root" -cf - --null -T - | tar -C rrze-rsvp -xf -
for file in rrze-rsvp.php vendor/autoload.php build/shortcode.js build/email/layout.html \
    blocks/course-booking/block.json build/blocks/rsvp/block.json build/blocks/rsvp/render.php; do
    test -s "rrze-rsvp/$file" || { echo "Missing runtime file: $file" >&2; exit 1; }
done
zip -q -r "$archive" rrze-rsvp
unzip -tq "$archive"
shasum -a 256 "$archive"
