<?php

namespace App\Integrations\Joby;

use Tests\Support\FakeJobyClient;

/**
 * The Joby CRM seam (api.joby.io/v1, Bearer API key, organization-scoped). Only what the intake needs: read a
 * lead, its files and comments, its client, the account's lead statuses, list leads by status / change
 * window, download a file by its short-lived link, and manage the webhook subscription. Tests bind
 * {@see FakeJobyClient}; production binds {@see HttpJobyClient} through {@see JobyClientFactory}.
 */
interface JobyClient
{
    /** @return array<string, mixed> the Lead record */
    public function lead(string $id): array;

    /**
     * @param  array<string, mixed>  $filters  status, status_changed_since, updated_since, limit, offset, cursor …
     * @return array{data: list<array<string, mixed>>, next_cursor: ?string}
     */
    public function leads(array $filters = []): array;

    /** @return list<array<string, mixed>> newest first; each carries a download link valid ~10 minutes */
    public function leadFiles(string $id): array;

    /** @return list<array<string, mixed>> newest first */
    public function leadComments(string $id, int $limit = 100): array;

    /** @return array<string, mixed>|null */
    public function client(string $id): ?array;

    /** @return list<array{id: string, name: string, active: bool}> in display order */
    public function leadStatuses(): array;

    /** The bytes behind a file's download link (null when the link failed or expired). */
    public function download(string $url): ?string;

    /**
     * @param  list<string>  $events
     * @return array{id: string, secret: string} the subscription; the secret is shown by Joby only this once
     */
    public function createWebhook(string $url, array $events, string $description = ''): array;

    public function deleteWebhook(string $id): void;

    /** @return array{delivered: bool, status_code: ?int, error: ?string} */
    public function testWebhook(string $id): array;
}
