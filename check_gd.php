<?php
$i = gd_info();
echo 'GD: ' . (extension_loaded('gd') ? 'yes' : 'no') . PHP_EOL;
echo 'WebP: ' . ($i['WebP Support'] ? 'yes' : 'no') . PHP_EOL;
echo 'AVIF: ' . (isset($i['AVIF Support']) && $i['AVIF Support'] ? 'yes' : 'no') . PHP_EOL;
echo 'imageavif: ' . (function_exists('imageavif') ? 'yes' : 'no') . PHP_EOL;
echo 'imagewebp: ' . (function_exists('imagewebp') ? 'yes' : 'no') . PHP_EOL;
