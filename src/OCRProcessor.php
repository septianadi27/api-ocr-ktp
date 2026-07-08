<?php

namespace App;

use GuzzleHttp\Client;

class OCRProcessor
{
    public static function process(string $base64, string $mimeType, string $jenisDokumen, int $retryCount = 0, string $clientName = ''): array
    {
        $jenisDokumen = strtoupper($jenisDokumen);
        $key = Utils::getActiveGeminiKey();

        if (!$key) {
            throw new \Exception("No active Gemini API keys available.", 500);
        }

        $client = new Client([
            'timeout' => 30.0,
        ]);

        $prompt = self::getPrompt($jenisDokumen);

        $body = [
            'contents' => [
                [
                    'parts' => [
                        [
                            'text' => $prompt
                        ],
                        [
                            'inlineData' => [
                                'mimeType' => $mimeType,
                                'data' => $base64
                            ]
                        ]
                    ]
                ]
            ],
            'generationConfig' => [
                'temperature' => 0.1,
                'responseMimeType' => 'application/json'
            ]
        ];

        try {
            $model = $_ENV['GEMINI_MODEL'] ?? 'gemini-3.1-flash-lite';
            $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . $key;
            $response = $client->post($url, [
                'json' => $body,
                'headers' => [
                    'Content-Type' => 'application/json'
                ]
            ]);

            $result = json_decode($response->getBody()->getContents(), true);
            $text = $result['candidates'][0]['content']['parts'][0]['text'] ?? '{}';
            
            // Sanitize potential markdown block
            $text = preg_replace('/^```json\s*/', '', $text);
            $text = preg_replace('/```$/', '', $text);

            $parsed = json_decode($text, true);
            if (!$parsed) {
                Utils::logApiUsage($key, false, $jenisDokumen, $clientName);
                Utils::logAiHistory($clientName, $jenisDokumen, $prompt, "Failed to parse JSON:\n" . $text, false);
                throw new \Exception("Failed to parse JSON from Gemini.", 500);
            }

            Utils::logApiUsage($key, true, $jenisDokumen, $clientName);
            Utils::logAiHistory($clientName, $jenisDokumen, $prompt, $text, true);
            return $parsed;

        } catch (\GuzzleHttp\Exception\RequestException $e) {
            $statusCode = $e->getResponse() ? $e->getResponse()->getStatusCode() : 500;
            if ($statusCode == 429 || $statusCode == 503) {
                if ($retryCount < 3) {
                    Utils::markKeyAsRateLimited($key);
                    Utils::logApiUsage($key, false, $jenisDokumen, $clientName);
                    sleep(2); // Jeda 2 detik agar API tidak langsung terbebani lagi
                    return self::process($base64, $mimeType, $jenisDokumen, $retryCount + 1, $clientName);
                }
                Utils::logApiUsage($key, false, $jenisDokumen, $clientName);
                $err = "Gemini API Error: AI sedang kelebihan beban (503) atau limit kuota habis (429). Maksimal retry telah tercapai.";
                Utils::logAiHistory($clientName, $jenisDokumen, $prompt, $err, false);
                throw new \Exception($err, $statusCode);
            }
            Utils::logApiUsage($key, false, $jenisDokumen, $clientName);
            $err = "Gemini API Error: " . $e->getMessage();
            Utils::logAiHistory($clientName, $jenisDokumen, $prompt, $err, false);
            throw new \Exception($err, 500);
        } catch (\Exception $e) {
            throw $e;
        }
    }

    public static function getPrompt(string $jenisDokumen): string
    {
        // Check for custom prompt first
        $customPrompts = Utils::getCustomPrompts();
        if (isset($customPrompts[$jenisDokumen]) && !empty(trim($customPrompts[$jenisDokumen]))) {
            return $customPrompts[$jenisDokumen];
        }

        // Fallback to default prompts
        $defaults = self::getDefaultPrompts();
        return $defaults[$jenisDokumen] ?? "Ekstrak informasi penting dari dokumen ini ke format JSON. Jangan tambahkan teks lain selain JSON.";
    }

