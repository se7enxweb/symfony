#!/usr/bin/env python3
"""Check that the root composer.json replaces every package the tree ships.

Synergy is installed as one package (se7enxweb/synergy) and its root autoload
covers src/Symfony/Component, src/Symfony/Bundle and several bridges. A package
under src/Symfony that the root autoloads but does not "replace" is installed
a second time from Packagist when anything requires it by its own name, and the
autoloader then reports "Ambiguous class resolution" for every class in it.

The check fails when:

  * a package under src/Symfony/{Component,Bridge,Bundle,Contracts} is
    autoloaded by the root package and is missing from "replace", unless it is
    one of the exemptions below;
  * "replace" names a package the tree does not ship (the root names and
    upstream names of renamed packages are listed in ALIASES);
  * a replaced package needs a third-party package that the root "require"
    does not list, so replacing it would leave that dependency uninstalled
    (the gaps inherited from upstream symfony/symfony are listed in
    KNOWN_DEPENDENCY_GAPS and only reported).

An entry of "replace" that is not "self.version", and a name listed twice in
"replace", are reported as notes.

Exemptions, the same as upstream symfony/symfony makes:

  * packages the root does not autoload (the contracts, which the root
    requires as symfony/contracts, and the PHPUnit bridge) cannot clash;
  * composer plugins (symfony/runtime) must be installed by Composer itself;
  * the provider bridges below a component (Component/*/Bridge/*, such as the
    mailer, notifier and messenger transports) are separate packages with
    dependencies of their own, and are installed on their own.

Usage: .github/synergy-check-replace.py [path-to-checkout]
"""

import fnmatch
import json
import os
import sys

ROOT_NAMES = ('se7enxweb/synergy', 'se7enxweb/symfony', 'symfony/symfony')

# Names in "replace" that are not the "name" of a shipped composer.json, with
# the directory that ships them. A renamed package keeps its upstream name.
ALIASES = {
    'se7enxweb/symfony': '.',
    'symfony/symfony': '.',
    'symfony/var-dumper': 'src/Symfony/Component/VarDumper',
    # Component forks published under the se7enxweb vendor; Synergy ships the
    # same component, with every fix the fork carries.
    'se7enxweb/symfony-cache': 'src/Symfony/Component/Cache',
    'se7enxweb/symfony-error-handler': 'src/Symfony/Component/ErrorHandler',
    'se7enxweb/symfony-mime': 'src/Symfony/Component/Mime',
}

# Requirements of replaced packages that upstream symfony/symfony does not put
# in its own "require" either (they are in its "require-dev"). An application
# that uses one of these packages requires the dependency itself. Reported, not
# failed; any other gap fails, so a package added to "replace" brings its
# dependencies into the root "require" with it.
KNOWN_DEPENDENCY_GAPS = {
    ('symfony/mailer', 'egulias/email-validator'),
    ('symfony/monolog-bridge', 'monolog/monolog'),
    ('symfony/dom-crawler', 'masterminds/html5'),
    ('symfony/json-streamer', 'nikic/php-parser'),
    ('symfony/json-schema', 'symfony/polyfill-php84'),
    ('symfony/tui', 'revolt/event-loop'),
    ('symfony/proxy-manager-bridge', 'ocramius/proxy-manager'),
    ('symfony/proxy-manager-bridge', 'composer/package-versions-deprecated'),
    ('symfony/twig-bridge', 'twig/twig'),
    ('symfony/twig-bundle', 'twig/twig'),
    ('symfony/web-profiler-bundle', 'twig/twig'),
}

# Requirements that are platform or Composer facts, not packages to install.
PLATFORM = ('php', 'php-64bit', 'composer-plugin-api', 'composer-runtime-api')

SHIPPED_DIRS = ('Component', 'Bridge', 'Bundle', 'Contracts')


def load(path):
    with open(path, encoding='utf-8') as handle:
        return json.load(handle)


def duplicate_keys(path):
    found = []

    def hook(pairs):
        seen = set()
        for key, _ in pairs:
            if key in seen:
                found.append(key)
            seen.add(key)
        return dict(pairs)

    with open(path, encoding='utf-8') as handle:
        json.load(handle, object_pairs_hook=hook)
    return found


