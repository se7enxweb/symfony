<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Bundle\FrameworkBundle\Tests\Console;

use Composer\Autoload\ClassLoader;
use Composer\InstalledVersions;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Boots the console Application in an install where only se7enxweb/synergy is
 * installed: it replaces symfony/symfony and every symfony/* component, so
 * Composer reports those as installed without a version of their own.
 */
class SynergyInstallTest extends TestCase
{
    private string $vendorDir;
    private ClassLoader $loader;

    protected function setUp(): void
    {
        if (!class_exists(InstalledVersions::class) || !method_exists(ClassLoader::class, 'getRegisteredLoaders')) {
            $this->markTestSkipped('Requires Composer 2.');
        }

        $this->vendorDir = sys_get_temp_dir().'/synergy-install-test-'.bin2hex(random_bytes(4));
        mkdir($this->vendorDir.'/composer', 0777, true);
        $replaced = ['replaced' => ['9.9.99-test'], 'dev_requirement' => false];
        $installed = [
            'root' => ['name' => 'acme/app', 'pretty_version' => 'dev-main', 'version' => 'dev-main', 'reference' => null, 'type' => 'project', 'install_path' => $this->vendorDir.'/..', 'aliases' => [], 'dev' => false],
            'versions' => [
                'acme/app' => ['pretty_version' => 'dev-main', 'version' => 'dev-main', 'reference' => null, 'type' => 'project', 'install_path' => $this->vendorDir.'/..', 'aliases' => [], 'dev_requirement' => false],
                'se7enxweb/synergy' => ['pretty_version' => 'v9.9.99-test', 'version' => '9.9.99.0', 'reference' => 'synergy', 'type' => 'library', 'install_path' => $this->vendorDir.'/se7enxweb/synergy', 'aliases' => [], 'dev_requirement' => false],
                'se7enxweb/symfony' => $replaced,
                'symfony/symfony' => $replaced,
                'symfony/http-kernel' => $replaced,
                'symfony/framework-bundle' => $replaced,
                'symfony/console' => $replaced,
            ],
        ];
        file_put_contents($this->vendorDir.'/composer/installed.php', '<?php return '.var_export($installed, true).';');

        // A prepended loader is read first by InstalledVersions.
        $this->loader = new ClassLoader($this->vendorDir);
        $this->loader->register(true);
    }

    protected function tearDown(): void
    {
        if (!isset($this->loader)) {
            return;
        }
        $this->loader->unregister();
        @unlink($this->vendorDir.'/composer/installed.php');
        @rmdir($this->vendorDir.'/composer');
        @rmdir($this->vendorDir);
    }

    public function testReplacedPackagesHaveNoVersionOfTheirOwn()
    {
        $this->assertTrue(InstalledVersions::isInstalled('symfony/http-kernel'));
        $this->assertNull(InstalledVersions::getPrettyVersion('symfony/http-kernel'));
        $this->assertNull(InstalledVersions::getPrettyVersion('symfony/symfony'));
    }

    public function testApplicationReportsTheSynergyVersion()
    {
        $kernel = $this->createStub(KernelInterface::class);
        $kernel->method('getEnvironment')->willReturn('test');

        $application = new Application($kernel);

        $this->assertSame('v9.9.99-test', $application->getVersion());
    }
}
