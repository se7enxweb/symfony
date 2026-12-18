7x Synergy 3.4
===============

**7x Synergy is the PHP Framework maintained by 7x to continue the tradition of excellence.**

7x Synergy is the framework of the Exponential platform, maintained by [7x](https://se7enx.com). It carries the
Symfony framework forward line by line, with security fixes and support for current PHP versions, so that
applications built on Symfony keep running on supported, patched code.

This is the **3.4** branch: Synergy 3.4, the Symfony 3.4 API.

A drop-in for symfony/symfony
-----------------------------

* **Same namespaces.** The PHP namespace is `Symfony\`. Components, bundles, configuration keys, service ids and
  console commands are the ones of Symfony 3.4. Switching an application to Synergy changes no code.
* **Same packages.** The Composer package `se7enxweb/synergy` replaces `symfony/symfony`, every `symfony/*`
  component of this line and the earlier name `se7enxweb/symfony`, all at its own version. Anything that requires
  `symfony/http-kernel`, `symfony/console` and the rest is satisfied by Synergy.

Installation
------------

```bash
composer require se7enxweb/synergy:"~3.4.61"
```

If your project requires `symfony/symfony`, replace that line with `se7enxweb/synergy`. Projects that still require
`se7enxweb/symfony` keep installing and updating: every version published under that name stays available, and
Synergy replaces it.

Requirements: 5.5.9 or newer; the 3.4 line is tested on PHP 8.0 to 8.4 in CI.

Maintained lines
----------------

| Line | Branch | PHP | Status |
| ---- | ------ | --- | ------ |
| Synergy 8.3 | `8.3` | 8.4 to 8.6 | maintained, follows Symfony 8.3 |
| Synergy 8.2 | `8.2` | 8.4 to 8.6 | maintained, follows Symfony 8.2 |
| Synergy 8.1 | `8.1` | 8.4 to 8.6 | maintained, follows Symfony 8.1 |
| Synergy 8.0 | `8.0` | 8.4 to 8.6 | maintained, follows Symfony 8.0 |
| Synergy 7.4 LTS | `7.4` | 8.2 to 8.6 | maintained, follows Symfony 7.4 |
| Synergy 6.4 LTS | `6.4` | 8.1 to 8.6 | maintained, follows Symfony 6.4 |
| Synergy 5.4 LTS | `5.4` | 7.2.5 to 8.6 | maintained by 7x, security fixes backported |
| Synergy 3.4 LTS | `3.4` | 5.5.9 and newer (CI: 8.0 to 8.4) | maintained by 7x, security fixes backported; under Exponential 6 and the Exponential Platform 2.5 |

The other branches of this repository (2.0 to 2.8, 3.0 to 3.3, 4.x, 5.0 to 5.3, 6.0 to 6.3, 7.0 to 7.3) are
archived: they are kept for history and receive no changes.

Security
--------

7x follows the security advisories published for Symfony and for the libraries Synergy depends on. Every fix that
applies to a maintained line is backported to it with its tests, also on lines whose upstream support has ended,
and released as the next version of that line. A published tag is never changed: a fix always arrives as a new
version.

Report a vulnerability privately to security@se7enx.com, not in the public issue tracker. See
[SECURITY.md](.github/SECURITY.md).

Synergy and Symfony
-------------------

Synergy is a fork of [Symfony](https://symfony.com), created by Fabien Potencier and developed by the
[Symfony contributors](https://symfony.com/contributors), with development sponsored by SensioLabs. The lines that
follow upstream (6.4 and newer) are kept in step with Symfony's own branches; the 3.4 and 5.4 lines are maintained
by 7x beyond upstream's support period. All of the upstream work keeps its credit and its license. Symfony is a
trademark of Symfony SAS; 7x Synergy is an independent project and is not endorsed by Symfony SAS.

7x Synergy is released under the MIT license, the same as Symfony. See [LICENSE](LICENSE).

Documentation and support
-------------------------

* Symfony's documentation applies to Synergy unchanged: https://symfony.com/doc
* Exponential and 7x documentation: https://doc.exponential.earth
* Support, hosting and services from 7x: https://se7enx.com

Contributing
------------

Pull requests are welcome on this repository; see [CONTRIBUTING.md](CONTRIBUTING.md). Open them against the lowest
maintained branch the change applies to.
