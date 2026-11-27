<?php class DataNotFoundException extends AppException { public function __construct(string $m="Data tidak ditemukan.") { parent::__construct($m); } }
 