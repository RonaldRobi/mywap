<?php

namespace App\Services;

use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Klien ringkas Google Sheets API v4 menggunakan service account.
 *
 * Hanya baca (values.get) dan tambah baris baharu (values.append) yang
 * diperlukan oleh sync WADAH — tiada operasi yang mengubah sel sedia ada.
 */
class GoogleSheets
{
    private const SCOPE = 'https://www.googleapis.com/auth/spreadsheets';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const API_BASE = 'https://sheets.googleapis.com/v4/spreadsheets';

    private string $serviceAccountPath;

    private ?string $accessToken = null;

    private ?int $accessTokenExpiresAt = 0;

    public function __construct(?string $serviceAccountPath = null)
    {
        $path = $serviceAccountPath ?? (string) config('services.google_sheets.service_account', '');
        $this->serviceAccountPath = $this->resolvePath($path);
    }

    public function isConfigured(): bool
    {
        return $this->serviceAccountPath !== '' && is_file($this->serviceAccountPath);
    }

    /**
     * Cari tajuk tab daripada gid. API values menggunakan tajuk tab, bukan gid.
     */
    public function resolveSheetTitle(string $spreadsheetId, int $gid): string
    {
        $data = $this->getJson(self::API_BASE.'/'.rawurlencode($spreadsheetId).'?fields=sheets.properties');

        $sheets = $data['sheets'] ?? [];
        foreach ($sheets as $sheet) {
            $properties = $sheet['properties'] ?? [];
            if ((int) ($properties['sheetId'] ?? -1) === $gid) {
                return (string) ($properties['title'] ?? '');
            }
        }

        if ($gid === 0 && $sheets !== []) {
            return (string) ($sheets[0]['properties']['title'] ?? '');
        }

        throw new RuntimeException("Tab Google Sheet dengan gid {$gid} tidak dijumpai.");
    }

    /**
     * @return array<int, array<int, string>>
     */
    public function getValues(string $spreadsheetId, string $range): array
    {
        $url = self::API_BASE.'/'.rawurlencode($spreadsheetId).'/values/'.rawurlencode($range);
        $data = $this->getJson($url.'?majorDimension=ROWS');

        return $data['values'] ?? [];
    }

    /**
     * Tambah baris baharu di hujung jadual. Tidak mengubah sel sedia ada.
     *
     * @param  array<int, array<int, string>>  $rows
     * @return array<string, mixed>
     */
    public function appendValues(string $spreadsheetId, string $range, array $rows): array
    {
        $url = self::API_BASE.'/'.rawurlencode($spreadsheetId).'/values/'.rawurlencode($range)
            .':append?valueInputOption=RAW&insertDataOption=INSERT_ROWS';

        $response = Http::withToken($this->getAccessToken())
            ->acceptJson()
            ->asJson()
            ->post($url, ['values' => $rows]);

        if ($response->failed()) {
            throw new RuntimeException('Google Sheets append gagal: '.$response->body());
        }

        return $response->json() ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    private function getJson(string $url): array
    {
        $response = Http::withToken($this->getAccessToken())
            ->acceptJson()
            ->get($url);

        if ($response->failed()) {
            throw new RuntimeException('Google Sheets API gagal: '.$response->body());
        }

        return $response->json() ?? [];
    }

    private function getAccessToken(): string
    {
        if ($this->accessToken !== null && $this->accessTokenExpiresAt > time() + 60) {
            return $this->accessToken;
        }

        if (! $this->isConfigured()) {
            throw new RuntimeException('Kredensial service account Google tidak ditemui: '.$this->serviceAccountPath);
        }

        $raw = file_get_contents($this->serviceAccountPath);
        $account = is_string($raw) ? json_decode($raw, true) : null;
        $clientEmail = is_array($account) ? (string) ($account['client_email'] ?? '') : '';
        $privateKey = is_array($account) ? (string) ($account['private_key'] ?? '') : '';

        if ($clientEmail === '' || $privateKey === '') {
            throw new RuntimeException('Fail service account Google tidak lengkap.');
        }

        $now = time();
        $assertion = [
            'iss' => $clientEmail,
            'scope' => self::SCOPE,
            'aud' => self::TOKEN_URL,
            'iat' => $now,
            'exp' => $now + 3600,
        ];

        try {
            $jwt = JWT::encode($assertion, $privateKey, 'RS256');

            $response = Http::asForm()->post(self::TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);
        } catch (\Throwable $e) {
            throw new RuntimeException('Gagal minta token Google: '.$e->getMessage(), 0, $e);
        }

        if ($response->failed()) {
            throw new RuntimeException('Token Google ditolak: '.($response->json('error_description') ?? $response->body()));
        }

        $this->accessToken = (string) $response->json('access_token');
        $this->accessTokenExpiresAt = $now + (int) $response->json('expires_in', 3600);

        return $this->accessToken;
    }

    private function resolvePath(string $path): string
    {
        if ($path === '' || str_starts_with($path, '/') || str_starts_with($path, '\\')) {
            return $path;
        }

        return base_path($path);
    }
}
