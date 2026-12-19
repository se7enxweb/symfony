<?php

/*
 * Boots a debug kernel with FrameworkBundle on an installation of Synergy
 * without monolog/monolog. Synergy ships the Monolog bridge but does not
 * require Monolog, so FrameworkBundle must not register the bridge's
 * DebugProcessor (debug.log_processor) when Monolog is missing: DebugProcessor
 * implements Monolog\ResettableInterface, and loading it without Monolog
 * fails with 'Interface "Monolog\ResettableInterface" not found'.
 * Run it with the directory of an application that requires only
 * se7enxweb/synergy (CI installs one from this checkout).
 * Usage: php .github/synergy-check-debug-kernel-without-monolog.php <app-dir>
 */

use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel;

if (!isset($argv[1]) || !is_file($argv[1].'/vendor/autoload.php')) {
    fwrite(\STDERR, "Usage: php .github/synergy-check-debug-kernel-without-monolog.php <app-dir>\n");
    exit(2);
}
require $argv[1].'/vendor/autoload.php';

if (class_exists('Monolog\\Logger') || interface_exists('Monolog\\ResettableInterface')) {
    fwrite(\STDERR, "FAIL: monolog/monolog is installed in the application\n");
    exit(1);
}

final class SynergyCheckLogProcessorPass implements CompilerPassInterface
{
    public static ?bool $registered = null;

    public function process(ContainerBuilder $container): void
    {
        self::$registered = $container->hasDefinition('debug.log_processor');
    }
}

final class SynergyCheckKernel extends Kernel
{
    private string $dir;

    public function __construct(string $dir)
    {
        $this->dir = $dir;
        parent::__construct('dev', true);
    }

    public function registerBundles(): iterable
    {
        return [new FrameworkBundle()];
    }

    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        $loader->load(function (ContainerBuilder $container) {
            $container->loadFromExtension('framework', ['secret' => 'synergy']);
        });
    }

    protected function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new SynergyCheckLogProcessorPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 1000);
    }

    public function getProjectDir(): string
    {
        return $this->dir;
    }

    public function getCacheDir(): string
    {
        return $this->dir.'/cache';
    }

    public function getLogDir(): string
    {
        return $this->dir.'/log';
    }
}

$dir = sys_get_temp_dir().'/synergy-check-debug-kernel-'.getmypid();
$kernel = new SynergyCheckKernel($dir);
$kernel->boot();

$failures = [];
if (null === SynergyCheckLogProcessorPass::$registered) {
    $failures[] = 'the container was not built';
} elseif (SynergyCheckLogProcessorPass::$registered) {
    $failures[] = 'debug.log_processor is registered although Monolog is not installed';
}
if (!$kernel->getContainer()->has('kernel')) {
    $failures[] = 'the booted container has no kernel service';
}
$kernel->shutdown();

(new Symfony\Component\Filesystem\Filesystem())->remove($dir);

if ($failures) {
    echo "FAIL\n  ".implode("\n  ", $failures)."\n";
    exit(1);
}
echo "PASS: a debug kernel with FrameworkBundle boots without Monolog and registers no debug.log_processor\n";
