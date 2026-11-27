<?php
class Reservasi {
    private array $detail = [];
    public function __construct(private Lapangan $lapangan, private int $durasi) {}
    public function tambahDetail(DetailSewa $d): void { $this->detail[] = $d; }
    public function getDetail(): array { return $this->detail; }
    public function hitungTotal(): float {
        return $this->lapangan->hitungBiaya($this->durasi) + array_sum(array_map(fn($d) => $d->hitungSubtotal(), $this->detail));
    }
}
