<?php

namespace App\Support;

use ZipArchive;

/** Fail zip plugin WooCommerce, dengan alamat server ni siap di dalamnya supaya kedai hanya tampal kunci. */
class WooPlugin
{
    public const NAME = 'orderia-for-woocommerce';

    public static function folder(): string
    {
        return base_path('integrations/woocommerce/'.self::NAME);
    }

    /** @return string laluan fail sementara. Pemanggil yang memadamnya. */
    public static function zip(string $address): string
    {
        $path = tempnam(sys_get_temp_dir(), 'woo');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true || throw new \RuntimeException('Fail plugin tak dapat dibuat.');
        $dir = self::folder();
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $f) {
            $zip->addFile($f->getPathname(), self::NAME.'/'.str_replace('\\', '/', substr($f->getPathname(), strlen($dir) + 1)));
        }
        $zip->addFromString(self::NAME.'/address.php', "<?php\n\ndefined( 'ABSPATH' ) || exit;\n\nreturn ".var_export($address, true).";\n");
        $zip->close();

        return $path;
    }

    public static function version(): string
    {
        return preg_match('/^ \* Version:\s*(\S+)/m', (string) file_get_contents(self::folder().'/'.self::NAME.'.php'), $m) ? $m[1] : '';
    }
}
