#!/usr/bin/env bash
# Runs the PHPUnit suite of one component, bridge or bundle of this tree.
# Every symfony/* package of this tree that it needs comes from this checkout
# (path repositories, constraints pinned to 3.4.x-dev), never from Packagist,
# so the suite tests the code of this branch. Failures that predate PHP 8
# support are listed in .github/known-failures/; any other failure fails.
# Usage: .github/component-tests.sh Component/HttpFoundation
set -euo pipefail

component="$1"
root="$(cd "$(dirname "$0")/.." && pwd)"
dir="$root/src/Symfony/$component"
work="${RUNNER_TEMP:-$root/.ci}"
bridge_dir="$work/phpunit-bridge"
known="$root/.github/known-failures/${component//\//-}.txt"

# Composer guesses 3.4.x-dev for every path package from a branch named 3.4.
git -C "$root" checkout -q -B 3.4

if [ ! -x "$bridge_dir/vendor/bin/simple-phpunit" ]; then
    mkdir -p "$bridge_dir"
    composer --working-dir="$bridge_dir" require --no-interaction --no-progress symfony/phpunit-bridge:^5.4
fi

local_packages="$(jq -R -s 'split("\n") | map(select(length > 0))' < <(jq -r .name "$root"/src/Symfony/*/*/composer.json "$root"/src/Symfony/Component/Security/*/composer.json))"

cd "$dir"
jq --argjson local "$local_packages" '
    def pin: with_entries(if (.key as $k | $local | index($k)) then .value = "3.4.x-dev" else . end);
    (.require |= pin)
    | (if has("require-dev") then ."require-dev" |= (pin | if has("phpdocumentor/reflection-docblock") then ."phpdocumentor/reflection-docblock" = "^5.2" else . end) else . end)
' composer.json > "$work/composer.json.tmp"
cat "$work/composer.json.tmp" > composer.json

tests=()
case "$component" in
    Bridge/Doctrine)
        # doctrine/common ~2.4 caps doctrine/orm at versions that do not run on
        # PHP 8, so only the remember-me token provider, which needs DBAL alone,
        # is tested here.
        jq '(."require-dev" |= (del(."doctrine/orm", ."doctrine/data-fixtures") | ."doctrine/dbal" = "^2.13.1"))' composer.json > "$work/composer.json.tmp"
        cat "$work/composer.json.tmp" > composer.json
        tests=(Tests/Security/RememberMe)
        ;;
esac

composer config minimum-stability dev
composer config prefer-stable true
composer config audit.block-insecure false || true
composer config repositories.security "{\"type\": \"path\", \"url\": \"$root/src/Symfony/Component/Security/*\", \"options\": {\"symlink\": true}}"
composer config repositories.local "{\"type\": \"path\", \"url\": \"$root/src/Symfony/*/*\", \"options\": {\"symlink\": true}}"
COMPOSER_ROOT_VERSION=3.4.x-dev composer update --no-interaction --no-progress --prefer-dist

export SYMFONY_PHPUNIT_VERSION="${SYMFONY_PHPUNIT_VERSION:-9.6}"
export SYMFONY_PHPUNIT_REMOVE_RETURN_TYPEHINT=1
export SYMFONY_PHPUNIT_DIR="$bridge_dir/.phpunit"
export SYMFONY_DEPRECATIONS_HELPER=disabled

junit="$work/junit.xml"
status=0
"$bridge_dir/vendor/bin/simple-phpunit" --colors=never --log-junit "$junit" "${tests[@]}" || status=$?
if [ "$status" -ne 0 ] && [ ! -s "$junit" ]; then
    echo "PHPUnit exited with $status and wrote no report." >&2
    exit "$status"
fi
python3 "$root/.github/check-known-failures.py" "$junit" "$known"
