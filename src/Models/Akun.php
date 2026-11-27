<?php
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
