<?php

declare(strict_types=1);

namespace Makhzan\Drivers;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Makhzan\Contracts\StorageDriver;
use Makhzan\Exceptions\MakhzanException;
use Throwable;

/** Google Drive via an OAuth refresh token, files kept inside one dedicated folder. Locator = Drive file id. */
class GoogleDriveDriver implements StorageDriver
{
    /** @param  array<string, string>  $credentials */
    public function __construct(private readonly array $credentials) {}

    public function put(string $key, $stream, ?string $mime = null): string
    {
        $contents = stream_get_contents($stream);
        if ($contents === false) {
            throw new MakhzanException('Could not read the source stream.');
        }
        $meta = json_encode(['name' => basename($key), 'parents' => [$this->credentials['folder_id']]], JSON_THROW_ON_ERROR);
        $res = $this->request(fn (PendingRequest $http) => $http->withHeaders(['Content-Type' => 'multipart/related; boundary=makhzanb'])
            ->withBody(
                "--makhzanb\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n{$meta}\r\n--makhzanb\r\nContent-Type: ".($mime ?: 'application/octet-stream')."\r\n\r\n"
                .$contents."\r\n--makhzanb--",
                'multipart/related; boundary=makhzanb'
            )->post('https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart&fields=id'));

        $id = $res->json('id');
        if (! is_string($id) || $id === '') {
            throw new MakhzanException('Unexpected response from Google Drive.');
        }

        return $id;
    }

    public function read(string $locator)
    {
        $res = $this->request(fn (PendingRequest $http) => $http->get('https://www.googleapis.com/drive/v3/files/'.rawurlencode($locator).'?alt=media'));
        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            throw new MakhzanException('Could not open a temporary stream.');
        }
        fwrite($out, $res->body());
        rewind($out);

        return $out;
    }

    public function delete(string $locator): void
    {
        $this->request(fn (PendingRequest $http) => $http->delete('https://www.googleapis.com/drive/v3/files/'.rawurlencode($locator)));
    }

    public function exists(string $locator): bool
    {
        try {
            $this->request(fn (PendingRequest $http) => $http->get('https://www.googleapis.com/drive/v3/files/'.rawurlencode($locator).'?fields=id,trashed'));

            return true;
        } catch (MakhzanException) {
            return false;
        }
    }

    public function test(): string
    {
        $this->request(fn (PendingRequest $http) => $http->get('https://www.googleapis.com/drive/v3/files/'.rawurlencode((string) $this->credentials['folder_id']).'?fields=id,name'));

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new MakhzanException('Could not open a temporary stream.');
        }
        fwrite($stream, 'makhzan-check');
        rewind($stream);
        $id = $this->put('makhzan-check.txt', $stream, 'text/plain');
        try {
            $back = stream_get_contents($this->read($id));
            if ($back !== 'makhzan-check') {
                throw new MakhzanException('The read-back content does not match the uploaded content.');
            }
        } finally {
            $this->delete($id);
        }

        return 'Google Drive check passed: write, read back and delete inside the folder.';
    }

    private function token(): string
    {
        try {
            $res = Http::timeout(30)->asForm()->post('https://oauth2.googleapis.com/token', [
                'client_id' => $this->credentials['client_id'],
                'client_secret' => $this->credentials['client_secret'],
                'refresh_token' => $this->credentials['refresh_token'],
                'grant_type' => 'refresh_token',
            ]);
        } catch (Throwable $e) {
            throw new MakhzanException('Could not reach Google.', 0, $e);
        }
        $token = $res->json('access_token');
        if (! $res->successful() || ! is_string($token)) {
            throw new MakhzanException('Google rejected the credentials (check the Client ID and Refresh Token).');
        }

        return $token;
    }

    /** @param  callable(PendingRequest): Response  $call */
    private function request(callable $call): Response
    {
        $http = Http::timeout(120)->withToken($this->token());
        try {
            $res = $call($http);
        } catch (Throwable $e) {
            throw new MakhzanException('Could not reach Google Drive.', 0, $e);
        }
        if (! $res->successful()) {
            throw new MakhzanException('Google Drive rejected the request (status '.$res->status().').');
        }

        return $res;
    }
}
