<?php
class Penyewa extends Akun {
    private string $noHp = '';
    public function setNoHp(string $n): void {
        if (!preg_match('/^08\d{8,12}$/', $n)) throw new ValidationException('Format no HP tidak valid.');
        $this->noHp = $n;
    }
    public function getPeran(): string { return 'Penyewa'; }
    public function buatReservasi(ReservasiService $s, array $d): int { return $s->buat($d); }
}