def autoload_dirs(root_json):
    dirs = []
    autoload = root_json.get('autoload', {})
    for kind in ('psr-4', 'psr-0'):
        for paths in autoload.get(kind, {}).values():
            for path in paths if isinstance(paths, list) else [paths]:
                dirs.append(os.path.normpath(path))
    for path in autoload.get('classmap', []):
        dirs.append(os.path.normpath(path))
    return dirs


def is_autoloaded(pkg_dir, dirs):
    for path in dirs:
        if pkg_dir == path or pkg_dir.startswith(path + os.sep):
            return True
        # A psr-0 root such as src/ covers every directory below it.
        if path in ('src', '.'):
            return True
    return False


def shipped_packages(base):
    found = {}
    for top in SHIPPED_DIRS:
        start = os.path.join(base, 'src', 'Symfony', top)
        for current, subdirs, files in os.walk(start):
            subdirs[:] = sorted(d for d in subdirs if d not in ('Tests', 'vendor', 'Fixtures', 'node_modules'))
            if 'composer.json' not in files:
                continue
            rel = os.path.relpath(current, base)
            data = load(os.path.join(current, 'composer.json'))
            if data.get('name'):
                found[data['name']] = (rel, data)
    return found


def main():
    base = os.path.abspath(sys.argv[1] if len(sys.argv) > 1 else '.')
    root = load(os.path.join(base, 'composer.json'))
    replace = root.get('replace', {})
    require = root.get('require', {})
    provided = set(require) | set(root.get('provide', {})) | set(replace)
    dirs = autoload_dirs(root)
    shipped = shipped_packages(base)

    errors = []
    notes = []
    exempt = {}

    for name in duplicate_keys(os.path.join(base, "composer.json")):
        notes.append('%s appears twice in one object of composer.json; Composer keeps the last one' % name)

    for name, (rel, data) in sorted(shipped.items()):
        if name in replace:
            continue
        if not is_autoloaded(rel, dirs):
            exempt.setdefault('not autoloaded by the root package', []).append(name)
        elif data.get('type') == 'composer-plugin':
            exempt.setdefault('composer plugin, installed by Composer itself', []).append(name)
        elif fnmatch.fnmatch(rel, 'src/Symfony/Component/*/Bridge/*'):
            exempt.setdefault('provider bridge with dependencies of its own', []).append(name)
        else:
            errors.append('%s (%s) is shipped and autoloaded but not in "replace"' % (name, rel))

    for name, version in sorted(replace.items()):
        if name in ALIASES:
            if not os.path.exists(os.path.join(base, ALIASES[name])):
                errors.append('%s is replaced but %s is not shipped' % (name, ALIASES[name]))
            continue
        if name not in shipped:
            errors.append('%s is replaced but no composer.json under src/Symfony ships it' % name)
            continue
        if version != 'self.version':
            notes.append('%s is replaced at "%s", not "self.version"' % (name, version))
        rel, data = shipped[name]
        for dep in sorted(data.get('require', {})):
            if dep in PLATFORM or dep.startswith('ext-') or dep.startswith('lib-'):
                continue
            if dep in provided or dep in shipped:
                continue
            if dep.startswith('symfony/') and dep.endswith('-contracts') and 'symfony/contracts' in provided:
                continue
            message = '%s is replaced but requires %s, which the root "require" does not list' % (name, dep)
            if (name, dep) in KNOWN_DEPENDENCY_GAPS:
                notes.append(message + ' (as upstream)')
            else:
                errors.append(message)

    replaced_shipped = sum(1 for name in replace if name in shipped)
    print('Shipped packages: %d, replaced: %d, aliases: %d' % (
        len(shipped), replaced_shipped, sum(1 for name in replace if name in ALIASES)))
    for reason, names in sorted(exempt.items()):
        print('Not replaced, %s: %d' % (reason, len(names)))
        if len(names) <= 12:
            for name in names:
                print('  %s' % name)
    for note in notes:
        print('Note: %s' % note)
    if errors:
        print('FAIL')
        for error in errors:
            print('  %s' % error)
        return 1
    print('PASS: every shipped package the root autoloads is replaced at self.version')
    return 0


if __name__ == '__main__':
    sys.exit(main())
