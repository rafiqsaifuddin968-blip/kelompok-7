<?php
class LapanganRepository {
    private PDO $db;
    public function __construct() { $this->db = Database::conn(); }
    private function hydrate(array $r): Lapangan {
        return $r['jenis'] === 'vinyl'
            ? new LapanganVinyl($r['id_lapangan'], $r['nama_lapangan'], $r['harga_per_jam'], $r['diskon'])
            : new LapanganSintesis($r['id_lapangan'], $r['nama_lapangan'], $r['harga_per_jam'], $r['biaya_perawatan']);
    }
    public function all(): array { return array_map([$this, 'hydrate'], $this->db->query("SELECT * FROM lapangan ORDER BY id_lapangan")->fetchAll()); }
    public function raw(int $id): array {
        $q = $this->db->prepare("SELECT * FROM lapangan WHERE id_lapangan=?"); $q->execute([$id]);
        return $q->fetch() ?: throw new DataNotFoundException('Lapangan tidak ditemukan.');
    }
    public function find(int $id): Lapangan { return $this->hydrate($this->raw($id)); }
    private function cek(array $d): array {
        $jenis = $d['jenis'] ?? ''; if (!in_array($jenis, ['vinyl','sintesis'])) throw new ValidationException('Jenis tidak valid.');
        $x = $jenis === 'vinyl' ? new LapanganVinyl(0, $d['nama'] ?? '', (float)($d['harga'] ?? 0)) : new LapanganSintesis(0, $d['nama'] ?? '', (float)($d['harga'] ?? 0));
        return [$x->getNama(), $x->getHarga(), $jenis, (float)($d['diskon'] ?? 0), (float)($d['perawatan'] ?? 0)];
    }
    public function create(array $d): void {
        $this->db->prepare("INSERT INTO lapangan(nama_lapangan,harga_per_jam,jenis,diskon,biaya_perawatan) VALUES(?,?,?,?,?)")->execute($this->cek($d));
    }
    public function update(int $id, array $d): void {
        $this->raw($id);
        $this->db->prepare("UPDATE lapangan SET nama_lapangan=?,harga_per_jam=?,jenis=?,diskon=?,biaya_perawatan=? WHERE id_lapangan=?")->execute([...$this->cek($d), $id]);
    }
    public function delete(int $id): void {
        $this->raw($id);
        try { $this->db->prepare("DELETE FROM lapangan WHERE id_lapangan=?")->execute([$id]); }
        catch (PDOException) { throw new ValidationException('Lapangan masih dipakai pada jadwal.'); }
    }
}
