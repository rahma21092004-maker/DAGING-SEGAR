<?php
/* Menampilkan toko (shop.html) sebagai seluruh tampilan depan situs. wp-admin tetap normal. */
if (!defined('ABSPATH')) { exit; }
$file = __DIR__ . '/shop.html';
if (!is_readable($file)) { status_header(500); echo 'shop.html tidak ditemukan'; exit; }
$html = file_get_contents($file);
$api = get_template_directory_uri() . '/api.php';
$html = str_replace("fetch('api.php'", "fetch(" . wp_json_encode($api) . "", $html);
status_header(200);
nocache_headers();
header('Content-Type: text/html; charset=utf-8');
echo $html;
exit;
