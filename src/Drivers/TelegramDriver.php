<?php

declare(strict_types=1);

namespace Makhzan\Drivers;

use Illuminate\Support\Facades\Http;
use Makhzan\Contracts\StorageDriver;
use Makhzan\Exceptions\MakhzanException;
use Throwable;

/**
 * Telegram Bot API as a file store. Locator = "<message_id>:<file_id>".
 * Upload limit 50 MB, download limit 20 MB (we cap at 20 MB). Reads go through the
 * optional proxy (e.g. a Cloudflare Worker) when `proxy_base_url` is set, so bandwidth
 * and FloodWait stay off the server.
 */
class TelegramDriver implements StorageDriver
{
    private const API = 'https://api.telegram.org';

    /** @param  array<string, string>  $credentials */
    public function __construct(private readonly array $credentials) {}

    public function put(string $key, $stream, ?string $mime = null): string
    {
        $res = $this->call('sendDocument', ['chat_id' => (string) $this->credentials['chat_id']], ['document', $stream, basename($key)]);
        $messageId = $res['result']['message_id'] ?? null;
        $fileId = $res['result']['document']['file_id'] ?? null;
        if (! is_numeric($messageId) || ! is_string($fileId) || $fileId === '') {
            throw new MakhzanException('Unexpected response from Telegram.');
        }

        return $messageId.':'.$fileId;
    }

    public function read(string $locator)
    {
        [, $fileId] = $this->split($locator);

        $proxy = $this->credentials['proxy_base_url'] ?? '';
        if ($proxy !== '') {
            $url = rtrim($proxy, '/').'/'.rawurlencode($fileId);
        } else {
            $info = $this->call('getFile', ['file_id' => $fileId]);
            $path = $info['result']['file_path'] ?? null;
            if (! is_string($path) || $path === '') {
                throw new MakhzanException('The file is not available on Telegram.');
            }
            $url = self::API.'/file/bot'.$this->credentials['bot_token'].'/'.$path;
        }

        try {
            $res = Http::timeout(60)->get($url);
        } catch (Throwable $e) {
            throw new MakhzanException('Downloading the file from Telegram failed.', 0, $e);
        }
        if (! $res->successful()) {
            throw new MakhzanException('Downloading the file from Telegram failed.');
        }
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
        [$messageId] = $this->split($locator);
        $this->call('deleteMessage', ['chat_id' => (string) $this->credentials['chat_id'], 'message_id' => (int) $messageId]);
    }

    public function exists(string $locator): bool
    {
        [, $fileId] = $this->split($locator);
        try {
            $res = Http::timeout(20)->asForm()->post($this->url('getFile'), ['file_id' => $fileId]);
        } catch (Throwable $e) {
            throw new MakhzanException('Could not reach Telegram.', 0, $e);
        }

        return $res->successful() && ($res->json('ok') === true);
    }

    public function test(): string
    {
        $me = $this->call('getMe', []);
        $name = $me['result']['username'] ?? 'bot';

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new MakhzanException('Could not open a temporary stream.');
        }
        fwrite($stream, 'makhzan-check');
        rewind($stream);
        $locator = $this->put('makhzan-check.txt', $stream);
        $this->delete($locator);

        return "Telegram check passed with @{$name}: sent and deleted a test document.";
    }

    private function url(string $method): string
    {
        return self::API.'/bot'.$this->credentials['bot_token'].'/'.$method;
    }

    /**
     * @param  array<string, mixed>  $fields
     * @param  array{0: string, 1: resource, 2: string}|null  $file
     * @return array<string, mixed>
     */
    private function call(string $method, array $fields, ?array $file = null): array
    {
        try {
            $req = Http::timeout(60);
            if ($file !== null) {
                $req = $req->attach($file[0], $file[1], $file[2]);
            } else {
                $req = $req->asForm();
            }
            $res = $req->post($this->url($method), $fields);
        } catch (Throwable $e) {
            throw new MakhzanException('Could not reach Telegram.', 0, $e);
        }

        if (! $res->successful() || $res->json('ok') !== true) {
            // The description never includes our token; Telegram echoes only its own error text.
            throw new MakhzanException('Telegram rejected the request: '.(string) ($res->json('description') ?? $res->status()));
        }

        /** @var array<string, mixed> */
        return $res->json();
    }

    /** @return array{0: string, 1: string} */
    private function split(string $locator): array
    {
        $parts = explode(':', $locator, 2);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '' || ! ctype_digit($parts[0])) {
            throw new MakhzanException('Invalid Telegram file locator.');
        }

        return [$parts[0], $parts[1]];
    }
}
