#!/usr/bin/env bash
set -euo pipefail

major=$1
destination=$2
root=$(cd "$(dirname "$0")/../.." && pwd)

composer create-project laravel/laravel "$destination" "^$major.0" --no-interaction --prefer-dist --no-dev --no-progress
destination=$(cd "$destination" && pwd)
git -C "$root" archive --format=zip --prefix=livewire-molecule/ -o "$destination/molecule.zip" HEAD
php "$root/tests/Installed/add-package.php" "$destination" "$(git -C "$root" rev-parse HEAD)"
composer --working-dir="$destination" update georgebuilds/livewire-molecule --with-dependencies --no-dev --no-interaction --prefer-dist --no-progress
cp -R "$root/tests/Installed/fixture/." "$destination/"
cp "$root/tests/Support/BrowserStructures.php" "$destination/tests/BrowserStructures.php"
