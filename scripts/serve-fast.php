<?php

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$port = filter_var($argv[1] ?? 8000, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
if ($port === false) {
    fwrite(STDERR, "Pass a port number between 1 and 65535.\n");
    exit(1);
}

$root = dirname(__DIR__);
$php = [PHP_BINARY];
if (! extension_loaded('Zend OPcache')) {
    $library = PHP_OS_FAMILY === 'Windows' ? 'php_opcache.dll' : 'opcache.so';
    $directories = [ini_get('extension_dir'), dirname(PHP_BINARY).DIRECTORY_SEPARATOR.'ext'];
    foreach ($directories as $directory) {
        $extension = realpath($directory.DIRECTORY_SEPARATOR.$library);
        if ($extension !== false && is_file($extension)) {
            $php = [...$php, '-d', 'zend_extension='.$extension];
            break;
        }
    }
    if (count($php) === 1) {
        fwrite(STDERR, "Install the Zend OPcache PHP extension for faster local requests.\n");
    }
}

$address = '127.0.0.1:'.$port;
if (getenv('APP_URL') === false) {
    putenv('APP_URL=http://'.$address);
}

$server = proc_open([
    ...$php,
    '-d', 'opcache.enable_cli=1',
    '-d', 'opcache.validate_timestamps=1',
    '-d', 'opcache.revalidate_freq=0',
    '-S', $address,
    $root.'/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
], [STDIN, STDOUT, STDERR], $pipes, $root.'/public', options: ['bypass_shell' => true]);

exit(is_resource($server) ? proc_close($server) : 1);
