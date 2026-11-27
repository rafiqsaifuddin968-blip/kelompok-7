<?php
class LapanganVinyl extends Lapangan {
    public function __construct(int $id, string $nama, float $harga, private float $diskon = 0) { parent::__construct($id, $nama, $harga); }
    public function getJenis(): string { return 'Vinyl'; }
    public function hitungBiaya(int $durasi): float { return $this->getHarga() * $durasi * (1 - $this->diskon / 100); }
}