    public static function getDefaultPrompts(): array
    {
        return [
            'KTP' => "Ekstrak teks dari KTP Indonesia ini ke dalam format JSON dengan kunci: nik, nama, tempat_lahir, tanggal_lahir, jenis_kelamin, golongan_darah, alamat, rt_rw, kel_desa, kecamatan, kabupaten_kota, provinsi, agama, status_perkawinan, pekerjaan, kewarganegaraan, berlaku_hingga, tanggal_dikeluarkan. Sajikan kunci secara berurutan, Jangan tambahkan teks lain selain JSON.",
            'NPWP' => "Ekstrak teks dari NPWP (Nomor Pokok Wajib Pajak) Indonesia ini ke format JSON dengan kunci: npwp, nama, alamat. Sajikan kunci secara berurutan, Jangan tambahkan teks lain selain JSON.",
            'SIM' => "Ekstrak teks dari Surat Izin Mengemudi (SIM) Indonesia ini ke format JSON dengan kunci: jenis_sim, nomor_sim, nama, tempat_lahir, tanggal_lahir, jenis_kelamin, alamat, pekerjaan, berlaku_hingga. Sajikan kunci secara berurutan, Jangan tambahkan teks lain selain JSON.",
            'KK' => "Ekstrak teks dari Kartu Keluarga (KK) Indonesia ini ke format JSON dengan kunci: nomor_kk, nama_kepala_keluarga, alamat, rt_rw, kel_desa, kecamatan, kabupaten_kota, kodepos, provinsi, dikeluarkan_tanggal, pejabat (berupa object berisi nama dan nip), dan 'anggota_keluarga' berupa array of objects (no, nama, nik, jenis_kelamin, tempat_lahir, tanggal_lahir, agama, pendidikan, jenis_pekerjaan, status_perkawinan, status_hubungan, kewarganegaraan, nama_ayah, nama_ibu). Sajikan kunci secara berurutan, Jangan tambahkan teks lain selain JSON.",
            'PASSPORT' => "Ekstrak teks dari paspor ini ke format JSON dengan kunci: nomor_paspor, nama_lengkap, kewarganegaraan, tempat_lahir, tanggal_lahir, jenis_kelamin, tanggal_pengeluaran, berlaku_hingga, dan mrz_code (2 baris kode di bawah). Sajikan kunci secara berurutan, Jangan tambahkan teks lain selain JSON.",
            'AUTO' => "Kenali jenis dokumen identitas ini (KTP, NPWP, SIM, KK, atau PASSPORT) lalu ekstrak teksnya ke format JSON. Kunci utama harus 'jenis_dokumen', lalu sertakan seluruh field di dalam kunci 'data'. Jika KTP, gunakan kunci: nik, nama, tempat_lahir, tanggal_lahir, jenis_kelamin, golongan_darah, alamat, rt_rw, kel_desa, kecamatan, kabupaten_kota, provinsi, agama, status_perkawinan, pekerjaan, kewarganegaraan, berlaku_hingga, tanggal_dikeluarkan. Jika NPWP: npwp, nama, alamat. Jika SIM: jenis_sim, nomor_sim, nama, tempat_lahir, tanggal_lahir, jenis_kelamin, alamat, pekerjaan, berlaku_hingga. Jika KK: nomor_kk, nama_kepala_keluarga, alamat, rt_rw, kel_desa, kecamatan, kabupaten_kota, kodepos, provinsi, dikeluarkan_tanggal, pejabat(nama, nip), anggota_keluarga(array dari no, nama, nik, jenis_kelamin, tempat_lahir, tanggal_lahir, agama, pendidikan, jenis_pekerjaan, status_perkawinan, status_hubungan, kewarganegaraan, nama_ayah, nama_ibu). Jika PASSPORT: nomor_paspor, nama_lengkap, kewarganegaraan, tempat_lahir, tanggal_lahir, jenis_kelamin, tanggal_pengeluaran, berlaku_hingga, mrz_code. Sajikan kunci secara berurutan, Jangan tambahkan teks lain selain JSON."
        ];
    }
}
