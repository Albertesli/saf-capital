<?php
declare(strict_types=1);
require __DIR__.'/core.php';
header('Cache-Control: no-store');
try {
    if (!is_file(privateDir().'/hq.sqlite')) jsonResponse(null);
    jsonResponse(json_decode(setting('live','null'),true));
} catch(Throwable $e) {jsonResponse(null,503);}
