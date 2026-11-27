<?php
class PerlengkapanRepository {
    private PDO $db;
    public function __construct() { $this->db = Database::conn(); }
    public function all(): array { return $this->db->query("SELECT * FROM perlengkapan ORDER BY id_perlengkapan")->fetchAll(); }
    public function raw(int $id): array {
        $q = $this->db->prepare("SELECT * FROM perlengkapan WHERE id_perlengkapan=?"); $q->execute([$id]);
        return $q->fetch() ?: throw new DataNotFoundException('Perlengkapan tidak ditemukan.');
    }
    private function cek(array $d): array { $p = new Perlengkapan(0, $d['nama'] ?? '', (float)($d['harga'] ?? 0)); return [trim($p->nama), $p->harga]; }
    public function create(array $d): void { $this->db->prepare("INSERT INTO perlengkapan(nama,harga_sewa) VALUES(?,?)")->execute($this->cek($d)); }
    public function update(int $id, array $d): void { $this->raw($id); $this->db->prepare("UPDATE perlengkapan SET nama=?,harga_sewa=? WHERE id_perlengkapan=?")->execute([...$this->cek($d), $id]); }
    public function delete(int $id): void {
        $this->raw($id);
        try { $this->db->prepare("DELETE FROM perlengkapan WHERE id_perlengkapan=?")->execute([$id]); }
        catch (PDOException) { throw new ValidationException('Perlengkapan sudah dipakai pada reservasi.'); }
    }
}
