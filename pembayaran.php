<?php
class Pembayaran implements Bayarable {
    private string $status = 'belum';
    public function prosesBayar(string $metode): bool {
        if (!in_array($metode, ['Tunai','Transfer','QRIS'])) throw new ValidationException('Metode bayar tidak valid.');
        $this->status = 'lunas'; return true;
    }
}
