<?php
class ReservasiService {
    private PDO $db;
    public function __construct() { $this->db = Database::conn(); }
    public function buat(array $d): int {
        $lap = (new LapanganRepository())->find((int)($d['lapangan_id'] ?? 0));
        $durasi = (int)($d['durasi'] ?? 0); $tgl = $d['tanggal'] ?? ''; $mulai = $d['jam_mulai'] ?? '';
        if ($durasi < 1 || $durasi > 5) throw new ValidationException('Durasi harus 1-5 jam.');
        if (!strtotime($tgl) || $tgl < date('Y-m-d')) throw new ValidationException('Tanggal tidak valid.');
        $selesai = date('H:i:s', strtotime("$mulai +$durasi hour"));
        if ($selesai <= $mulai) throw new ValidationException('Jam bermain melewati tengah malam.');
        if (!(new Jadwal($tgl, $mulai, $selesai))->cekTersedia($this->db, $lap->getId())) throw new JadwalBentrokException();
        $res = new Reservasi($lap, $durasi);
        $p = $this->db->prepare("SELECT * FROM perlengkapan WHERE id_perlengkapan=?");
        foreach (($d['alat'] ?? []) as $id => $qty) {
            if ((int)$qty < 1) continue;
            $p->execute([(int)$id]); $r = $p->fetch(); if (!$r) throw new DataNotFoundException('Perlengkapan tidak ditemukan.');
            $res->tambahDetail(new DetailSewa(new Perlengkapan($r['id_perlengkapan'], $r['nama'], $r['harga_sewa']), (int)$qty));
        }
        $total = $res->hitungTotal();
        $this->db->beginTransaction();
        try {
            $this->db->prepare("INSERT INTO jadwal(lapangan_id,tanggal,jam_mulai,jam_selesai,tersedia) VALUES(?,?,?,?,0)")->execute([$lap->getId(), $tgl, $mulai, $selesai]);
            $jid = $this->db->lastInsertId();
            $this->db->prepare("INSERT INTO reservasi(penyewa_id,jadwal_id,tanggal_main,durasi,total_biaya) VALUES(?,?,?,?,?)")->execute([(int)$d['penyewa_id'], $jid, $tgl, $durasi, $total]);
            $rid = (int)$this->db->lastInsertId();
            foreach ($res->getDetail() as $x)
                $this->db->prepare("INSERT INTO detail_sewa(reservasi_id,perlengkapan_id,jumlah,subtotal) VALUES(?,?,?,?)")->execute([$rid, $x->item->id, $x->jumlah, $x->hitungSubtotal()]);
            $this->db->prepare("INSERT INTO pembayaran(reservasi_id,jumlah) VALUES(?,?)")->execute([$rid, $total]);
            $this->db->commit(); return $rid;
        } catch (Throwable $e) { $this->db->rollBack(); throw $e; }
    }
    private function milik(int $rid, ?int $pid): void {
        if ($pid === null) return;
        $q = $this->db->prepare("SELECT COUNT(*) FROM reservasi WHERE id_reservasi=? AND penyewa_id=?"); $q->execute([$rid, $pid]);
        if ($q->fetchColumn() == 0) throw new AuthException('Itu bukan reservasi Anda.');
    }
    public function bayar(int $rid, string $metode, ?int $pid = null): void {
        $this->milik($rid, $pid); (new Pembayaran())->prosesBayar($metode);
        $this->db->prepare("UPDATE pembayaran SET metode=?,status='lunas' WHERE reservasi_id=?")->execute([$metode, $rid]);
    }
    public function batalkan(int $rid, ?int $pid = null): void {
        $this->milik($rid, $pid);
        $this->db->prepare("UPDATE jadwal SET tersedia=1 WHERE id_jadwal=(SELECT jadwal_id FROM reservasi WHERE id_reservasi=?)")->execute([$rid]);
        $this->db->prepare("UPDATE reservasi SET status='batal' WHERE id_reservasi=?")->execute([$rid]);
    }
    public function daftar(?int $pid = null): array {
        $q = $this->db->prepare("SELECT r.*,a.nama penyewa,l.nama_lapangan,j.jam_mulai,j.jam_selesai,p.status bayar FROM reservasi r
          JOIN penyewa s ON s.id_penyewa=r.penyewa_id JOIN akun a ON a.id_akun=s.id_akun JOIN jadwal j ON j.id_jadwal=r.jadwal_id
          JOIN lapangan l ON l.id_lapangan=j.lapangan_id JOIN pembayaran p ON p.reservasi_id=r.id_reservasi" . ($pid ? " WHERE r.penyewa_id=?" : "") . " ORDER BY r.id_reservasi DESC");
        $q->execute($pid ? [$pid] : []); return $q->fetchAll();
    }
    public function ringkasan(?int $pid = null): array {
        $w = $pid ? " AND r.penyewa_id=?" : ""; $one = function (string $sql) use ($w, $pid) { $q = $this->db->prepare($sql . $w); $q->execute($pid ? [$pid] : []); return (float)$q->fetchColumn(); };
        return [
            'aktif' => (int)$one("SELECT COUNT(*) FROM reservasi r WHERE r.status='aktif'"),
            'hari_ini' => (int)$one("SELECT COUNT(*) FROM reservasi r WHERE r.status='aktif' AND r.tanggal_main=CURDATE()"),
            'belum' => (int)$one("SELECT COUNT(*) FROM pembayaran p JOIN reservasi r ON r.id_reservasi=p.reservasi_id WHERE p.status='belum' AND r.status='aktif'"),
            'lunas' => $one("SELECT COALESCE(SUM(p.jumlah),0) FROM pembayaran p JOIN reservasi r ON r.id_reservasi=p.reservasi_id WHERE p.status='lunas' AND r.status='aktif'"),
        ];
    }
}
