<?php

declare(strict_types=1);

namespace Storely\Enums;

enum SpaceDriver: string
{
    case Local = 'local';
    case R2 = 'r2';
    case B2 = 'b2';
    case S3 = 's3';
    case GoogleDrive = 'gdrive';
    case Telegram = 'telegram';

    public function label(): string
    {
        return match ($this) {
            self::Local => 'Local disk (development)',
            self::R2 => 'Cloudflare R2',
            self::B2 => 'Backblaze B2',
            self::S3 => 'S3-compatible',
            self::GoogleDrive => 'Google Drive',
            self::Telegram => 'Telegram Bot',
        };
    }

    /**
     * Credential/config fields: name => [label, secret, required].
     *
     * @return array<string, array{label: string, secret: bool, required: bool}>
     */
    public function fields(): array
    {
        $f = fn (string $label, bool $secret = false, bool $required = true): array => ['label' => $label, 'secret' => $secret, 'required' => $required];

        return match ($this) {
            self::Local => ['root' => $f('Directory name (letters, numbers, - and _)', false, true)],
            self::R2 => [
                'account_id' => $f('Account ID'),
                'bucket' => $f('Bucket name'),
                'access_key' => $f('Access Key ID', true),
                'secret_key' => $f('Secret Access Key', true),
            ],
            self::B2 => [
                'endpoint' => $f('Endpoint (e.g. https://s3.us-west-004.backblazeb2.com)'),
                'region' => $f('Region (e.g. us-west-004)'),
                'bucket' => $f('Bucket name'),
                'access_key' => $f('Application Key ID', true),
                'secret_key' => $f('Application Key', true),
            ],
            self::S3 => [
                'endpoint' => $f('Endpoint (https://...)'),
                'region' => $f('Region'),
                'bucket' => $f('Bucket name'),
                'access_key' => $f('Access Key ID', true),
                'secret_key' => $f('Secret Access Key', true),
            ],
            self::GoogleDrive => [
                'client_id' => $f('Client ID', true),
                'client_secret' => $f('Client Secret', true),
                'refresh_token' => $f('Refresh Token', true),
                'folder_id' => $f('Folder ID'),
            ],
            self::Telegram => [
                'bot_token' => $f('Bot Token', true),
                'chat_id' => $f('Chat ID of the private channel or group'),
                'proxy_base_url' => $f('Read proxy base URL (e.g. a Cloudflare Worker), optional', false, false),
            ],
        };
    }

    /** Short setup guide for the driver. */
    public function guide(): string
    {
        return match ($this) {
            self::Local => 'For development and tests only. Do not use it in production.',
            self::R2 => 'In the Cloudflare dashboard: R2, create a private bucket, then Manage API Tokens and create a token with Object Read & Write on that bucket. Copy the Account ID and the two keys.',
            self::B2 => 'In Backblaze: create a private bucket, then App Keys and create a key restricted to that bucket. Copy the Endpoint and Region from the bucket page.',
            self::S3 => 'Any S3-compatible object storage with path-style endpoints. Use a key scoped to a single bucket.',
            self::GoogleDrive => 'Create an OAuth client in Google Cloud with the Drive API enabled, get a refresh token with the drive.file scope, create a dedicated folder and copy its ID from its URL.',
            self::Telegram => 'Create a bot with BotFather, add it as an admin to a private channel, and copy the chat ID. Upload limit 50 MB, download limit 20 MB. A read proxy (e.g. a Cloudflare Worker) keeps bandwidth and FloodWait off your server.',
        };
    }

    /** Hard per-driver file size limit, or null when the driver has none. */
    public function maxFileBytes(): ?int
    {
        return $this === self::Telegram ? 20 * 1024 * 1024 : null;
    }
}
