<?php

class Database {
    private static ?PDO $pdo = null;
    public static function conn(): PDO {
        return self::$pdo ??= new PDO('mysql:host=localhost;dbname=futsal_db;charset=utf8mb4', 'root', '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    }
}

 interface Bayarable { public function prosesBayar(string $metode): bool; }

 interface Hitungable { public function hitungBiaya(int $durasi): float; }

 class AppException extends Exception {}

 class ValidationException extends AppException {}

 class DataNotFoundException extends AppException { public function __construct(string $m="Data tidak ditemukan.") { parent::__construct($m); } }

 class JadwalBentrokException extends AppException { public function __construct() { parent::__construct("Jadwal bentrok: lapangan sudah dipesan pada jam tersebut."); } }

 class AuthException extends AppException {}


abstract class Akun {
    private string $hash;
    public function __construct(protected int $id, protected string $nama, protected string $email, string $hash) { $this->hash = $hash; }
    public function login(string $pw): bool { return password_verify($pw, $this->hash); }
    public function logout(): void { $_SESSION = []; session_destroy(); }
    public function getId(): int { return $this->id; }
    public function getNama(): string { return $this->nama; }
    public function getEmail(): string { return $this->email; }
    abstract public function getPeran(): string;
}


class Admin extends Akun {
    public function __construct(int $id, string $nama, string $email, string $hash, private string $hakAkses = 'penuh') { parent::__construct($id, $nama, $email, $hash); }
    public function getPeran(): string { return 'admin'; }
    public function getHakAkses(): string { return $this->hakAkses; }
    public function kelolaLapangan(LapanganRepository $r): array { return $r->all(); }
}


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


class LapanganVinyl extends Lapangan {
    public function __construct(int $id, string $nama, float $harga, private float $diskon = 0) { parent::__construct($id, $nama, $harga); }
    public function getJenis(): string { return 'Vinyl'; }
    public function hitungBiaya(int $durasi): float { return $this->getHarga() * $durasi * (1 - $this->diskon / 100); }
}


class LapanganSintesis extends Lapangan {
    public function __construct(int $id, string $nama, float $harga, private float $biayaPerawatan = 0) { parent::__construct($id, $nama, $harga); }
    public function getJenis(): string { return 'Sintesis'; }
    public function hitungBiaya(int $durasi): float { return $this->getHarga() * $durasi + $this->biayaPerawatan; }
}


class Jadwal {
    public function __construct(public string $tanggal, public string $jamMulai, public string $jamSelesai) {}
    public function cekTersedia(PDO $db, int $lapId): bool {
        $q = $db->prepare("SELECT COUNT(*) FROM jadwal WHERE lapangan_id=? AND tanggal=? AND tersedia=0 AND jam_mulai<? AND jam_selesai>?");
        $q->execute([$lapId, $this->tanggal, $this->jamSelesai, $this->jamMulai]);
        return $q->fetchColumn() == 0;
    }
}


class Perlengkapan {
    public function __construct(public int $id, public string $nama, public float $harga) {
        if (trim($nama) === '') throw new ValidationException('Nama perlengkapan wajib diisi.');
        if ($harga <= 0) throw new ValidationException('Harga sewa harus lebih dari 0.');
    }
}


class DetailSewa {
    public function __construct(public Perlengkapan $item, public int $jumlah) {
        if ($jumlah < 1) throw new ValidationException('Jumlah perlengkapan minimal 1.');
    }
    public function hitungSubtotal(): float { return $this->item->harga * $this->jumlah; }
}


class Pembayaran implements Bayarable {
    private string $status = 'belum';
    public function prosesBayar(string $metode): bool {
        if (!in_array($metode, ['Tunai','Transfer','QRIS'])) throw new ValidationException('Metode bayar tidak valid.');
        $this->status = 'lunas'; return true;
    }
}


class Reservasi {
    private array $detail = [];
    public function __construct(private Lapangan $lapangan, private int $durasi) {}
    public function tambahDetail(DetailSewa $d): void { $this->detail[] = $d; }
    public function getDetail(): array { return $this->detail; }
    public function hitungTotal(): float {
        return $this->lapangan->hitungBiaya($this->durasi) + array_sum(array_map(fn($d) => $d->hitungSubtotal(), $this->detail));
    }
}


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


class AuthService {
    private PDO $db;
    public function __construct() { $this->db = Database::conn(); }
    public function login(string $email, string $pw): Akun {
        $q = $this->db->prepare("SELECT a.*,ad.hak_akses,p.id_penyewa,p.no_hp FROM akun a LEFT JOIN admin ad ON ad.id_akun=a.id_akun LEFT JOIN penyewa p ON p.id_akun=a.id_akun WHERE a.email=?");
        $q->execute([trim($email)]); $r = $q->fetch();
        if (!$r) throw new AuthException('Email atau password salah.');
        $u = $r['role'] === 'admin'
            ? new Admin($r['id_akun'], $r['nama'], $r['email'], $r['password'], $r['hak_akses'] ?? 'penuh')
            : new Penyewa($r['id_akun'], $r['nama'], $r['email'], $r['password'], (int)$r['id_penyewa'], $r['no_hp'] ?? '');
        if (!$u->login($pw)) throw new AuthException('Email atau password salah.');
        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => $u->getId(), 'nama' => $u->getNama(), 'role' => $u->getPeran(), 'pid' => $r['id_penyewa'] ? (int)$r['id_penyewa'] : null];
        return $u;
    }
    public function register(array $d): void {
        $nama = trim($d['nama'] ?? ''); $email = trim($d['email'] ?? ''); $pw = $d['password'] ?? '';
        if ($nama === '') throw new ValidationException('Nama wajib diisi.');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new ValidationException('Email tidak valid.');
        if (strlen($pw) < 6) throw new ValidationException('Password minimal 6 karakter.');
        (new Penyewa(0, $nama, $email, '', 0))->setNoHp($d['no_hp'] ?? '');
        $c = $this->db->prepare("SELECT COUNT(*) FROM akun WHERE email=?"); $c->execute([$email]);
        if ($c->fetchColumn() > 0) throw new ValidationException('Email sudah terdaftar.');
        $this->db->beginTransaction();
        try {
            $this->db->prepare("INSERT INTO akun(nama,email,password,role) VALUES(?,?,?,'penyewa')")->execute([$nama, $email, password_hash($pw, PASSWORD_DEFAULT)]);
            $this->db->prepare("INSERT INTO penyewa(id_akun,no_hp) VALUES(?,?)")->execute([$this->db->lastInsertId(), $d['no_hp']]);
            $this->db->commit();
        } catch (Throwable $e) { $this->db->rollBack(); throw $e; }
    }
    public function daftarAkun(): array {
        return $this->db->query("SELECT a.id_akun,a.nama,a.email,a.role,p.no_hp FROM akun a LEFT JOIN penyewa p ON p.id_akun=a.id_akun ORDER BY a.id_akun")->fetchAll();
    }
}


session_start();
function e($s) { return htmlspecialchars((string)$s); }
function rp($n) { return 'Rp ' . number_format((float)$n, 0, ',', '.'); }
$auth = new AuthService(); $repo = new LapanganRepository(); $perl = new PerlengkapanRepository(); $svc = new ReservasiService(); $db = Database::conn();
$u = $_SESSION['user'] ?? null; $admin = $u && $u['role'] === 'admin'; $pid = $admin ? null : ($u['pid'] ?? null);
$page = $_GET['page'] ?? 'dashboard'; $msg = $err = ''; $edit = [];
if ($page === 'logout') { session_destroy(); header('Location: ?page=login'); exit; }
if (!$u && !in_array($page, ['login', 'register'])) { header('Location: ?page=login'); exit; }
if ($u && in_array($page, ['login', 'register'])) { header('Location: ?page=dashboard'); exit; }
if (in_array($page, ['perlengkapan', 'akun']) && !$admin) { $page = 'dashboard'; $err = 'Halaman khusus admin.'; }
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $a = $_POST['aksi'] ?? ''; $id = (int)($_POST['id'] ?? 0);
        $only = function () use ($admin) { if (!$admin) throw new AuthException('Aksi khusus admin.'); };
        switch ($a) {
            case 'login': $auth->login($_POST['email'] ?? '', $_POST['password'] ?? ''); header('Location: ?page=dashboard'); exit;
            case 'register': $auth->register($_POST); $msg = 'Registrasi berhasil, silakan login.'; $page = 'login'; break;
            case 'tambah_penyewa': $only(); $auth->register($_POST); $msg = 'Penyewa baru ditambahkan.'; break;
            case 'simpan_lap': $only(); $id ? $repo->update($id, $_POST) : $repo->create($_POST); $msg = 'Lapangan disimpan.'; break;
            case 'hapus_lap': $only(); $repo->delete($id); $msg = 'Lapangan dihapus.'; break;
            case 'simpan_alat': $only(); $id ? $perl->update($id, $_POST) : $perl->create($_POST); $msg = 'Perlengkapan disimpan.'; break;
            case 'hapus_alat': $only(); $perl->delete($id); $msg = 'Perlengkapan dihapus.'; break;
            case 'sewa': if (!$admin) $_POST['penyewa_id'] = $pid; $msg = 'Reservasi #' . $svc->buat($_POST) . ' berhasil dibuat.'; break;
            case 'bayar': $svc->bayar($id, $_POST['metode'] ?? '', $pid); $msg = 'Pembayaran lunas.'; break;
            case 'batal': $svc->batalkan($id, $pid); $msg = 'Reservasi dibatalkan.'; break;
        }
    }
    if (isset($_GET['edit']) && $admin) $edit = $page === 'perlengkapan' ? $perl->raw((int)$_GET['edit']) : $repo->raw((int)$_GET['edit']);
} catch (AppException $x) { $err = $x->getMessage(); } catch (PDOException $x) { $err = 'Kesalahan database.'; }
$nav = ['dashboard' => 'Dashboard', 'lapangan' => 'Lapangan', 'reservasi' => 'Reservasi'];
if ($admin) $nav += ['perlengkapan' => 'Perlengkapan', 'akun' => 'Akun'];
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Sistem Penyewaan Lapangan Futsal</title>
<style>*{box-sizing:border-box}body{font-family:system-ui,sans-serif;margin:0;background:#eef2f1;color:#1c2b26}
nav{background:#0b5d33;color:#fff;padding:0 24px;display:flex;align-items:center;gap:6px;flex-wrap:wrap}nav b{margin-right:18px;font-size:18px;padding:14px 0}
nav a{color:#d6f0e0;text-decoration:none;padding:16px 12px;font-weight:600;font-size:14px}nav a.on,nav a:hover{background:#0f7b3f;color:#fff}nav .r{margin-left:auto;font-size:13px}
main{max-width:1000px;margin:22px auto;padding:0 16px}.card{background:#fff;border-radius:12px;padding:18px;margin-bottom:18px;box-shadow:0 1px 4px #0001;overflow-x:auto}
h2{margin:0 0 14px}h3{margin:0 0 12px}table{width:100%;border-collapse:collapse}td,th{padding:9px 8px;border-bottom:1px solid #e3e8e6;text-align:left;font-size:14px}th{color:#5b6b65;font-size:12px;text-transform:uppercase}
input,select{padding:9px;margin:3px 0 8px;width:100%;border:1px solid #c5d0cb;border-radius:7px;font-size:14px}label{font-size:13px;color:#4a5a54;font-weight:600}
button{background:#0f7b3f;color:#fff;border:0;padding:8px 14px;border-radius:7px;cursor:pointer;font-weight:600}button.d{background:#c0392b}
.ok{background:#d9f2e2;padding:11px;border-radius:8px;margin-bottom:14px}.er{background:#fde2e0;padding:11px;border-radius:8px;margin-bottom:14px}
.g{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px}.t{background:#fff;border-radius:12px;padding:18px;box-shadow:0 1px 4px #0001}
.t small{color:#5b6b65}.t div{font-size:26px;font-weight:700;color:#0b5d33;margin-top:6px}form.i{display:inline}.badge{padding:3px 9px;border-radius:20px;font-size:12px;font-weight:700}
.aktif,.lunas{background:#d9f2e2;color:#0b5d33}.batal{background:#fde2e0;color:#a52a1f}.belum{background:#fff1cf;color:#8a6100}
.box{max-width:400px;margin:60px auto}a{color:#0b5d33}</style></head><body>
<?php if ($u): ?><nav><b>⚽ Futsal</b><?php foreach ($nav as $k => $v) echo '<a class="' . ($page === $k ? 'on' : '') . '" href="?page=' . $k . '">' . $v . '</a>'; ?>
<span class="r"><?= e($u['nama']) ?> (<?= e($u['role']) ?>) &nbsp;<a href="?page=logout">Keluar</a></span></nav><?php endif; ?>
<main><?php if ($msg) echo '<div class="ok">' . e($msg) . '</div>'; if ($err) echo '<div class="er">' . e($err) . '</div>'; ?>

<?php if ($page === 'login'): ?>
<div class="card box"><h2>Masuk</h2><form method="post"><input type="hidden" name="aksi" value="login">
<label>Email<input type="email" name="email" required></label><label>Password<input type="password" name="password" required></label><button style="width:100%">Masuk</button></form>
<p style="font-size:13px">Belum punya akun? <a href="?page=register">Daftar</a></p>
<p style="font-size:12px;color:#5b6b65">Demo: admin@futsal.test / admin123 &middot; budi@mail.test / budi123</p></div>

<?php elseif ($page === 'register'): ?>
<div class="card box"><h2>Daftar Penyewa</h2><form method="post"><input type="hidden" name="aksi" value="register">
<label>Nama<input name="nama" required></label><label>Email<input type="email" name="email" required></label><label>No HP<input name="no_hp" placeholder="081234567890" required></label>
<label>Password (min 6)<input type="password" name="password" required></label><button style="width:100%">Daftar</button></form>
<p style="font-size:13px">Sudah punya akun? <a href="?page=login">Masuk</a></p></div>

<?php elseif ($page === 'dashboard'): $s = $svc->ringkasan($pid); ?>
<h2>Halo, <?= e($u['nama']) ?> 👋</h2><div class="g" style="margin-bottom:18px">
<div class="t"><small>Total lapangan</small><div><?= count($repo->all()) ?></div></div>
<div class="t"><small>Reservasi aktif</small><div><?= $s['aktif'] ?></div></div>
<div class="t"><small>Main hari ini</small><div><?= $s['hari_ini'] ?></div></div>
<div class="t"><small>Belum dibayar</small><div><?= $s['belum'] ?></div></div>
<div class="t"><small><?= $admin ? 'Pendapatan (lunas)' : 'Total sudah dibayar' ?></small><div><?= rp($s['lunas']) ?></div></div></div>
<div class="card"><h3>Reservasi Terbaru</h3><table><tr><th>#</th><th>Penyewa</th><th>Lapangan</th><th>Tanggal</th><th>Total</th><th>Status</th></tr>
<?php foreach (array_slice($svc->daftar($pid), 0, 5) as $r): ?><tr><td><?= $r['id_reservasi'] ?></td><td><?= e($r['penyewa']) ?></td><td><?= e($r['nama_lapangan']) ?></td><td><?= e($r['tanggal_main']) ?></td><td><?= rp($r['total_biaya']) ?></td><td><span class="badge <?= $r['status'] ?>"><?= $r['status'] ?></span></td></tr><?php endforeach; ?></table></div>

<?php elseif ($page === 'lapangan'): ?>
<?php if ($admin): ?><div class="card"><h3><?= $edit ? 'Edit' : 'Tambah' ?> Lapangan</h3><form method="post"><input type="hidden" name="aksi" value="simpan_lap"><input type="hidden" name="id" value="<?= e($edit['id_lapangan'] ?? 0) ?>">
<div class="g"><label>Nama<input name="nama" value="<?= e($edit['nama_lapangan'] ?? '') ?>" required></label><label>Harga/jam<input type="number" name="harga" value="<?= e($edit['harga_per_jam'] ?? '') ?>" required></label>
<label>Jenis<select name="jenis"><?php foreach (['vinyl', 'sintesis'] as $j) echo '<option value="' . $j . '"' . (($edit['jenis'] ?? '') === $j ? ' selected' : '') . '>' . ucfirst($j) . '</option>'; ?></select></label>
<label>Diskon % (vinyl)<input type="number" name="diskon" value="<?= e($edit['diskon'] ?? 0) ?>"></label><label>Biaya perawatan (sintesis)<input type="number" name="perawatan" value="<?= e($edit['biaya_perawatan'] ?? 0) ?>"></label></div><button>Simpan</button></form></div><?php endif; ?>
<div class="card"><h3>Daftar Lapangan</h3><table><tr><th>Nama</th><th>Jenis</th><th>Harga/jam</th><th>Biaya 1 jam</th><?= $admin ? '<th></th>' : '' ?></tr>
<?php foreach ($repo->all() as $l): ?><tr><td><?= e($l->getNama()) ?></td><td><?= e($l->getJenis()) ?></td><td><?= rp($l->getHarga()) ?></td><td><?= rp($l->hitungBiaya(1)) ?></td>
<?php if ($admin): ?><td><a href="?page=lapangan&edit=<?= $l->getId() ?>">Edit</a> <form class="i" method="post" onsubmit="return confirm('Hapus?')"><input type="hidden" name="aksi" value="hapus_lap"><input type="hidden" name="id" value="<?= $l->getId() ?>"><button class="d">Hapus</button></form></td><?php endif; ?></tr><?php endforeach; ?></table></div>

<?php elseif ($page === 'perlengkapan'): ?>
<div class="card"><h3><?= $edit ? 'Edit' : 'Tambah' ?> Perlengkapan</h3><form method="post"><input type="hidden" name="aksi" value="simpan_alat"><input type="hidden" name="id" value="<?= e($edit['id_perlengkapan'] ?? 0) ?>">
<div class="g"><label>Nama<input name="nama" value="<?= e($edit['nama'] ?? '') ?>" required></label><label>Harga sewa<input type="number" name="harga" value="<?= e($edit['harga_sewa'] ?? '') ?>" required></label></div><button>Simpan</button></form></div>
<div class="card"><h3>Daftar Perlengkapan</h3><table><tr><th>Nama</th><th>Harga sewa</th><th></th></tr>
<?php foreach ($perl->all() as $p): ?><tr><td><?= e($p['nama']) ?></td><td><?= rp($p['harga_sewa']) ?></td><td><a href="?page=perlengkapan&edit=<?= $p['id_perlengkapan'] ?>">Edit</a> <form class="i" method="post" onsubmit="return confirm('Hapus?')"><input type="hidden" name="aksi" value="hapus_alat"><input type="hidden" name="id" value="<?= $p['id_perlengkapan'] ?>"><button class="d">Hapus</button></form></td></tr><?php endforeach; ?></table></div>

<?php elseif ($page === 'akun'): ?>
<div class="card"><h3>Tambah Penyewa</h3><form method="post"><input type="hidden" name="aksi" value="tambah_penyewa"><div class="g">
<label>Nama<input name="nama" required></label><label>Email<input type="email" name="email" required></label><label>No HP<input name="no_hp" placeholder="081234567890" required></label>
<label>Password (min 6)<input type="text" name="password" required></label></div><button>Tambah</button></form></div>
<div class="card"><h3>Daftar Akun</h3><table><tr><th>ID</th><th>Nama</th><th>Email</th><th>Peran</th><th>No HP</th></tr>
<?php foreach ($auth->daftarAkun() as $a): ?><tr><td><?= $a['id_akun'] ?></td><td><?= e($a['nama']) ?></td><td><?= e($a['email']) ?></td><td><?= e($a['role']) ?></td><td><?= e($a['no_hp'] ?? '-') ?></td></tr><?php endforeach; ?></table></div>

<?php else: ?>
<div class="card"><h3>Buat Reservasi</h3><form method="post"><input type="hidden" name="aksi" value="sewa"><div class="g">
<?php if ($admin): ?><label>Penyewa<select name="penyewa_id"><?php foreach ($db->query("SELECT s.id_penyewa,a.nama FROM penyewa s JOIN akun a USING(id_akun)") as $p) echo '<option value="' . $p['id_penyewa'] . '">' . e($p['nama']) . '</option>'; ?></select></label><?php endif; ?>
<label>Lapangan<select name="lapangan_id"><?php foreach ($repo->all() as $l) echo '<option value="' . $l->getId() . '">' . e($l->getNama() . ' - ' . $l->getJenis()) . '</option>'; ?></select></label>
<label>Tanggal<input type="date" name="tanggal" min="<?= date('Y-m-d') ?>" required></label><label>Jam mulai<input type="time" name="jam_mulai" required></label>
<label>Durasi (jam)<input type="number" name="durasi" min="1" max="5" value="1"></label></div><b style="font-size:13px">Sewa perlengkapan</b><div class="g" style="margin-top:6px">
<?php foreach ($perl->all() as $p) echo '<label>' . e($p['nama']) . ' (' . rp($p['harga_sewa']) . ')<input type="number" min="0" value="0" name="alat[' . $p['id_perlengkapan'] . ']"></label>'; ?></div><button>Pesan</button></form></div>
<div class="card"><h3>Daftar Reservasi</h3><table><tr><th>#</th><th>Penyewa</th><th>Lapangan</th><th>Waktu</th><th>Total</th><th>Status</th><th></th></tr>
<?php foreach ($svc->daftar($pid) as $r): ?><tr><td><?= $r['id_reservasi'] ?></td><td><?= e($r['penyewa']) ?></td><td><?= e($r['nama_lapangan']) ?></td><td><?= e($r['tanggal_main'] . ' ' . substr($r['jam_mulai'], 0, 5) . '-' . substr($r['jam_selesai'], 0, 5)) ?></td><td><?= rp($r['total_biaya']) ?></td>
<td><span class="badge <?= $r['status'] ?>"><?= $r['status'] ?></span> <span class="badge <?= $r['bayar'] ?>"><?= $r['bayar'] ?></span></td>
<td><?php if ($r['status'] === 'aktif'): ?><form class="i" method="post"><input type="hidden" name="id" value="<?= $r['id_reservasi'] ?>"><?php if ($r['bayar'] === 'belum'): ?><select name="metode" style="width:auto;margin:0"><option>Tunai</option><option>Transfer</option><option>QRIS</option></select> <button name="aksi" value="bayar">Bayar</button> <?php endif; ?><button class="d" name="aksi" value="batal">Batal</button></form><?php endif; ?></td></tr><?php endforeach; ?></table></div>
<?php endif; ?></main></body></html>
