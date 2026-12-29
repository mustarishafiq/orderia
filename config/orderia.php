<?php

return [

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
    ],

    // Caj asal dalam sen. Setiap kedai boleh ubah dalam Tetapan.
    'couriers' => [
        'jt' => ['name' => 'J&T Express', 'mark' => 'JT', 'color' => '#d22f35', 'fee' => 800],
        'poslaju' => ['name' => 'Pos Laju', 'mark' => 'PL', 'color' => '#2560c8', 'fee' => 900],
        'ninja' => ['name' => 'Ninja Van', 'mark' => 'NV', 'color' => '#8f2150', 'fee' => 700],
        'spx' => ['name' => 'SPX Express', 'mark' => 'SX', 'color' => '#d9531e', 'fee' => 700],
        'dhl' => ['name' => 'DHL eCommerce', 'mark' => 'DH', 'color' => '#a86a00', 'fee' => 900],
        'self' => ['name' => 'Self pickup', 'mark' => 'SP', 'color' => '#4d6366', 'fee' => 0],
    ],

    // Lepas parcel sampai, berapa hari sebelum duit COD dikira lambat.
    'cod_days' => 7,

    'states' => ['Johor', 'Kedah', 'Kelantan', 'Kuala Lumpur', 'Labuan', 'Melaka', 'Negeri Sembilan', 'Pahang', 'Perak', 'Perlis', 'Pulau Pinang', 'Putrajaya', 'Sabah', 'Sarawak', 'Selangor', 'Terengganu'],
];
