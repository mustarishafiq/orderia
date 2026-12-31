<?php

namespace Tests\Feature;

use Tests\TestCase;

class LanguageTest extends TestCase
{
    public function test_setiap_ayat_ada_terjemahan(): void
    {
        $ms = json_decode(file_get_contents(lang_path('ms.json')), true);
        $miss = $used = [];
        foreach ([app_path(), resource_path('views')] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
                preg_match_all('/(?:__|trans_choice)\(\s*(\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*")/', file_get_contents($f), $m);
                foreach ($m[1] as $k) {
                    $k = stripslashes(substr($k, 1, -1));
                    $used[$k] = 1;
                    isset($ms[$k]) || $miss[$k] = basename($f);
                }
            }
        }
        $this->assertSame([], $miss);
        foreach (config('orderia.couriers') as $c) {
            $used[$c['name']] = 1;
        }
        $this->assertSame([], array_keys(array_diff_key($ms, $used)), 'Terjemahan yang tak dipakai.');
        foreach ($ms as $k => $v) {
            preg_match_all('/:[a-z]+/', $k, $a);
            preg_match_all('/:[a-z]+/', $v, $b);
            $this->assertEqualsCanonicalizing(array_unique($a[0]), array_unique($b[0]), $k);
            // Laravel sentiasa ambil bentuk pertama untuk bahasa Melayu, jadi bentuk pertama mesti betul untuk semua bilangan.
            if (str_contains($k, '|') && ! str_starts_with($v, '{')) {
                $this->assertCount(1, array_unique(explode('|', $v)), $k);
            }
        }
    }

    public function test_asal_melayu_boleh_tukar_inggeris(): void
    {
        $this->get('/login')->assertSee('Log masuk');
        $this->post('/language/en')->assertCookie('bahasa', 'en');
        $this->withCookie('bahasa', 'en')->get('/login')->assertSee('Log in');
        $s = $this->shop();
        $this->order($s);
        $this->withCookie('bahasa', 'ms')->actingAs($s->admin)->get('/')->assertSee('Perlu dibuat');
        $this->post('/language/en');
        $this->get('/')->assertSee('To do');
    }
}
