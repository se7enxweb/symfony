#!/usr/bin/env bash
# Runs the PHPUnit suite of one component, bridge or bundle of this tree.
# Every symfony/* package it needs comes from this checkout (path repositories),
# never from Packagist, so the suite tests the code of this branch.
# Usage: .github/component-tests.sh Component/HttpFoundation
set -euo pipefail

component="$1"
root="$(cd "$(dirname "$0")/.." && pwd)"
dir="$root/src/Symfony/$component"
bridge_dir="${RUNNER_TEMP:-$root/.ci}/phpunit-bridge"

# Composer guesses 3.4.x-dev for every path package from a branch named 3.4.
git -C "$root" checkout -q -B 3.4

if [ ! -x "$bridge_dir/vendor/bin/simple-phpunit" ]; then
    mkdir -p "$bridge_dir"
    composer --working-dir="$bridge_dir" require --no-interaction --no-progress symfony/phpunit-bridge:^5.4
fi

cd "$dir"
composer config minimum-stability dev
composer config prefer-stable true
composer config audit.block-insecure false || true
composer config repositories.local '{"type": "path", "url": "../../*/*", "options": {"symlink": true}}'
COMPOSER_ROOT_VERSION=3.4.x-dev composer update --no-interaction --no-progress --prefer-dist

export SYMFONY_PHPUNIT_VERSION="${SYMFONY_PHPUNIT_VERSION:-9.6}"
export SYMFONY_PHPUNIT_REMOVE_RETURN_TYPEHINT=1
export SYMFONY_PHPUNIT_DIR="$bridge_dir/.phpunit"
export SYMFONY_DEPRECATIONS_HELPER=disabled
"$bridge_dir/vendor/bin/simple-phpunit" --colors=never
