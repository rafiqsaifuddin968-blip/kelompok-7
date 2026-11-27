<?php
class DetailSewa {
    public function __construct(public Perlengkapan $item, public int $jumlah) {
        if ($jumlah < 1) throw new ValidationException('Jumlah perlengkapan minimal 1.');
    }
    public function hitungSubtotal(): float { return $this->item->harga * $this->jumlah; }
}
