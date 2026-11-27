<?php
class Perlengkapan {
    public function __construct(public int $id, public string $nama, public float $harga) {
        if (trim($nama) === '') throw new ValidationException('Nama perlengkapan wajib diisi.');
        if ($harga <= 0) throw new ValidationException('Harga sewa harus lebih dari 0.');
    }
}
