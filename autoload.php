<?php
require_once __DIR__ . '/../config/Database.php';
spl_autoload_register(function ($c) {
    foreach (['Interfaces','Exceptions','Models','Repositories','Services'] as $d) {
        $f = __DIR__ . "/$d/$c.php"; if (is_file($f)) { require $f; return; }
    }
});
