<?php

namespace App;

class Validator
{
    public static function validateNIK(string $nik): string
    {
        // Hapus semua karakter non-numerik
        $cleaned = preg_replace('/[^0-9]/', '', $nik);
        
        // Auto-correction basic: jika terbaca huruf O atau l dsb
        $raw = strtoupper($nik);
        $raw = str_replace(['O', 'I', 'L', 'S', 'B'], ['0', '1', '1', '5', '8'], $raw);
        $cleaned = preg_replace('/[^0-9]/', '', $raw);

        // KTP NIK harus 16 digit. Jika kurang/lebih, kita kembalikan saja string yang sudah dibersihkan
        // Atau jika ingin strict, bisa return empty/error jika tidak tepat 16.
        return $cleaned;
    }

    public static function sanitize(array $data, string $jenisDokumen): array
    {
        $jenisDokumen = strtoupper($jenisDokumen);
        
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $data[$key] = trim($value);
            }
        }

        if ($jenisDokumen === 'KTP') {
            if (isset($data['nik'])) {
                $data['nik'] = self::validateNIK((string)$data['nik']);
            }
        }

        return $data;
    }
}
