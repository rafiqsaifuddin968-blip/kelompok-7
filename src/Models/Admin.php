<?php
class Admin extends Akun {
    public function __construct(int $id, string $nama, string $email, string $hash, private string $hakAkses = 'penuh') { parent::__construct($id, $nama, $email, $hash); }
    public function getPeran(): string { return 'admin'; }
    public function getHakAkses(): string { return $this->hakAkses; }
    public function kelolaLapangan(LapanganRepository $r): array { return $r->all(); }
}
