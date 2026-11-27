<?php
class Admin extends Akun {
    private string $hakAkses = 'penuh';
    public function getPeran(): string { return 'Admin (' . $this->hakAkses . ')'; }
    public function kelolaLapangan(LapanganRepository $r): array { return $r->all(); }
}
