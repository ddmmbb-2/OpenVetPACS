<?php
// Copy to config.local.php. Existing PHP/Apache are not installed or modified.
return [
    'data_dir' => __DIR__ . '/OpenVet-PACS-data', // never expose through Apache
    'dcmtk_bin' => __DIR__ . '/dcmtk/bin', // directory with .exe files
    'dicom_ae' => 'OPENVET',
    'dicom_port' => 11112,
    'secure_cookie' => true, // false ONLY on isolated localhost HTTP for development
    'min_free_bytes' => 1073741824,
    'get_timeout' => 900,
];
