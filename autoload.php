<?php
declare(strict_types=1);
spl_autoload_register(function (string $className): void {
    $prefix = 'App\\'; //namespace utama proyeknya
    $baseDir = __DIR__ . '/src/'; //lokasi folder class
    $len = strlen($prefix);
    //lewatin klo class bukan dari namespaace App\
    if (strncmp($prefix, $className, $len) !== 0) {
        return;
    }
    //ubah namespace jadi path file, trus load klo filenya ada
    $relativeClass = substr($className, $len);
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
?>