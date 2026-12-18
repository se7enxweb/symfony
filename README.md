7x Synergy
==========

**7x Synergy is the PHP Framework maintained by 7x to continue the tradition of excellence.**

7x Synergy is the maintained continuation of the Symfony PHP framework by [7x](https://se7enx.com). It carries the
Symfony 3.4 line forward with security fixes and support for current PHP versions, and it is the framework
under Exponential and the Exponential Platform distributions.

Drop-in: same code, same namespaces
-----------------------------------

7x Synergy is a drop-in replacement for Symfony 3.4. The PHP namespace is still `Symfony\`, the components,
bundles, configuration and service names are the same, so no application code changes when you switch.

The Composer package `se7enxweb/synergy` replaces every `symfony/*` component of this line at its own version, so
anything that requires `symfony/http-kernel`, `symfony/console` and the rest is satisfied by Synergy.

Installation
------------

```bash
composer require se7enxweb/synergy:"~3.4.61"
```

Requirements: PHP 5.5.9 or newer; the 3.4 line is tested on PHP 8.0 to 8.4.

Coming from `se7enxweb/symfony`
-------------------------------

This repository was published as `se7enxweb/symfony` before it was named 7x Synergy. Nothing breaks:

* `se7enxweb/synergy` declares that it replaces `se7enxweb/symfony` at the same version, so a project that still
  requires `se7enxweb/symfony` keeps installing and updating, and a project that requires both resolves to Synergy.
* Every version released as `se7enxweb/symfony` stays on Packagist under that name. Releases from 3.4.61 on are
  published as `se7enxweb/synergy`.
* `https://github.com/se7enxweb/symfony` redirects to this repository.

To switch, replace `se7enxweb/symfony` with `se7enxweb/synergy` in your `composer.json` and run
`composer update se7enxweb/synergy se7enxweb/symfony`.

Maintained branches
-------------------

| Branch | Line | Status |
| ------ | ---- | ------ |
| `3.4`  | Synergy 3.4 (Symfony 3.4 API) | maintained by 7x, security fixes backported |
| `5.4`  | Synergy 5.4 (Symfony 5.4 API) | maintained by 7x |
| `6.4`, `7.4`, `8.0`, `8.1`, `8.2`, `8.3` | Symfony lines kept in step with upstream | synced from upstream Symfony |

Security
--------

Please report security issues privately to security@se7enx.com, not in the public issue tracker. See
[SECURITY.md](.github/SECURITY.md).

Contributing
------------

Pull requests are welcome on this repository. See [CONTRIBUTING.md](CONTRIBUTING.md).

Credits and license
-------------------

7x Synergy is based on [Symfony](https://symfony.com), created by Fabien Potencier and developed by the
[Symfony contributors](https://symfony.com/contributors), with development sponsored by SensioLabs. All of their
work keeps its credit and its license. Symfony is a trademark of Symfony SAS; 7x Synergy is an independent fork and
is not endorsed by Symfony SAS.

7x Synergy is released under the MIT license, the same as Symfony. See [LICENSE](LICENSE).
