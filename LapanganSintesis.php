<?php
class LapanganSintesis extends Lapangan {
    public function __construct(int $id, string $nama, float $harga, private float $biayaPerawatan = 0) { parent::__construct($id, $nama, $harga); }
    public function getJenis(): string { return 'Sintesis'; }
    public function hitungBiaya(int $durasi): float { return $this->getHarga() * $durasi + $this->biayaPerawatan; }
}
