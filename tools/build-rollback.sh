#!/usr/bin/env bash
# Build the temporary 2.11.8 recovery package from immutable Git objects.
# Only Schedule.php changes. All five booking queries exclude course records.
set -euo pipefail

if [[ $# != 1 || -e "$1" || -L "$1" ]]; then
    echo "Usage: bash tools/build-rollback.sh NEW_OUTPUT_DIRECTORY" >&2
    exit 1
fi

root=$(git -C "$(dirname "$0")" rev-parse --show-toplevel)
base=d18599e1572ec36985aa0dfed6d0a7497303ef72
schedule=9df4fa323aad926d50faddf09fed3c6c98c8f51e
git -C "$root" cat-file -e "$base^{commit}"
git -C "$root" cat-file -e "$schedule^{blob}"

mkdir -- "$1"
cd -- "$1"
git -C "$root" archive --prefix=rrze-rsvp/ "$base" -- \
    rrze-rsvp.php config includes assets build languages vendor LICENSE README.md | tar -xf -
git -C "$root" cat-file blob "$schedule" > rrze-rsvp/includes/Schedule.php
php -l rrze-rsvp/includes/Schedule.php
zip -q -r rrze-rsvp-2.11.8-rollback.zip rrze-rsvp
unzip -tq rrze-rsvp-2.11.8-rollback.zip
shasum -a 256 rrze-rsvp-2.11.8-rollback.zip
