<?php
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
