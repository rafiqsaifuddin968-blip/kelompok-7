<?php
class Jadwal {
    public function __construct(public string $tanggal, public string $jamMulai, public string $jamSelesai) {}
    public function cekTersedia(PDO $db, int $lapId): bool {
        $q = $db->prepare("SELECT COUNT(*) FROM jadwal WHERE lapangan_id=? AND tanggal=? AND tersedia=0 AND jam_mulai<? AND jam_selesai>?");
        $q->execute([$lapId, $this->tanggal, $this->jamSelesai, $this->jamMulai]);
        return $q->fetchColumn() == 0;
    }
}
