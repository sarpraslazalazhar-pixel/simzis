<?php

namespace App\Libraries;

use Config\Services;
use InvalidArgumentException;

class BankAccountCrypto
{
    public function normalize(string $rawNumber): string
    {
        $trimmed = trim($rawNumber);
        if ($trimmed === '' || preg_match('/[^0-9\s-]/', $trimmed) === 1) {
            throw new InvalidArgumentException('Nomor rekening hanya boleh berisi angka (tanpa huruf atau simbol).');
        }
        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';
        if (strlen($digits) < 6 || strlen($digits) > 30) {
            throw new InvalidArgumentException('Nomor rekening harus berisi 6 sampai 30 digit angka.');
        }

        return $digits;
    }

    /**
     * @return array{encrypted: string, last4: string, masked: string}
     */
    public function encrypt(string $rawNumber): array
    {
        $digits    = $this->normalize($rawNumber);
        $encrypter = Services::encrypter();
        $cipher    = (string) $encrypter->encrypt($digits);
        $last4     = substr($digits, -4);

        return [
            'encrypted' => $cipher,
            'last4'     => $last4,
            'masked'    => $this->mask($last4),
        ];
    }

    public function decrypt(string $encrypted): string
    {
        $encrypter = Services::encrypter();
        return (string) $encrypter->decrypt($encrypted);
    }

    public function mask(string $last4): string
    {
        return '****' . substr($last4, -4);
    }
}
