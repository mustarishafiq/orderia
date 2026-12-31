<?php

return [

    // Sandaran harian. days: simpan semua, weeks: selepas itu satu seminggu.
    'backup' => ['path' => env('BACKUP_PATH'), 'password' => env('BACKUP_PASSWORD'), 'days' => (int) env('BACKUP_DAYS', 7), 'weeks' => (int) env('BACKUP_WEEKS', 4)],

    // Tempat order datang. 'manual' bermaksud boleh dipilih masa buat order sendiri.
    'channels' => [
        'whatsapp' => ['name' => 'WhatsApp', 'mark' => 'W', 'color' => '#17824a', 'manual' => true],
        'facebook' => ['name' => 'Facebook', 'mark' => 'F', 'color' => '#2b62c9', 'manual' => true],
        'instagram' => ['name' => 'Instagram', 'mark' => 'I', 'color' => '#b02f7c', 'manual' => true],
        'website' => ['name' => 'Website', 'mark' => 'WB', 'color' => '#0a86a0', 'manual' => true],
        'walkin' => ['name' => 'Walk-in', 'mark' => 'K', 'color' => '#f5b01f', 'manual' => true],
        'shopee' => ['name' => 'Shopee', 'mark' => 'S', 'color' => '#d9441f', 'manual' => false],
        'tiktok' => ['name' => 'TikTok Shop', 'mark' => 'T', 'color' => '#0a6f86', 'manual' => false],
        'lazada' => ['name' => 'Lazada', 'mark' => 'L', 'color' => '#3b3fc4', 'manual' => false],
        'shopify' => ['name' => 'Shopify', 'mark' => 'SF', 'color' => '#4f7d1f', 'manual' => false],
    ],

    // Caj asal dalam sen. Setiap kedai boleh ubah dalam Tetapan.
    'couriers' => [
        'jt' => ['name' => 'J&T Express', 'mark' => 'JT', 'color' => '#d22f35', 'fee' => 800],
        'poslaju' => ['name' => 'Pos Laju', 'mark' => 'PL', 'color' => '#2560c8', 'fee' => 900],
        'ninja' => ['name' => 'Ninja Van', 'mark' => 'NV', 'color' => '#8f2150', 'fee' => 700],
        'spx' => ['name' => 'SPX Express', 'mark' => 'SX', 'color' => '#d9531e', 'fee' => 700],
        'dhl' => ['name' => 'DHL eCommerce', 'mark' => 'DH', 'color' => '#a86a00', 'fee' => 900],
        'self' => ['name' => 'Self pickup', 'mark' => 'SP', 'color' => '#4d6366', 'fee' => 0],
        // Pelanggan bawa balik sendiri dari kaunter. Tak boleh dipilih untuk order manual.
        'counter' => ['name' => 'Counter', 'mark' => 'K', 'color' => '#8a5a00', 'fee' => 0, 'hidden' => true],
        // Courier yang marketplace pilih sendiri. Tak boleh dipilih untuk order manual.
        'market' => ['name' => 'Marketplace courier', 'mark' => 'MP', 'color' => '#4a5fa8', 'fee' => 0, 'hidden' => true],
    ],

    // Webhook boleh dihantar ke alamat http dan alamat dalam rangkaian sendiri. Hanya untuk server yang dikongsi dengan orang yang dipercayai.
    'hooks_local' => (bool) env('ORDERIA_HOOKS_LOCAL', false),
    // Bahasa asal sistem. config('app.locale') berubah setiap kali bahasa permintaan ditukar.
    'locale' => env('APP_LOCALE', 'ms'),

    // Lepas parcel sampai, berapa hari sebelum duit COD dikira lambat.
    'cod_days' => 7,

    // Perkataan dalam nama courier di EasyParcel, huruf kecil tanpa simbol.
    'courier_words' => ['jt' => ['jt', 'jnt'], 'poslaju' => ['poslaju', 'posmalaysia'], 'ninja' => ['ninja'], 'spx' => ['spx', 'shopee'], 'dhl' => ['dhl']],

    // Kod ISO 3166-2.
    'state_codes' => ['Johor' => 'MY-01', 'Kedah' => 'MY-02', 'Kelantan' => 'MY-03', 'Melaka' => 'MY-04', 'Negeri Sembilan' => 'MY-05', 'Pahang' => 'MY-06', 'Pulau Pinang' => 'MY-07', 'Perak' => 'MY-08', 'Perlis' => 'MY-09', 'Selangor' => 'MY-10', 'Terengganu' => 'MY-11', 'Sabah' => 'MY-12', 'Sarawak' => 'MY-13', 'Kuala Lumpur' => 'MY-14', 'Labuan' => 'MY-15', 'Putrajaya' => 'MY-16'],

    'states' => ['Johor', 'Kedah', 'Kelantan', 'Kuala Lumpur', 'Labuan', 'Melaka', 'Negeri Sembilan', 'Pahang', 'Perak', 'Perlis', 'Pulau Pinang', 'Putrajaya', 'Sabah', 'Sarawak', 'Selangor', 'Terengganu'],
];
