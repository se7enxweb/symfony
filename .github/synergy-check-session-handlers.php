<?php

/*
 * Loads every session handler of HttpFoundation with any notice, warning or
 * deprecation turned into a failure, and checks that each one creates session
 * IDs itself. PHP 8.6 deprecates handlers without create_sid() and
 * validateId(); this script runs on the oldest supported PHP as well, so the
 * methods stay compatible with PHP 7.2.
 * Usage: php .github/synergy-check-session-handlers.php
 */

error_reporting(-1);
$errors = [];
set_error_handler(function ($type, $message, $file, $line) use (&$errors) {
    $errors[] = sprintf('%s in %s:%d', $message, $file, $line);

    return true;
});

$root = dirname(__DIR__);
spl_autoload_register(function ($class) use ($root) {
    if (0 === strpos($class, 'Symfony\\')) {
        $file = $root.'/src/'.str_replace('\\', '/', $class).'.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

$ns = 'Symfony\\Component\\HttpFoundation\\Session\\Storage\\';
$handlers = [
    'NullSessionHandler' => function () use ($ns) { $c = $ns.'Handler\\NullSessionHandler'; return new $c(); },
    'StrictSessionHandler' => function () use ($ns) { $c = $ns.'Handler\\StrictSessionHandler'; return new $c(new \SessionHandler()); },
    'MigratingSessionHandler' => function () use ($ns) { $c = $ns.'Handler\\MigratingSessionHandler'; $n = $ns.'Handler\\NullSessionHandler'; return new $c(new $n(), new $n()); },
    'SessionHandlerProxy' => function () use ($ns) { $c = $ns.'Proxy\\SessionHandlerProxy'; $n = $ns.'Handler\\NullSessionHandler'; return new $c(new $n()); },
];
if (interface_exists('Symfony\\Component\\Cache\\Marshaller\\MarshallerInterface')) {
    $handlers['MarshallingSessionHandler'] = function () use ($ns) { $c = $ns.'Handler\\MarshallingSessionHandler'; $n = $ns.'Handler\\NullSessionHandler'; $m = 'Symfony\\Component\\Cache\\Marshaller\\DefaultMarshaller'; return new $c(new $n(), new $m()); };
}

$failed = false;
foreach ($handlers as $name => $factory) {
    $errors = [];
    $handler = $factory();
    $id = method_exists($handler, 'create_sid') ? $handler->create_sid() : null;
    $ok = !$errors && method_exists($handler, 'validateId') && is_string($id) && preg_match('/^[a-zA-Z0-9,-]{22,}$/', $id);
    printf("%s: %s\n", $ok ? 'PASS' : 'FAIL', $name);
    foreach ($errors as $error) {
        echo "  $error\n";
    }
    $failed = $failed || !$ok;
}

// The test fixture has to load too, and be usable as the base of a handler
// that also implements \SessionUpdateTimestampHandlerInterface.
$errors = [];
require $root.'/src/Symfony/Component/HttpFoundation/Tests/Fixtures/BareSessionHandler.php';
eval('abstract class SynergyCheckTimestampHandler extends Symfony\\Component\\HttpFoundation\\Tests\\Fixtures\\BareSessionHandler implements \\SessionUpdateTimestampHandlerInterface {}');
printf("%s: BareSessionHandler test fixture\n", $errors ? 'FAIL' : 'PASS');
foreach ($errors as $error) {
    echo "  $error\n";
}
$failed = $failed || $errors;

// On PHP 8.6 and newer, show that the check is live: a handler without
// create_sid() must be reported.
if (\PHP_VERSION_ID >= 80600) {
    $errors = [];
    eval('class SynergyCheckBareHandler implements \\SessionHandlerInterface { public function open(string $p, string $n): bool { return true; } public function close(): bool { return true; } public function read(string $id): string|false { return ""; } public function write(string $id, string $d): bool { return true; } public function destroy(string $id): bool { return true; } public function gc(int $l): int|false { return 0; } }');
    session_set_save_handler(new SynergyCheckBareHandler());
    printf("%s: PHP %s reports a handler without create_sid() (%d message(s))\n", $errors ? 'PASS' : 'NOTE', \PHP_VERSION, count($errors));
}

echo $failed ? "FAIL: session handlers\n" : "PASS: every session handler declares create_sid() and loads without a notice on PHP ".\PHP_VERSION."\n";
exit($failed ? 1 : 0);
