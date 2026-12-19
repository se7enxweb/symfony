#!/usr/bin/env bash
# Runs the PHPUnit suite of one component, bridge or bundle of this tree.
# Every symfony/* package the suite needs comes from this checkout (path
# repositories at <branch>.x-dev), never from Packagist, so the suite tests
# the code of this branch. Like upstream, the tty, benchmark, intl-data,
# integration and transient groups (services, terminals, network) are left out.
# Failures listed in .github/known-failures/ are
# reported but allowed; any other failure fails the job.
# Usage: .github/synergy-component-tests.sh Component/HttpFoundation
set -euo pipefail

component="$1"
shift
# Further arguments are test paths inside the component (default: the whole suite).
root="$(cd "$(dirname "$0")/.." && pwd)"
dir="$root/src/Symfony/$component"
work="${RUNNER_TEMP:-$root/.ci}"
bridge_dir="$work/phpunit-bridge"
known="$root/.github/known-failures/${component//\//-}.txt"

kernel="$root/src/Symfony/Component/HttpKernel/Kernel.php"
major="$(sed -n 's/.*const MAJOR_VERSION = \([0-9]*\);.*/\1/p' "$kernel")"
minor="$(sed -n 's/.*const MINOR_VERSION = \([0-9]*\);.*/\1/p' "$kernel")"
branch="$major.$minor"

# Composer guesses <branch>.x-dev for every path package from the branch name.
git -C "$root" checkout -q -B "$branch"

# The PHPUnit version this branch's own ./phpunit wrapper picks on current PHP.
versions="$(grep -o 'SYMFONY_PHPUNIT_VERSION=[0-9.]*' "$root/phpunit" | cut -d= -f2)"
if [ "$major" -ge 7 ]; then picked="$(echo "$versions" | head -1)"; else picked="$(echo "$versions" | tail -1)"; fi
phpunit_version="${SYMFONY_PHPUNIT_VERSION:-${picked:-9.6}}"

mkdir -p "$work"
if [ ! -x "$bridge_dir/vendor/bin/simple-phpunit" ]; then
    mkdir -p "$bridge_dir"
    composer --working-dir="$bridge_dir" require --no-interaction --no-progress "symfony/phpunit-bridge:^7.4"
fi

cd "$dir"
composer config minimum-stability dev
composer config prefer-stable true
composer config audit.block-insecure false 2>/dev/null || true
i=0
for pattern in 'src/Symfony/Component/*' 'src/Symfony/Bridge/*' 'src/Symfony/Bundle/*' 'src/Symfony/Component/Security/*' 'src/Symfony/Component/*/Bridge/*'; do
    i=$((i + 1))
    composer config "repositories.local$i" "{\"type\": \"path\", \"url\": \"$root/$pattern\", \"options\": {\"symlink\": true}}"
done
# Functional tests of several components start helper processes through symfony/process,
# which the root package provides in a full checkout.
if [ "$component" != Component/Process ] && ! jq -e '."require-dev"["symfony/process"] // .require["symfony/process"]' composer.json >/dev/null; then
    composer require --dev --no-update "symfony/process:$branch.x-dev"
fi
COMPOSER_ROOT_VERSION="$branch.x-dev" composer update --no-interaction --no-progress --prefer-dist

export SYMFONY_PHPUNIT_VERSION="$phpunit_version"
export SYMFONY_PHPUNIT_DIR="$bridge_dir/.phpunit"
export SYMFONY_DEPRECATIONS_HELPER=disabled

junit="$work/junit-${component//\//-}.xml"
status=0
"$bridge_dir/vendor/bin/simple-phpunit" --colors=never --exclude-group tty --exclude-group benchmark --exclude-group intl-data --exclude-group integration --exclude-group transient --log-junit "$junit" "$@" || status=$?
if [ "$status" -eq 0 ]; then
    exit 0
fi
if [ ! -s "$junit" ]; then
    echo "PHPUnit exited with $status and wrote no report." >&2
    exit "$status"
fi
python3 "$root/.github/synergy-check-known-failures.py" "$junit" "$known"
