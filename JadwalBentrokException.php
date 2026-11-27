<?php class JadwalBentrokException extends AppException { public function __construct() { parent::__construct("Jadwal bentrok: lapangan sudah dipesan pada jam tersebut."); } }
 