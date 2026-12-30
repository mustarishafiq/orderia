<?php

return [

    // Contoh tanpa akaun MyInvois. Diabaikan di server sebenar.
    'demo' => (bool) env('MYINVOIS_DEMO', false),

    'hosts' => [
        'sandbox' => ['api' => 'https://preprod-api.myinvois.hasil.gov.my', 'portal' => 'https://preprod.myinvois.hasil.gov.my'],
        'production' => ['api' => 'https://api.myinvois.hasil.gov.my', 'portal' => 'https://myinvois.hasil.gov.my'],
    ],

    // Satu transaksi melebihi jumlah ni (sen) tak boleh digabungkan.
    'single_over' => 1000000,

    // Hari terakhir bulan berikutnya untuk hantar invois gabungan.
    'due_day' => 7,

    // Baris dalam satu dokumen gabungan, supaya saiznya jauh di bawah 300 KB.
    'lines' => 200,

    // Kod MSIC yang biasa untuk penjual. Kod lain boleh ditaip sendiri.
    'msic' => [
        '47912' => 'Retail sale of any kind of product over the Internet',
        '47911' => 'Retail sale of any kind of product by mail order',
        '47913' => 'Direct sale via television, radio and telephone',
        '47991' => 'Retail sale of any kind of product by direct sales or door-to-door sales persons',
        '47999' => 'Other retail sale not in stores, stalls or markets n.e.c.',
    ],
];
