Contributing to 7x Synergy
==========================

7x Synergy is the PHP Framework maintained by 7x to continue the tradition of excellence. It is an open source
fork of Symfony, and contributions are welcome.

* Open pull requests against the lowest maintained branch the change applies to (`3.4`, `5.4`, ...).
* Keep the `Symfony\` namespaces and the public API unchanged: Synergy is a drop-in replacement, so a change must
  not break an application written for the matching Symfony version.
* Add or port a test for every fix. Security fixes backported from upstream Symfony carry upstream's tests where
  they apply.
* Write commit messages as `Added: ...`, `Updated: ...`, `Fixed: ...`, `Removed: ...` or `Renamed: ...`
  followed by one sentence.
* Do not report security issues in a pull request or issue; see [SECURITY.md](.github/SECURITY.md).

The upstream Symfony contributing documentation still describes the coding standards and conventions this code
follows: https://symfony.com/doc/current/contributing/index.html
