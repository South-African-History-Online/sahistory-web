#!/bin/bash
# Install the locked dependencies and apply patches that changed.
#
# composer install skips a package whose version is already installed, so a new
# patch for it would never land. Reinstall the patched packages whenever
# patches.lock.json differs from the copy saved by the last deploy.
set -e

cd "$(dirname "$0")/.."

APPLIED=vendor/.patches-applied.json

composer install --no-dev --optimize-autoloader --no-interaction

if ! cmp -s patches.lock.json "$APPLIED"; then
    # shellcheck disable=SC2016
    PACKAGES=$(php -r '
        $names = [];
        foreach (array_filter(array_slice($argv, 1), "is_file") as $file) {
            $names += json_decode(file_get_contents($file), TRUE, 512, JSON_THROW_ON_ERROR)["patches"];
        }
        echo implode(" ", array_keys($names));
    ' patches.lock.json "$APPLIED")
    # A visitor who arrives while a module is gone makes PHP remember its classes
    # as missing until PHP restarts. Apache answers 503 as long as this file exists.
    trap 'rm -f webroot/.updating' EXIT
    touch webroot/.updating
    sleep 3
    # Removed first, so that a failed reinstall is tried again next time.
    rm -f "$APPLIED"
    # Packages installed from git refuse a reinstall because the old patch counts
    # as a local change.
    # shellcheck disable=SC2086
    COMPOSER_DISCARD_CHANGES=true composer reinstall $PACKAGES --optimize-autoloader --no-interaction
    cp patches.lock.json "$APPLIED"
fi
