<?php
class Penyewa extends Akun {
    private string $noHp = '';
    public function __construct(int $id, string $nama, string $email, string $hash, private int $idPenyewa = 0, string $noHp = '') {
        parent::__construct($id, $nama, $email, $hash); if ($noHp !== '') $this->setNoHp($noHp);
    }
    public function setNoHp(string $n): void {
        if (!preg_match('/^08\d{8,12}$/', $n)) throw new ValidationException('Format no HP tidak valid (contoh 081234567890).');
        $this->noHp = $n;
    }
    public function getNoHp(): string { return $this->noHp; }
    public function getIdPenyewa(): int { return $this->idPenyewa; }
    public function getPeran(): string { return 'penyewa'; }
    public function buatReservasi(ReservasiService $s, array $d): int { $d['penyewa_id'] = $this->idPenyewa; return $s->buat($d); }
}
