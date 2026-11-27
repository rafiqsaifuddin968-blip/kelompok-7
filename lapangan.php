<?php
abstract class Lapangan implements Hitungable {
    private int $id; private string $nama; private float $harga;
    public function __construct(int $id, string $nama, float $harga) {
        $this->id = $id; $this->setNama($nama); $this->setHarga($harga);
    }
    public function setNama(string $n): void {
        if (trim($n) === '') throw new ValidationException('Nama lapangan wajib diisi.'); $this->nama = trim($n);
    }
    public function setHarga(float $h): void {
        if ($h <= 0) throw new ValidationException('Harga harus lebih dari 0.'); $this->harga = $h;
    }
    public function getId(): int { return $this->id; }
    public function getNama(): string { return $this->nama; }
    public function getHarga(): float { return $this->harga; }
    abstract public function getJenis(): string;
}
