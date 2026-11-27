<?php
abstract class Akun {
    protected int $id; protected string $nama; protected string $email; private string $password;
    public function __construct(int $id, string $nama, string $email, string $password) {
        $this->id = $id; $this->nama = $nama; $this->email = $email; $this->password = $password;
    }
    public function login(string $email, string $pw): bool { return $this->email === $email && $this->password === $pw; }
    public function logout(): void { session_destroy(); }
    public function getNama(): string { return $this->nama; }
    abstract public function getPeran(): string;
}
