<?php

namespace Tests\Support;

use App\Integrations\Joby\JobyClient;
use App\Integrations\Joby\JobyException;

/** An in-memory Joby: leads, files, comments, clients and statuses set by the test; records webhook calls. */
final class FakeJobyClient implements JobyClient
{
    /** @var array<string, array<string, mixed>> */
    public array $leads = [];

    /** @var array<string, list<array<string, mixed>>> */
    public array $files = [];

    /** @var array<string, list<array<string, mixed>>> */
    public array $comments = [];

    /** @var array<string, array<string, mixed>> */
    public array $clients = [];

    /** @var list<array{id: string, name: string, active: bool}> */
    public array $statuses = [
        ['id' => 's1', 'name' => 'New', 'active' => true],
        ['id' => 's2', 'name' => 'Scheduled', 'active' => true],
        ['id' => 's3', 'name' => 'Completed', 'active' => true],
    ];

    /** @var array<string, string> download url → bytes */
    public array $downloads = [];

    /** @var list<array{url: string, events: list<string>, description: string}> */
    public array $createdWebhooks = [];

    /** @var list<string> */
    public array $deletedWebhooks = [];

    public bool $badKey = false;

    public function lead(string $id): array
    {
        return $this->leads[$id] ?? [];
    }

    public function leads(array $filters = []): array
    {
        $status = isset($filters['status']) ? mb_strtolower((string) $filters['status']) : null;
        $rows = array_values(array_filter($this->leads, fn (array $l): bool => $status === null || mb_strtolower((string) ($l['status'] ?? '')) === $status));

        return ['data' => $rows, 'next_cursor' => null];
    }

    public function leadFiles(string $id): array
    {
        return $this->files[$id] ?? [];
    }

    public function leadComments(string $id, int $limit = 100): array
    {
        return array_slice($this->comments[$id] ?? [], 0, $limit);
    }

    public function client(string $id): ?array
    {
        return $this->clients[$id] ?? null;
    }

    public function leadStatuses(): array
    {
        if ($this->badKey) {
            throw new JobyException('Joby rejected the API key (unauthorized).');
        }

        return $this->statuses;
    }

    public function download(string $url): ?string
    {
        return $this->downloads[$url] ?? null;
    }

    public function createWebhook(string $url, array $events, string $description = ''): array
    {
        $this->createdWebhooks[] = ['url' => $url, 'events' => $events, 'description' => $description];

        return ['id' => 'wh_'.count($this->createdWebhooks), 'secret' => 'whsec_test_'.count($this->createdWebhooks)];
    }

    public function deleteWebhook(string $id): void
    {
        $this->deletedWebhooks[] = $id;
    }

    public function testWebhook(string $id): array
    {
        return ['delivered' => true, 'status_code' => 200, 'error' => null];
    }
}
